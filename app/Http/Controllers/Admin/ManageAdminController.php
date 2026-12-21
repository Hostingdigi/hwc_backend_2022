<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\RoleRights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin > Manage Admin (module 33): the back-office logins. Each admin has a role (priority = role_rights.id)
 * that lists the modules and actions it may use. Super admins (priority 0) are not listed and cannot be
 * changed here. AuthorizeAdminModule checks access to the module; the Add / Edit / Delete rights are
 * checked here.
 *
 * An admin can only give a role whose rights are all in their own role (no one gives more than they have),
 * and cannot delete their own login or change their own role (they would lock themselves out).
 */
class ManageAdminController extends Controller
{
    private const MODULE = 33;

    private const LIST_URL = '/admin/manageadmin';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $role = (string) $request->query('role', '');

        $roles = RoleRights::orderBy('id')->pluck('role_name', 'id');

        $manageadmins = Admin::where('priority', '>', 0)
            ->select(['id', 'name', 'username', 'designation', 'priority', 'created_at', 'updated_at'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('username', 'like', $like)->orWhere('name', 'like', $like)->orWhere('designation', 'like', $like));
            })
            ->when(ctype_digit($role) && $roles->has((int) $role), fn ($query) => $query->where('priority', $role))
            ->orderBy('username')
            ->paginate(25)
            ->withQueryString();

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];
        $assignable = $this->assignableRoles()->keys()->all();

        return view('admin.manageadmin.index', compact('manageadmins', 'roles', 'assignable', 'moduleaccess', 'adminrole', 'search', 'role'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.manageadmin.form', ['manageadmin' => new Admin(), 'roles' => $this->assignableRoles()]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $data = $this->validated($request, new Admin());

        $manageadmin = new Admin();
        $manageadmin->forceFill($data + ['remember_token' => Str::random(60)])->save();

        Log::info('Admin login created', ['id' => $manageadmin->id, 'username' => $manageadmin->username, 'role' => $manageadmin->priority, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Admin Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $manageadmin = $this->editable($id);

        return view('admin.manageadmin.form', ['manageadmin' => $manageadmin, 'roles' => $this->assignableRoles($manageadmin)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $manageadmin = $this->editable($id);
        $data = $this->validated($request, $manageadmin);

        if (isset($data['password'])) {
            $data['remember_token'] = Str::random(60); // "remember me" cookies of the old password stop working
        }
        $changed = array_keys(array_diff_assoc(array_diff_key($data, ['password' => 1, 'remember_token' => 1]), $manageadmin->only(array_keys($data))));
        $manageadmin->forceFill($data)->save();

        Log::info('Admin login updated', [
            'id' => $manageadmin->id, 'username' => $manageadmin->username, 'changed' => $changed,
            'password_changed' => isset($data['password']), 'by_admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect(self::LIST_URL)->with('success', 'Admin Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $manageadmin = $this->editable($id);

        if ((int) $manageadmin->id === (int) Auth::guard('admin')->id()) {
            return redirect(self::LIST_URL)->with('error', 'You cannot delete your own login.');
        }

        $manageadmin->delete();

        Log::info('Admin login deleted', ['id' => $manageadmin->id, 'username' => $manageadmin->username, 'role' => $manageadmin->priority, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Admin Successfully Deleted!');
    }

    /** An admin this page may change: not a super admin, and with a role the current admin may give. */
    private function editable($id): Admin
    {
        $manageadmin = Admin::where('priority', '>', 0)->findOrFail($id);

        if (!$this->assignableRoles()->has((int) $manageadmin->priority)) {
            abort(403, 'This admin has rights you do not have.');
        }

        return $manageadmin;
    }

    /**
     * Roles the current admin may give: all for a super admin, otherwise those whose rights are all in
     * their own role. $keep: also the role $keep has now (shown in its form even when it could not be given).
     */
    private function assignableRoles(?Admin $keep = null)
    {
        $admin = $this->currentAdmin();
        $mine = $admin ? $admin->moduleRights() : [];

        return RoleRights::orderBy('id')->get(['id', 'role_name', 'rights'])
            ->filter(function ($role) use ($admin, $mine, $keep) {
                if (!$admin || $admin->isSuperAdmin() || ($keep && (int) $keep->priority === (int) $role->id)) {
                    return true;
                }
                $rights = array_filter(array_map('trim', explode(',', (string) $role->rights)), 'strlen');

                return array_diff($rights, $mine) === [];
            })
            ->pluck('role_name', 'id');
    }

    private function validated(Request $request, Admin $manageadmin): array
    {
        $request->merge([
            'username' => trim((string) $request->input('username')),
            'name' => trim((string) $request->input('name')),
            'designation' => trim((string) $request->input('designation')),
        ]);

        $isSelf = $manageadmin->exists && (int) $manageadmin->id === (int) Auth::guard('admin')->id();
        $roles = $this->assignableRoles($manageadmin)->keys()->all();

        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[A-Za-z0-9._@-]+$/', Rule::unique('admins', 'username')->ignore($manageadmin->id)],
            'name' => ['nullable', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            // Your own role cannot change here: you could lose this page
            'priority' => $isSelf ? ['required', Rule::in([(int) $manageadmin->priority])] : ['required', 'integer', Rule::in($roles)],
            'password' => [$manageadmin->exists ? 'nullable' : 'required', 'string', 'min:8', 'max:100', 'confirmed'],
        ], [
            'username.regex' => 'The username may only contain letters, numbers and . _ @ -',
            'username.unique' => 'This username is already used by another admin.',
            'priority.in' => $isSelf ? 'You cannot change your own role.' : 'Choose a role from the list.',
            'password.confirmed' => 'The two passwords do not match.',
        ], [
            'priority' => 'role',
        ]);

        $fields = [
            'username' => $data['username'],
            'name' => ($data['name'] ?? '') !== '' ? $data['name'] : $data['username'],
            'designation' => (string) ($data['designation'] ?? ''), // NOT NULL column
            'priority' => (int) $data['priority'],
        ];
        if (($data['password'] ?? '') !== '') {
            $fields['password'] = Hash::make($data['password']);
        }

        return $fields;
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
