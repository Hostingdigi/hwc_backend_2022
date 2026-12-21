<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/**
 * Admin > Page Content (module 7): the static pages, which also make up the site's menus
 * (menu_type + parent_id). AuthorizeAdminModule checks access to the module; the Add / Edit /
 * Delete / Status / Bulk Action rights are checked here. Saving clears the cached menus
 * (FlushSiteLayoutCache).
 *
 * Nothing is removed on delete: the page gets display_status 2 and is hidden from the admin list,
 * the menus and its URL. Pages the code needs (PageContent::SYSTEM_KEYS) and pages with sub pages
 * cannot be deleted.
 */
class PageContentController extends Controller
{
    private const MODULE = 7;

    private const LIST_URL = '/admin/static_pages';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $menuType = (string) $request->query('menu_type', '');
        $status = (string) $request->query('status', '');
        $parent = (string) $request->query('parent', '');

        $parents = $this->parentOptions();

        $pagecontents = PageContent::notDeleted()
            ->select(['Id', 'EnTitle', 'UniqueKey', 'menu_type', 'parent_id', 'display_order', 'display_status', 'updated_at'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('EnTitle', 'like', $like)->orWhere('UniqueKey', 'like', $like));
            })
            ->when(array_key_exists($menuType, PageContent::MENU_TYPES), fn ($query) => $query->where('menu_type', $menuType))
            ->when(array_key_exists($status, PageContent::STATUSES), fn ($query) => $query->where('display_status', $status))
            ->when($parent === 'top', fn ($query) => $query->where('parent_id', 0))
            ->when(ctype_digit($parent) && $parent !== '0', fn ($query) => $query->where('parent_id', $parent))
            ->orderBy('EnTitle')
            ->paginate(20)
            ->withQueryString();

        // Menu level of each page: its parent's title. The parents are almost always top level pages,
        // already loaded for the filter; any other one is read in one query.
        $parentTitles = $parents->all();
        $missing = $pagecontents->pluck('parent_id')->filter()->unique()->reject(fn ($id) => isset($parentTitles[$id]));
        if ($missing->isNotEmpty()) {
            $parentTitles += PageContent::whereIn('Id', $missing)->pluck('EnTitle', 'Id')->all();
        }

        // Sub pages per page (a page with sub pages cannot be deleted): one grouped query
        $childCounts = $pagecontents->isEmpty() ? collect() : PageContent::notDeleted()
            ->whereIn('parent_id', $pagecontents->pluck('Id'))
            ->groupBy('parent_id')
            ->pluck(DB::raw('COUNT(*)'), 'parent_id');

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.pagecontent.index', compact(
            'pagecontents', 'parents', 'parentTitles', 'childCounts', 'moduleaccess', 'adminrole', 'search', 'menuType', 'status', 'parent'
        ));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $pagecontent = (new PageContent())->forceFill(['parent_id' => 0, 'menu_type' => 1, 'banner_type' => 2, 'display_status' => PageContent::ACTIVE, 'rights_to_visible' => 1]);

        return view('admin.pagecontent.create', ['pagecontent' => $pagecontent, 'parents' => $this->parentOptions()]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $pagecontent = new PageContent();
        $pagecontent->forceFill($this->validated($request) + ['display_order' => 1]);
        $pagecontent->save();

        return redirect(self::LIST_URL)->with('success', 'Page Content Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $pagecontent = PageContent::notDeleted()->findOrFail($id);

        return view('admin.pagecontent.edit', [
            'pagecontent' => $pagecontent,
            'parents' => $this->parentOptions($pagecontent),
            'hasChildren' => $this->hasChildren($pagecontent),
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $pagecontent = PageContent::notDeleted()->findOrFail($id);
        $pagecontent->forceFill($this->validated($request, $pagecontent))->save();

        return redirect(self::LIST_URL)->with('success', 'Page Content Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $pagecontent = PageContent::notDeleted()->findOrFail($id);

        if ($reason = $this->cannotDeleteReason($pagecontent)) {
            return redirect(self::LIST_URL)->with('error', $reason);
        }

        $this->markDeleted(collect([$pagecontent]));

        return redirect(self::LIST_URL)->with('success', 'Page Content Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $pagecontent = PageContent::notDeleted()->findOrFail($id);
        $pagecontent->forceFill([
            'display_status' => (int) $pagecontent->display_status === PageContent::ACTIVE ? PageContent::INACTIVE : PageContent::ACTIVE,
        ])->save();

        return redirect(self::LIST_URL)->with('success', 'Page Content Status Successfully Updated!');
    }

    /** "delete" the ticked pages, or "update_disporder": save the display order typed for each ticked page. */
    public function bulkupdate(Request $request)
    {
        $this->authorizeAction('Bulk Action');

        $ids = collect((array) $request->input('pagecontentids', []))->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique();
        if ($ids->isEmpty()) {
            return redirect(self::LIST_URL)->with('error', 'Select the pages first.');
        }

        $pages = PageContent::notDeleted()->whereIn('Id', $ids)->get(['Id', 'EnTitle', 'UniqueKey', 'parent_id', 'display_order', 'display_status']);

        if ($request->input('bulk_action') === 'delete') {
            $this->authorizeAction('Delete');

            $refused = $pages->mapWithKeys(fn ($page) => [$page->Id => $this->cannotDeleteReason($page)])->filter();
            $this->markDeleted($pages->reject(fn ($page) => $refused->has($page->Id)));

            $deleted = $pages->count() - $refused->count();
            $message = $deleted . ' page(s) deleted.';

            return $refused->isEmpty()
                ? redirect(self::LIST_URL)->with('success', $message)
                : redirect(self::LIST_URL)->with('success', $deleted ? $message : null)->with('error', $refused->implode(' '));
        }

        if ($request->input('bulk_action') === 'update_disporder') {
            $orders = [];
            foreach ($pages as $page) {
                $value = trim((string) $request->input('display_order' . $page->Id));
                if (!preg_match('/^\d{1,5}$/', $value)) {
                    return redirect(self::LIST_URL)->with('error', 'The display order of "' . $page->EnTitle . '" must be a whole number (0 to 99999).');
                }
                if ((int) $value !== (int) $page->display_order) {
                    $orders[$page->Id] = (int) $value;
                }
            }

            DB::transaction(function () use ($orders) {
                foreach ($orders as $id => $order) {
                    PageContent::where('Id', $id)->update(['display_order' => $order]);
                }
            });

            return redirect(self::LIST_URL)->with('success', 'Display order updated for ' . count($orders) . ' page(s).');
        }

        return redirect(self::LIST_URL)->with('error', 'Choose a bulk action.');
    }

    /** Pages a page can be put under: top level pages, not the page itself. */
    private function parentOptions(?PageContent $except = null)
    {
        return PageContent::notDeleted()->where('parent_id', 0)
            ->when($except?->Id, fn ($query) => $query->where('Id', '!=', $except->Id))
            ->orderBy('EnTitle')->pluck('EnTitle', 'Id');
    }

    private function hasChildren(PageContent $page): bool
    {
        return $page->Id && PageContent::notDeleted()->where('parent_id', $page->Id)->exists();
    }

    private function cannotDeleteReason(PageContent $page): ?string
    {
        if ($page->isSystem()) {
            return '"' . $page->EnTitle . '" is used by the site and cannot be deleted. Set it In-Active instead.';
        }
        if ($this->hasChildren($page)) {
            return '"' . $page->EnTitle . '" has sub pages. Move or delete them first.';
        }

        return null;
    }

    private function markDeleted($pages): void
    {
        if ($pages->isEmpty()) {
            return;
        }

        PageContent::whereIn('Id', $pages->pluck('Id'))->update(['display_status' => PageContent::DELETED, 'updated_at' => now()]);

        Log::info('Static pages deleted (display_status 2)', [
            'pages' => $pages->map(fn ($page) => ['id' => $page->Id, 'key' => $page->UniqueKey, 'status' => $page->display_status])->values()->all(),
            'admin_id' => Auth::guard('admin')->id(),
        ]);
    }

    private function validated(Request $request, ?PageContent $page = null): array
    {
        $page ??= new PageContent();

        // The URL of a page the code needs cannot change
        if ($page->exists && $page->isSystem()) {
            $request->merge(['UniqueKey' => $page->UniqueKey]);
        }
        $request->merge([
            'EnTitle' => trim((string) $request->input('EnTitle')),
            'UniqueKey' => trim((string) $request->input('UniqueKey')),
        ]);

        $hasChildren = $this->hasChildren($page);
        $parentIds = $this->parentOptions($page)->keys()->all();

        $data = $request->validate([
            'EnTitle' => ['required', 'string', 'max:255'],
            'ShortDesc' => ['nullable', 'string', 'max:65000'],
            // Top level, or under a top level page (the menus have two levels). A page with sub pages stays top level.
            'parent_id' => ['required', 'integer', $hasChildren ? Rule::in([0]) : Rule::in(array_merge([0], $parentIds))],
            'UniqueKey' => [
                'required', 'string', 'max:255', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/',
                Rule::unique('static_pages', 'UniqueKey')->ignore($page->Id, 'Id')
                    ->where(fn ($query) => $query->where('display_status', '!=', PageContent::DELETED)->orWhereNull('display_status')),
                function ($attribute, $value, $fail) use ($page) {
                    if (!($page->exists && $page->isSystem()) && $this->isRouteUrl($value)) {
                        $fail('"' . $value . '" is already a page of the site. Choose another page URL.');
                    }
                },
            ],
            'menu_type' => ['required', Rule::in(array_keys(PageContent::MENU_TYPES))],
            'banner_type' => ['required', Rule::in(array_keys(PageContent::BANNER_TYPES))],
            'banner_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'ChContent' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:65000'],
            'meta_keywords' => ['nullable', 'string', 'max:65000'],
            'meta_description' => ['nullable', 'string', 'max:65000'],
            'rights_to_visible' => ['required', Rule::in(array_keys(PageContent::RIGHTS))],
            'display_status' => ['required', Rule::in(array_keys(PageContent::STATUSES))],
        ], [
            'UniqueKey.regex' => 'The page URL may only contain letters, numbers, - and _.',
            'UniqueKey.unique' => 'Another page already uses this page URL.',
            'parent_id.in' => $hasChildren ? 'This page has sub pages, so it must stay at the top level.' : 'Choose a top level page as the parent.',
            'banner_image.mimes' => 'The banner image must be a JPG, PNG, GIF or WEBP file.',
            'banner_image.max' => 'The banner image cannot be larger than 5 MB.',
        ], [
            'EnTitle' => 'page title',
            'ShortDesc' => 'menu notes',
            'parent_id' => 'parent',
            'UniqueKey' => 'page URL',
            'ChContent' => 'page content',
            'meta_title' => 'SEO page title',
            'meta_keywords' => 'SEO meta keywords',
            'meta_description' => 'SEO meta description',
            'rights_to_visible' => 'rights to edit',
            'display_status' => 'status',
        ]);

        $fields = [
            'EnTitle' => $data['EnTitle'],
            'EnContent' => $data['ShortDesc'] ?? null,
            'parent_id' => (int) $data['parent_id'],
            'UniqueKey' => $data['UniqueKey'],
            'page_link' => $data['UniqueKey'],
            'menu_type' => (int) $data['menu_type'],
            'banner_type' => (int) $data['banner_type'],
            'ChContent' => $data['ChContent'] ?? null,
            'meta_title' => $data['meta_title'] ?? null,
            // NOT NULL columns
            'meta_keywords' => (string) ($data['meta_keywords'] ?? ''),
            'meta_description' => (string) ($data['meta_description'] ?? ''),
            'rights_to_visible' => (string) $data['rights_to_visible'],
            'display_status' => (int) $data['display_status'],
        ];

        if ($request->hasFile('banner_image')) {
            $image = $request->file('banner_image');
            $fields['banner_image'] = $this->safeUploadName($image);
            $this->storeUpload($image, public_path('uploads/pagecontent'), $fields['banner_image']);
        } elseif (!$page->exists) {
            $fields['banner_image'] = '';
        }

        return $fields;
    }

    private function authorizeAction(string $action): void
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        if ($admin && !$admin->isSuperAdmin() && !in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true)) {
            abort(403, 'You do not have access to this action.');
        }
    }

    /** True when the URL key is the address of one of the site's own pages (e.g. "cart"), which would hide the static page. */
    private function isRouteUrl(string $key): bool
    {
        $key = strtolower($key);

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && strtolower($route->uri()) === $key) {
                return true;
            }
        }

        return false;
    }
}
