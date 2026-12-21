<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Category;
use App\Models\CategoryShippingCharge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Category Shipping Charges (module 29, under Shipping): groups of categories with a fixed
 * delivery charge for the app's checkout (see CategoryShippingCharge). AuthorizeAdminModule checks
 * access to the module; the Add / Edit / Delete rights are checked here.
 *
 * A category can be in one active group. The form offers active sub-categories (not top level)
 * without active sub-categories of their own, under active parents. An edit keeps the old row
 * (status 0) and saves a new one; delete sets status 2.
 */
class CategoryShippingChargeController extends Controller
{
    private const MODULE = 29;

    private const URL = '/admin/category/shipping-charges';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $tree = Category::tree();
        $groups = CategoryShippingCharge::active()->orderBy('name')->get();

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $groups = $groups->filter(fn ($g) => str_contains(mb_strtolower((string) $g->name), $needle)
                || collect($g->categoryIdList())->contains(fn ($id) => str_contains(mb_strtolower($tree[(int) $id]['path'] ?? ''), $needle)))->values();
        }

        // category id => [path, active] for the listed groups (deleted categories are not in the tree)
        $categoryInfo = [];
        foreach ($groups as $group) {
            foreach ($group->categoryIdList() as $id) {
                $row = $tree[(int) $id] ?? null;
                $categoryInfo[(int) $id] = $row
                    ? ['path' => $row['path'], 'active' => (int) $row['category']->TypeStatus === Category::ACTIVE]
                    : ['path' => 'Category #' . (int) $id . ' (deleted)', 'active' => false];
            }
        }

        $rights = $this->rights();

        return view('admin.category.shipping_charges', compact('groups', 'categoryInfo', 'search', 'rights'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return $this->form(new CategoryShippingCharge());
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $group = CategoryShippingCharge::create($this->validated($request, null) + ['status' => CategoryShippingCharge::ACTIVE]);
        Log::info('Category shipping charge created', ['id' => $group->id, 'name' => $group->name, 'categories' => $group->category_ids, 'amount' => $group->amount, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::URL)->with('success', 'Category Shipping Charge Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return $this->form($this->find($id));
    }

    /** Keeps the old row (status 0) for tracing and saves the changes as a new row. The id comes from the form. */
    public function update(Request $request)
    {
        $this->authorizeAction('Edit');

        $old = $this->find($request->input('group_id'));
        $data = $this->validated($request, $old);

        $group = DB::transaction(function () use ($old, $data) {
            $old->forceFill(['status' => CategoryShippingCharge::REPLACED])->save();

            return CategoryShippingCharge::create($data + ['status' => CategoryShippingCharge::ACTIVE]);
        });
        Log::info('Category shipping charge updated', [
            'old_id' => $old->id, 'id' => $group->id, 'name' => $group->name,
            'categories' => ['from' => $old->category_ids, 'to' => $group->category_ids],
            'amount' => ['from' => $old->amount, 'to' => $group->amount],
            'by_admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect(self::URL)->with('success', 'Category Shipping Charge Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $group = $this->find($id);
        $group->forceFill(['status' => CategoryShippingCharge::DELETED])->save();
        Log::info('Category shipping charge deleted', ['id' => $group->id, 'name' => $group->name, 'categories' => $group->category_ids, 'amount' => $group->amount, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::URL)->with('success', 'Category Shipping Charge Successfully Deleted!');
    }

    private function find($id): CategoryShippingCharge
    {
        return CategoryShippingCharge::active()->findOrFail((int) $id);
    }

    private function form(CategoryShippingCharge $group)
    {
        $options = $this->categoryOptions($group);

        // top category => list of [id, label] for the select's optgroups
        $grouped = [];
        foreach ($options as $id => $option) {
            $suffix = $option['offered'] ? '' : ($option['deleted'] ? ' (deleted: remove it)' : ' (no longer offered: remove it)');
            $grouped[$option['top']][] = ['id' => $id, 'label' => $option['label'] . $suffix];
        }

        return view('admin.category.shipping_charges_form', [
            'group' => $group,
            'options' => $grouped,
            'selected' => array_map('intval', old('categories', $group->categoryIdList())),
        ]);
    }

    /**
     * Categories the group may hold: active, below the top level, without active sub-categories,
     * all parents active, and in no other active group. The group's own categories stay listed
     * (marked) even if they no longer qualify, so an edit does not drop them silently.
     *
     * @return array<int, array{top: string, label: string, offered: bool, deleted: bool}>
     */
    private function categoryOptions(CategoryShippingCharge $group): array
    {
        $tree = Category::tree();
        $own = array_map('intval', $group->categoryIdList());
        $taken = CategoryShippingCharge::active()->when($group->exists, fn ($q) => $q->where('id', '!=', $group->id))->get(['category_ids'])
            ->flatMap(fn ($g) => $g->categoryIdList())->map(fn ($id) => (int) $id)->flip();

        $hasActiveChild = [];
        $chainActive = []; // the category and all its parents are active
        foreach ($tree as $id => $row) { // tree order: parents come first
            $category = $row['category'];
            $active = (int) $category->TypeStatus === Category::ACTIVE;
            $parent = (int) $category->ParentLevel;
            $chainActive[$id] = $active && ($row['depth'] === 1 || ($chainActive[$parent] ?? false));
            if ($active) {
                $hasActiveChild[$parent] = true;
            }
        }

        $options = [];
        foreach ($tree as $id => $row) {
            $offered = $row['depth'] > 1 && $chainActive[$id] && empty($hasActiveChild[$id]) && !$taken->has($id);
            if (!$offered && !in_array($id, $own, true)) {
                continue;
            }
            $parts = explode(' > ', $row['path']);
            $options[$id] = ['top' => $parts[0], 'label' => implode(' > ', array_slice($parts, 1)), 'offered' => $offered, 'deleted' => false];
        }
        // own categories that were deleted
        foreach (array_diff($own, array_keys($options)) as $id) {
            $options[$id] = ['top' => 'Deleted categories', 'label' => 'Category #' . $id, 'offered' => false, 'deleted' => true];
        }

        return $options;
    }

    private function validated(Request $request, ?CategoryShippingCharge $group): array
    {
        $request->merge(['gname' => trim((string) $request->input('gname'))]);

        $data = $request->validate([
            'gname' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'categories' => ['required', 'array', 'min:1'],
            'categories.*' => ['integer'],
        ], [
            'categories.required' => 'Choose at least one category.',
        ], ['gname' => 'group name']);

        $categories = array_values(array_unique(array_map('intval', $data['categories'])));
        $allowed = array_filter($this->categoryOptions($group ?? new CategoryShippingCharge()), fn ($o) => $o['offered']);
        $wrong = array_diff($categories, array_keys($allowed));
        if ($wrong) {
            $taken = CategoryShippingCharge::active()->when($group, fn ($q) => $q->where('id', '!=', $group->id))->get(['name', 'category_ids'])
                ->filter(fn ($g) => array_intersect($wrong, array_map('intval', $g->categoryIdList())));
            throw ValidationException::withMessages(['categories' => $taken->isNotEmpty()
                ? 'Some categories are already in another group: ' . $taken->pluck('name')->implode(', ') . '.'
                : 'Choose categories from the list (active sub-categories without sub-categories of their own).']);
        }

        $normalised = mb_strtolower(str_replace(' ', '', $data['gname']));
        $sameName = CategoryShippingCharge::active()->when($group, fn ($q) => $q->where('id', '!=', $group->id))
            ->whereRaw("LOWER(REPLACE(name, ' ', '')) = ?", [$normalised])->exists();
        if ($sameName) {
            throw ValidationException::withMessages(['gname' => 'Another group already has this name.']);
        }

        return [
            'name' => $data['gname'],
            'category_ids' => implode(',', $categories),
            'amount' => round((float) $data['amount'], 2),
        ];
    }

    /** @return array{add: bool, edit: bool, delete: bool} */
    private function rights(): array
    {
        $admin = $this->currentAdmin();
        $can = fn (string $action) => !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);

        return ['add' => $can('Add'), 'edit' => $can('Edit'), 'delete' => $can('Delete')];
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
