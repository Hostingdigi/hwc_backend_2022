<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Category (module 18): the product categories (see Category), up to 3 levels.
 * (Category Shipping Charges, module 29, is CategoryShippingChargeController.)
 * AuthorizeAdminModule checks access to the module; the actions are checked here.
 *
 * Delete sets TypeStatus 2, and only for a category with no sub-categories and no products (products
 * point at it by id). The URL key is unique among categories that are not deleted (the storefront
 * finds a category by it). The SiteLayout menu cache is flushed by FlushSiteLayoutCache on every
 * POST here.
 */
class CategoryController extends Controller
{
    private const MODULE = 18;

    private const LIST_URL = '/admin/category';

    private const PER_PAGE = 50;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('EnName', ''));
        $exact = (string) $request->query('Nametype', '') === '1';
        $parent = (string) $request->query('Types', '');
        $status = (string) $request->query('TypeStatus', '');
        $offer = (string) $request->query('offerCategory', '');

        // The whole tree from one query, filtered and paged here, so the list keeps tree order
        $tree = Category::tree(['TypeId', 'EnName', 'UniqueKey', 'ParentLevel', 'TypeStatus', 'offerCategory', 'DisplayOrder']);
        $rows = collect($tree);

        if ($parent !== '' && isset($tree[(int) $parent])) {
            $branch = $this->branchIds($tree, (int) $parent);
            $rows = $rows->only($branch);
        }
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function ($row) use ($needle, $exact) {
                $name = mb_strtolower((string) $row['category']->EnName);
                $key = mb_strtolower((string) $row['category']->UniqueKey);

                return $exact ? ($name === $needle || $key === $needle) : (str_contains($name, $needle) || str_contains($key, $needle));
            });
        }
        if (in_array($status, ['0', '1'], true)) {
            $rows = $rows->filter(fn ($row) => (int) $row['category']->TypeStatus === (int) $status);
        }
        if (in_array($offer, ['0', '1'], true)) {
            $rows = $rows->filter(fn ($row) => (int) $row['category']->offerCategory === (int) $offer);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $categories = new LengthAwarePaginator(
            $rows->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(),
            $rows->count(), self::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $pageIds = $categories->getCollection()->map(fn ($row) => $row['category']->TypeId)->all();
        $productCounts = Product::notDeleted()->whereIn('Types', $pageIds ?: [0])
            ->selectRaw('Types, COUNT(*) AS total, SUM(ProdStatus = 1) AS active')
            ->groupBy('Types')->get()->keyBy('Types');
        $childCounts = collect($tree)->countBy(fn ($row) => (int) $row['category']->ParentLevel);

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.category.index', [
            'categories' => $categories, 'tree' => $tree, 'productCounts' => $productCounts, 'childCounts' => $childCounts,
            'moduleaccess' => $moduleaccess, 'adminrole' => $adminrole,
            'EnName' => $search, 'Nametype' => $exact ? '1' : '', 'Types' => $parent, 'TypeStatus' => $status, 'offerCategory' => $offer,
        ]);
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $category = (new Category())->forceFill(['TypeStatus' => Category::ACTIVE, 'ParentLevel' => 0, 'offerCategory' => 0]);

        return view('admin.category.form', ['category' => $category, 'parents' => $this->parentOptions($category)]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $category = new Category();
        $category->forceFill($this->validated($request, $category) + ['dis_type' => 0])->save();

        Log::info('Category created', ['id' => $category->TypeId, 'name' => $category->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Category Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $category = $this->find($id);

        return view('admin.category.form', ['category' => $category, 'parents' => $this->parentOptions($category)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $category = $this->find($id);
        $oldKey = $category->UniqueKey;
        $data = $this->validated($request, $category);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $category->only(array_keys($data)))));
        $category->forceFill($data)->save();

        Log::info('Category updated', ['id' => $category->TypeId, 'name' => $category->EnName, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        $redirect = redirect(self::LIST_URL)->with('success', 'Category Successfully Updated!');

        return strcasecmp((string) $oldKey, (string) $category->UniqueKey) !== 0 && (string) $oldKey !== ''
            ? $redirect->with('warning', "The page URL changed: links to /category/{$oldKey} no longer work.")
            : $redirect;
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $category = $this->find($id);
        if ($reason = $this->cannotDeleteReason($category)) {
            return redirect(self::LIST_URL)->with('error', $reason);
        }

        $this->markDeleted(collect([$category]));

        return redirect(self::LIST_URL)->with('success', 'Category Successfully Deleted!');
    }

    /** Flips the category's status ($status from the old links is ignored: the stored one counts). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $category = $this->find($id);
        $category->forceFill(['TypeStatus' => (int) $category->TypeStatus === Category::ACTIVE ? Category::INACTIVE : Category::ACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'Category Status Successfully Updated!');
    }

    public function bulkupdate(Request $request)
    {
        $this->authorizeAction('Bulk Action');

        $ids = collect((array) $request->input('typeids', []))->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique();
        if ($ids->isEmpty()) {
            return redirect(self::LIST_URL)->with('error', 'Select the categories first.');
        }

        $categories = Category::notDeleted()->whereIn('TypeId', $ids)->get(['TypeId', 'EnName', 'DisplayOrder', 'TypeStatus']);
        $action = (string) $request->input('bulk_action');

        if ($action === 'delete') {
            $this->authorizeAction('Delete');

            $refused = $categories->mapWithKeys(fn ($category) => [$category->TypeId => $this->cannotDeleteReason($category)])->filter();
            $this->markDeleted($categories->reject(fn ($category) => $refused->has($category->TypeId)));

            $deleted = $categories->count() - $refused->count();
            $message = $deleted . ' category(ies) deleted.';

            return $refused->isEmpty()
                ? redirect(self::LIST_URL)->with('success', $message)
                : redirect(self::LIST_URL)->with('success', $deleted ? $message : null)->with('error', $refused->implode(' '));
        }

        if ($action === 'status_active' || $action === 'status_inactive') {
            $this->authorizeAction('Status');

            $count = Category::whereIn('TypeId', $categories->pluck('TypeId'))
                ->update(['TypeStatus' => $action === 'status_active' ? Category::ACTIVE : Category::INACTIVE]);

            return redirect(self::LIST_URL)->with('success', "Status updated for {$count} category(ies).");
        }

        if ($action === 'update_disporder') {
            $orders = [];
            foreach ($categories as $category) {
                $value = trim((string) $request->input('DisplayOrder' . $category->TypeId));
                if (!preg_match('/^\d{1,5}$/', $value)) {
                    return redirect(self::LIST_URL)->with('error', 'The display order of "' . $category->EnName . '" must be a whole number (0 to 99999).');
                }
                if ((int) $value !== (int) $category->DisplayOrder) {
                    $orders[$category->TypeId] = (int) $value;
                }
            }

            DB::transaction(function () use ($orders) {
                foreach ($orders as $id => $order) {
                    Category::where('TypeId', $id)->update(['DisplayOrder' => $order]);
                }
            });

            return redirect(self::LIST_URL)->with('success', 'Display order updated for ' . count($orders) . ' category(ies).');
        }

        return redirect(self::LIST_URL)->with('error', 'Choose a bulk action.');
    }

    private function find($id): Category
    {
        return Category::notDeleted()->findOrFail($id);
    }

    /** The category and everything under it. */
    private function branchIds(array $tree, int $rootId): array
    {
        $children = [];
        foreach ($tree as $id => $row) {
            $children[(int) $row['category']->ParentLevel][] = $id;
        }

        $ids = [];
        $queue = [$rootId];
        while ($queue) {
            $id = array_shift($queue);
            if (in_array($id, $ids, true)) {
                continue;
            }
            $ids[] = $id;
            array_push($queue, ...($children[$id] ?? []));
        }

        return $ids;
    }

    /**
     * Where the category can go: [TypeId => ['path' => "A > B", 'allowed' => bool]]. Not under itself or
     * its own sub-categories, and not so deep that it (or its sub-categories) would pass 3 levels.
     */
    private function parentOptions(Category $category): array
    {
        $tree = Category::tree();
        $own = $category->exists && isset($tree[$category->TypeId]) ? $this->branchIds($tree, (int) $category->TypeId) : [];

        $height = 1;
        if ($own) {
            $baseDepth = $tree[$category->TypeId]['depth'];
            foreach ($own as $id) {
                $height = max($height, $tree[$id]['depth'] - $baseDepth + 1);
            }
        }

        $options = [];
        foreach ($tree as $id => $row) {
            $options[$id] = [
                'path' => $row['path'],
                'depth' => $row['depth'],
                'allowed' => !in_array($id, $own, true) && $row['depth'] + $height <= Category::MAX_DEPTH,
            ];
        }

        return $options;
    }

    private function cannotDeleteReason(Category $category): ?string
    {
        $children = Category::notDeleted()->where('ParentLevel', $category->TypeId)->count();
        if ($children) {
            return "\"{$category->EnName}\" has {$children} sub-category(ies): move or delete them first.";
        }

        $products = Product::notDeleted()->where('Types', $category->TypeId)->count();
        if ($products) {
            return "\"{$category->EnName}\" has {$products} product(s): move them to another category first.";
        }

        return null;
    }

    private function markDeleted($categories): void
    {
        if ($categories->isEmpty()) {
            return;
        }

        Category::whereIn('TypeId', $categories->pluck('TypeId'))->update(['TypeStatus' => Category::DELETED]);

        Log::info('Categories deleted', [
            'categories' => $categories->map(fn ($c) => ['id' => $c->TypeId, 'name' => $c->EnName])->values()->all(),
            'by_admin_id' => Auth::guard('admin')->id(),
        ]);
    }

    private function validated(Request $request, Category $category): array
    {
        $request->merge([
            'EnName' => trim((string) $request->input('EnName')),
            'UniqueKey' => trim((string) $request->input('UniqueKey')),
            'ParentLevel' => (string) $request->input('ParentLevel', '0'),
        ]);

        $keyChanged = !$category->exists || strcasecmp((string) $category->UniqueKey, $request->input('UniqueKey')) !== 0;
        $parents = collect($this->parentOptions($category))->filter(fn ($option) => $option['allowed'])->keys()->push(0)->all();
        $image = ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];

        $data = $request->validate([
            'EnName' => ['required', 'string', 'max:255'],
            'UniqueKey' => array_merge(
                ['required', 'string', 'max:255', Rule::unique('types', 'UniqueKey')->ignore($category->TypeId, 'TypeId')->where(fn ($q) => $q->where('TypeStatus', '!=', Category::DELETED))],
                // Old keys (some have spaces) stay as they are; new ones must be URL-safe
                $keyChanged ? ['regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'] : []
            ),
            'ParentLevel' => ['required', 'integer', Rule::in($parents)],
            'Image' => $image,
            'MobileImage' => $image,
            'Details' => ['nullable', 'string', 'max:65000'],
            'offerCategory' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:1000'],
            'meta_keywords' => ['nullable', 'string', 'max:2000'],
            'meta_description' => ['nullable', 'string', 'max:2000'],
            'seo_star_script' => ['nullable', 'string', 'max:65000'],
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'TypeStatus' => ['required', Rule::in(array_keys(Category::STATUSES))],
        ], [
            'UniqueKey.unique' => 'Another category already uses this page URL.',
            'UniqueKey.regex' => 'The page URL may only contain letters, numbers, - and _ (e.g. power-tools).',
            'ParentLevel.in' => 'Choose a parent from the list: not the category itself or one under it, and at most ' . Category::MAX_DEPTH . ' levels deep.',
        ], [
            'EnName' => 'category', 'UniqueKey' => 'page URL', 'ParentLevel' => 'level', 'MobileImage' => 'mobile image',
            'TypeStatus' => 'status', 'DisplayOrder' => 'display order',
        ]);

        if ($this->isRouteKey($data['UniqueKey']) && $keyChanged) {
            throw ValidationException::withMessages(['UniqueKey' => 'This page URL is used by the site itself. Choose another.']);
        }

        $fields = [
            'EnName' => $data['EnName'],
            'UniqueKey' => $data['UniqueKey'],
            'ParentLevel' => (int) $data['ParentLevel'],
            'Details' => (string) ($data['Details'] ?? ''),
            'offerCategory' => !empty($data['offerCategory']) ? 1 : 0,
            'meta_title' => (string) ($data['meta_title'] ?? ''),
            'meta_keywords' => (string) ($data['meta_keywords'] ?? ''),
            'meta_description' => (string) ($data['meta_description'] ?? ''),
            'seo_star_script' => (string) ($data['seo_star_script'] ?? ''),
            'TypeStatus' => (int) $data['TypeStatus'],
        ];

        foreach (['Image', 'MobileImage'] as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $name = $this->safeUploadName($file);
                $this->storeUpload($file, public_path(Category::IMAGE_FOLDER), $name);
                $fields[$field] = $name;
            } elseif (!$category->exists) {
                $fields[$field] = '';
            }
        }

        if (isset($data['DisplayOrder'])) {
            $fields['DisplayOrder'] = (int) $data['DisplayOrder'];
        } elseif (!$category->exists || (int) $category->ParentLevel !== $fields['ParentLevel']) {
            // Last among its new siblings
            $fields['DisplayOrder'] = (int) Category::notDeleted()->where('ParentLevel', $fields['ParentLevel'])->max('DisplayOrder') + 1;
        }

        return $fields;
    }

    /** Whether /category/{key} is a fixed page of the site (then the category could not be opened). */
    private function isRouteKey(string $key): bool
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && strcasecmp($route->uri(), 'category/' . $key) === 0) {
                return true;
            }
        }

        return false;
    }

    private function currentAdmin(): ?Admin
    {
        /** @var Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return $admin;
    }

    private function authorizeAction(string $action): void
    {
        $admin = $this->currentAdmin();

        if ($admin && !$admin->isSuperAdmin() && !in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true)) {
            abort(403, 'You do not have access to this action.');
        }
    }
}
