<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcements;
use App\Services\SiteLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Announcements (module 11): the messages of the scrolling bar at the top of the site, also sent
 * to the mobile app as its offer messages. The site shows the active ones, in display order, as plain
 * text. AuthorizeAdminModule checks access to the module; the Add / Edit / Delete / Status rights are
 * checked here. Saving clears the cached header (FlushSiteLayoutCache), so the bar updates at once.
 *
 * Nothing is removed on delete: the message gets status 2 and is hidden from the list, the site and the app.
 */
class AnnouncementController extends Controller
{
    private const MODULE = 11;

    private const LIST_URL = '/admin/announcement';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $announcements = Announcements::notDeleted()
            ->when($search !== '', fn ($query) => $query->where('message', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->when(array_key_exists($status, Announcements::STATUSES), fn ($query) => $query->where('status', $status))
            ->orderBy('display_order')->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        // The bar as the site shows it now (from the cache the header uses)
        $siteText = SiteLayout::header()['announcements'];

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.announcement.index', compact('announcements', 'siteText', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.announcement.form', ['announcement' => (new Announcements())->forceFill(['status' => Announcements::ACTIVE])]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $fields = $this->validated($request);
        // Empty order: after the others (they all had 1 before, so the order was left to the database)
        $fields['display_order'] ??= (int) Announcements::notDeleted()->max('display_order') + 1;

        (new Announcements())->forceFill($fields)->save();

        return redirect(self::LIST_URL)->with('success', 'Announcement Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.announcement.form', ['announcement' => Announcements::notDeleted()->findOrFail($id)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $announcement = Announcements::notDeleted()->findOrFail($id);
        $fields = $this->validated($request);
        if ($fields['display_order'] === null) {
            unset($fields['display_order']); // empty: keep the current order
        }
        $announcement->forceFill($fields)->save();

        return redirect(self::LIST_URL)->with('success', 'Announcement Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $announcement = Announcements::notDeleted()->findOrFail($id);
        $announcement->forceFill(['status' => Announcements::DELETED])->save();

        Log::info('Announcement deleted (status 2)', [
            'id' => $announcement->id,
            'message' => Announcements::plainText($announcement->message),
            'admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect(self::LIST_URL)->with('success', 'Announcement Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $announcement = Announcements::notDeleted()->findOrFail($id);
        $announcement->forceFill([
            'status' => (int) $announcement->status === Announcements::ACTIVE ? Announcements::INACTIVE : Announcements::ACTIVE,
        ])->save();

        return redirect(self::LIST_URL)->with('success', 'Announcement Status Successfully Updated!');
    }

    /** @return array{message: string, display_order: ?int, status: int} */
    private function validated(Request $request): array
    {
        $request->merge(['display_order' => trim((string) $request->input('display_order'))]);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:65000', function ($attribute, $value, $fail) {
                if (Announcements::plainText($value) === '') {
                    $fail('The message has no text.');
                }
            }],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'status' => ['required', Rule::in(array_keys(Announcements::STATUSES))],
        ], [], ['display_order' => 'display order']);

        return [
            'message' => $data['message'],
            'display_order' => ($data['display_order'] ?? '') === '' ? null : (int) $data['display_order'],
            'status' => (int) $data['status'],
        ];
    }

    private function authorizeAction(string $action): void
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        if ($admin && !$admin->isSuperAdmin() && !in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true)) {
            abort(403, 'You do not have access to this action.');
        }
    }
}
