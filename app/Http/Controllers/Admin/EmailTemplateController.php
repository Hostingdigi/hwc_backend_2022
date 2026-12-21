<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Email Templates (module 12): the texts of the emails the site sends. The code picks the active
 * template of a type, so each type has one template. AuthorizeAdminModule checks access to the module;
 * the Add / Edit / Delete / Status rights are checked here.
 *
 * Nothing is removed on delete: the template gets status 2 and is hidden from the list (its email is
 * no longer sent, as when it is in-active).
 */
class EmailTemplateController extends Controller
{
    private const MODULE = 12;

    private const LIST_URL = '/admin/emailtemplate';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $type = (string) $request->query('type', '');
        $status = (string) $request->query('status', '');

        $emailtemplates = EmailTemplate::notDeleted()
            ->select(['id', 'templatename', 'subject', 'status', 'template_type', 'updated_at'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('templatename', 'like', $like)->orWhere('subject', 'like', $like));
            })
            ->when(array_key_exists($type, EmailTemplate::TYPES), fn ($query) => $query->where('template_type', $type))
            ->when(array_key_exists($status, EmailTemplate::STATUSES), fn ($query) => $query->where('status', $status))
            ->orderBy('template_type')->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.emailtemplate.index', compact('emailtemplates', 'moduleaccess', 'adminrole', 'search', 'type', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.emailtemplate.form', [
            'emailtemplate' => (new EmailTemplate())->forceFill(['status' => EmailTemplate::ACTIVE]),
            'takenTypes' => $this->takenTypes(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        (new EmailTemplate())->forceFill($this->validated($request))->save();

        return redirect(self::LIST_URL)->with('success', 'Email Template Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $emailtemplate = EmailTemplate::notDeleted()->findOrFail($id);

        return view('admin.emailtemplate.form', ['emailtemplate' => $emailtemplate, 'takenTypes' => $this->takenTypes($emailtemplate)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $emailtemplate = EmailTemplate::notDeleted()->findOrFail($id);
        $before = EmailTemplate::placeholders($emailtemplate->subject . ' ' . $emailtemplate->content);

        $emailtemplate->forceFill($this->validated($request, $emailtemplate))->save();

        // A placeholder taken out of the text is no longer filled in: say so (it may be on purpose)
        $removed = array_diff($before, EmailTemplate::placeholders($emailtemplate->subject . ' ' . $emailtemplate->content));
        $redirect = redirect(self::LIST_URL)->with('success', 'Email Template Successfully Updated!');

        return $removed
            ? $redirect->with('warning', '"' . $emailtemplate->templatename . '" no longer has ' . implode(', ', $removed) . '. Add it back if the email still needs it.')
            : $redirect;
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $emailtemplate = EmailTemplate::notDeleted()->findOrFail($id);
        $emailtemplate->forceFill(['status' => EmailTemplate::DELETED])->save();

        Log::info('Email template deleted (status 2)', [
            'id' => $emailtemplate->id,
            'name' => $emailtemplate->templatename,
            'template_type' => $emailtemplate->template_type,
            'admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect(self::LIST_URL)->with('success', 'Email Template Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $emailtemplate = EmailTemplate::notDeleted()->findOrFail($id);
        $emailtemplate->forceFill([
            'status' => (int) $emailtemplate->status === EmailTemplate::ACTIVE ? EmailTemplate::INACTIVE : EmailTemplate::ACTIVE,
        ])->save();

        return redirect(self::LIST_URL)->with('success', 'Email Template Status Successfully Updated!');
    }

    /** Types that already have a template: type => template name */
    private function takenTypes(?EmailTemplate $except = null): array
    {
        return EmailTemplate::notDeleted()
            ->when($except, fn ($query) => $query->where('id', '!=', $except->id))
            ->pluck('templatename', 'template_type')->all();
    }

    private function validated(Request $request, ?EmailTemplate $emailtemplate = null): array
    {
        $request->merge([
            'templatename' => trim((string) $request->input('templatename')),
            'subject' => trim((string) $request->input('subject')),
        ]);

        $data = $request->validate([
            'templatename' => ['required', 'string', 'max:255'],
            'template_type' => [
                'required', Rule::in(array_keys(EmailTemplate::TYPES)),
                // The code sends the template of a type: two would leave it to chance which one goes out
                Rule::unique('emailtemplate', 'template_type')->ignore($emailtemplate?->id)
                    ->where(fn ($query) => $query->where('status', '!=', EmailTemplate::DELETED)),
            ],
            'subject' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:1000000'],
            'status' => ['required', Rule::in(array_keys(EmailTemplate::STATUSES))],
        ], [
            'template_type.unique' => 'There is already a template of this type. Edit that one instead.',
        ], [
            'templatename' => 'template name',
            'template_type' => 'template type',
        ]);

        return [
            'templatename' => $data['templatename'],
            'template_type' => (int) $data['template_type'],
            'subject' => $data['subject'],
            'content' => $data['content'],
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
