<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageContent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin screens of the banner tables (banner_master, promotions: models using App\Models\Concerns\IsBanner).
 * A subclass gives its settings(); the list, form, validation, rights and bulk actions are shared, and so
 * are the views (resources/views/admin/banners).
 *
 * AuthorizeAdminModule checks access to the module; the Add / Edit / Delete / Status / Bulk Action rights
 * are checked here. Nothing is removed on delete: the banner gets status 2 and is hidden from the list,
 * the site and the app. The image files are kept.
 */
abstract class BannerAdminController extends Controller
{
    /**
     * model: model class; module: admin module id; url: list URL; title: list heading; form_title: form heading;
     * noun: for messages ("Banner"); ids_field: name of the ticked ids in the bulk form;
     * home_limit: how many active banners the home page shows (null: all); note: shown above the list;
     * sizes: image field => size hint; log: label of the delete log line.
     * Optional: mobile_image (default true): has a mobile image; home_badge (default true): mark the banners
     * the home page shows; ads (default false): the ad fields (page, video, display order in the form).
     */
    abstract protected function settings(): array;

    private ?array $cfg = null;

    protected function cfg(): array
    {
        return $this->cfg ??= $this->settings() + ['mobile_image' => true, 'home_badge' => true, 'ads' => false];
    }

    /** Pages an ad can be shown on: URL key => title (and the ad's current page, if that page is gone) */
    private function pageOptions(?string $current = null)
    {
        $pages = PageContent::notDeleted()->orderBy('EnTitle')->pluck('EnTitle', 'UniqueKey');
        if ($current !== null && $current !== '' && !$pages->has($current)) {
            $pages->put($current, $current . ' (page not found)');
        }

        return $pages;
    }

    public function index(Request $request)
    {
        $cfg = $this->cfg();
        $model = $cfg['model'];
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $page = $cfg['ads'] ? trim((string) $request->query('page_key', '')) : '';
        $pages = $cfg['ads'] ? $this->pageOptions() : collect();

        $banners = $model::notDeleted()
            ->select(array_merge(
                ['ban_id', 'ban_name', 'ban_link', 'EnBanimage', 'ban_status', 'display_order', 'updated_at'],
                $cfg['mobile_image'] ? ['EnBanMobileimage'] : [],
                $cfg['ads'] ? ['PageId', DB::raw("(Video IS NOT NULL AND Video != '') as has_video")] : [],
            ))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('ban_name', 'like', $like)->orWhere('ban_link', 'like', $like));
            })
            ->when(array_key_exists($status, $model::STATUSES), fn ($query) => $query->where('ban_status', $status))
            ->when($page !== '', fn ($query) => $query->where('PageId', $page))
            ->when($cfg['ads'], fn ($query) => $query->orderBy('PageId'))
            ->orderBy('display_order')->orderBy('ban_id')
            ->paginate(20)
            ->withQueryString();

        // The banners the home page shows now, to mark them in the list (one small query)
        $onHomePage = !$cfg['home_badge'] ? [] : $model::shown()->when($cfg['home_limit'], fn ($query, $limit) => $query->limit($limit))->pluck('ban_id')->all();

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.banners.index', compact('cfg', 'banners', 'onHomePage', 'pages', 'page', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');
        $cfg = $this->cfg();

        $banner = (new $cfg['model']())->forceFill(['ban_status' => $cfg['model']::ACTIVE]);

        return view('admin.banners.form', ['cfg' => $cfg, 'banner' => $banner, 'pages' => $cfg['ads'] ? $this->pageOptions() : collect()]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');
        $cfg = $this->cfg();

        $banner = new $cfg['model']();
        $fields = $this->validated($request, $banner);
        // A new banner goes last unless an order is given: with no display order (NULL) it would be sorted first
        if (!isset($fields['display_order'])) {
            $fields['display_order'] = (int) $cfg['model']::notDeleted()
                ->when($cfg['ads'], fn ($query) => $query->where('PageId', $fields['PageId']))
                ->max('display_order') + 1;
        }
        $banner->forceFill($fields)->save();

        return redirect($cfg['url'])->with('success', $cfg['noun'] . ' Successfully Created!');
    }

    public function show($id)
    {
        return redirect($this->cfg()['url']);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');
        $cfg = $this->cfg();

        $banner = $cfg['model']::notDeleted()->findOrFail($id);

        return view('admin.banners.form', ['cfg' => $cfg, 'banner' => $banner, 'pages' => $cfg['ads'] ? $this->pageOptions($banner->PageId) : collect()]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');
        $cfg = $this->cfg();

        $banner = $cfg['model']::notDeleted()->findOrFail($id);
        $banner->forceFill($this->validated($request, $banner))->save();

        return redirect($cfg['url'])->with('success', $cfg['noun'] . ' Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');
        $cfg = $this->cfg();

        $this->markDeleted($cfg['model']::notDeleted()->whereKey($id)->get());

        return redirect($cfg['url'])->with('success', $cfg['noun'] . ' Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');
        $cfg = $this->cfg();
        $model = $cfg['model'];

        $banner = $model::notDeleted()->findOrFail($id);
        $banner->forceFill(['ban_status' => (int) $banner->ban_status === $model::ACTIVE ? $model::INACTIVE : $model::ACTIVE])->save();

        return redirect($cfg['url'])->with('success', $cfg['noun'] . ' Status Successfully Updated!');
    }

    /** "delete" the ticked banners, or "update_disporder": save the display order typed for each ticked banner. */
    public function bulkupdate(Request $request)
    {
        $this->authorizeAction('Bulk Action');
        $cfg = $this->cfg();

        $ids = collect((array) $request->input($cfg['ids_field'], []))->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique();
        if ($ids->isEmpty()) {
            return redirect($cfg['url'])->with('error', 'Select the banners first.');
        }

        $banners = $cfg['model']::notDeleted()->whereIn('ban_id', $ids)->get(['ban_id', 'ban_name', 'ban_status', 'display_order']);

        if ($request->input('bulk_action') === 'delete') {
            $this->authorizeAction('Delete');
            $this->markDeleted($banners);

            return redirect($cfg['url'])->with('success', $banners->count() . ' banner(s) deleted.');
        }

        if ($request->input('bulk_action') === 'update_disporder') {
            $orders = [];
            foreach ($banners as $banner) {
                $value = trim((string) $request->input('display_order' . $banner->ban_id));
                if (!preg_match('/^\d{1,5}$/', $value)) {
                    return redirect($cfg['url'])->with('error', 'The display order of "' . $banner->ban_name . '" must be a whole number (0 to 99999).');
                }
                if ($banner->display_order === null || (int) $value !== (int) $banner->display_order) {
                    $orders[$banner->ban_id] = (int) $value;
                }
            }

            DB::transaction(function () use ($orders, $cfg) {
                foreach ($orders as $id => $order) {
                    $cfg['model']::whereKey($id)->update(['display_order' => $order]);
                }
            });

            return redirect($cfg['url'])->with('success', 'Display order updated for ' . count($orders) . ' banner(s).');
        }

        return redirect($cfg['url'])->with('error', 'Choose a bulk action.');
    }

    private function markDeleted($banners): void
    {
        if ($banners->isEmpty()) {
            return;
        }
        $cfg = $this->cfg();

        $cfg['model']::whereIn('ban_id', $banners->pluck('ban_id'))->update(['ban_status' => $cfg['model']::DELETED, 'updated_at' => now()]);

        Log::info($cfg['log'] . ' deleted (status 2)', [
            'banners' => $banners->map(fn ($banner) => ['id' => $banner->ban_id, 'name' => $banner->ban_name, 'status' => $banner->ban_status])->values()->all(),
            'admin_id' => Auth::guard('admin')->id(),
        ]);
    }

    private function validated(Request $request, Model $banner): array
    {
        $cfg = $this->cfg();
        $model = $cfg['model'];
        $imageFields = $cfg['mobile_image'] ? ['EnBanimage', 'EnBanMobileimage'] : ['EnBanimage'];

        $request->merge([
            'ban_name' => trim((string) $request->input('ban_name')),
            'ban_link' => trim((string) $request->input('ban_link')),
        ]);

        $image = ['file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];

        if ($cfg['ads']) {
            $request->merge(['Video' => trim((string) $request->input('Video')), 'display_order' => trim((string) $request->input('display_order'))]);
        }
        $hasImage = $banner->exists && $banner->EnBanimage;

        $rules = [
            'ban_name' => ['required', 'string', 'max:255'],
            // A full address or a path on this site (e.g. /new-arrival)
            'ban_link' => ['nullable', 'string', 'max:255', 'regex:#^(https?://|/)\S*$#i'],
            // The site shows the desktop image: a new banner needs one (an ad needs an image or a video)
            'EnBanimage' => array_merge([$hasImage ? 'nullable' : ($cfg['ads'] ? 'required_without:Video' : 'required')], $image),
            'ban_caption' => ['nullable', 'string', 'max:65000'],
            'ban_status' => ['required', Rule::in(array_keys($model::STATUSES))],
        ];
        if ($cfg['mobile_image']) {
            $rules['EnBanMobileimage'] = array_merge(['nullable'], $image);
        }
        if ($cfg['ads']) {
            $rules['PageId'] = ['required', 'string', Rule::in($this->pageOptions($banner->PageId)->keys()->all())];
            // The embed code from YouTube (Share > Embed): an <iframe> loading an https address
            $rules['Video'] = ['nullable', 'string', 'max:65000', 'regex:#^<iframe\b[^>]*\ssrc=["\']https://#i'];
            $rules['display_order'] = ['nullable', 'integer', 'min:0', 'max:99999'];
        }

        $data = $request->validate($rules, [
            'ban_link.regex' => 'The link must start with http://, https:// or / and have no spaces.',
            'EnBanimage.required' => 'Choose the banner image.',
            'EnBanimage.required_without' => 'Choose an image or enter a video.',
            'Video.regex' => 'The video must be the embed code from YouTube (Share > Embed), starting with <iframe and loading an https:// address.',
            'PageId.required' => 'Choose the page the ad is shown on.',
            'PageId.in' => 'Choose a page from the list.',
            'mimes' => 'The :attribute must be a JPG, PNG, GIF or WEBP file.',
            'max' => 'The :attribute cannot be larger than 5 MB.',
        ], [
            'ban_name' => 'banner title',
            'ban_link' => 'link',
            'EnBanimage' => 'banner image',
            'EnBanMobileimage' => 'mobile image',
            'ban_caption' => 'caption',
            'ban_status' => 'status',
            'PageId' => 'ad display page',
            'Video' => 'video',
            'display_order' => 'display order',
        ]);

        $fields = [
            'ban_name' => $data['ban_name'],
            'ban_link' => (string) ($data['ban_link'] ?? ''), // NOT NULL column
            'ban_caption' => $data['ban_caption'] ?? null,
            'ban_status' => (int) $data['ban_status'],
        ];
        if ($cfg['ads']) {
            $fields['PageId'] = $data['PageId'];
            $fields['Video'] = $data['Video'] ?? null;
            if (($data['display_order'] ?? '') !== '') { // empty: a new ad goes last, an edited one keeps its order
                $fields['display_order'] = (int) $data['display_order'];
            }
        }

        foreach ($imageFields as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $fields[$field] = $this->safeUploadName($file);
                $this->storeUpload($file, public_path('uploads/' . $model::FOLDER), $fields[$field]);
            } elseif (!$banner->exists) {
                $fields[$field] = '';
            }
        }

        return $fields;
    }

    private function authorizeAction(string $action): void
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        if ($admin && !$admin->isSuperAdmin() && !in_array($this->cfg()['module'] . '_' . $action, $admin->moduleRights(), true)) {
            abort(403, 'You do not have access to this action.');
        }
    }
}
