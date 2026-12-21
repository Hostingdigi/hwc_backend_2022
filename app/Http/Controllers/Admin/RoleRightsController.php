<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\RoleRights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Role & Rights (module 32): the roles that Manage Admin gives to admins, and the modules and
 * actions each role may use (RoleRights::modules()). AuthorizeAdminModule checks access to the module;
 * the Add / Edit / Delete rights are checked here.
 *
 * No one gives more than they have: an admin who is not a super admin only sees the roles whose rights
 * are all in their own role, and can only tick rights they have. Their own role cannot be changed here
 * (they could lock themselves out). Rights a role has that the editor cannot give (or that are not in
 * the module list, e.g. old live ids) are kept as they are when the role is saved.
 *
 * role_rights has no status column, so a role is really deleted, and only when no admin has it.
 * The log keeps its name and rights.
 */
class RoleRightsController extends Controller
{
    private const MODULE = 32;

    private const LIST_URL = '/admin/roleandrights';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $rolerights = RoleRights::select(['id', 'role_name', 'rights', 'updated_at'])
            ->when($search !== '', fn ($query) => $query->where('role_name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        // Admins per role, one query
        $adminCounts = Admin::where('priority', '>', 0)
            ->whereIn('priority', $rolerights->pluck('id'))
            ->selectRaw('priority, COUNT(*) AS total')
            ->groupBy('priority')
            ->pluck('total', 'priority');

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];
        $moduleIds = RoleRights::moduleIds();
        $editable = $rolerights->getCollection()->filter(fn ($role) => $this->canChange($role))->pluck('id')->all();

        return view('admin.rolerights.index', compact('rolerights', 'adminCounts', 'moduleaccess', 'adminrole', 'moduleIds', 'editable', 'search'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.rolerights.form', ['roleright' => new RoleRights(), 'grantable' => $this->grantable(), 'kept' => []]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $roleright = new RoleRights();
        $roleright->forceFill($this->validated($request, $roleright))->save();

        Log::info('Role created', ['id' => $roleright->id, 'role_name' => $roleright->role_name, 'rights' => $roleright->rights, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Role Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $roleright = $this->editable($id);

        return view('admin.rolerights.form', ['roleright' => $roleright, 'grantable' => $this->grantable(), 'kept' => $this->kept($roleright)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $roleright = $this->editable($id);
        $before = $roleright->rightsList();
        $roleright->forceFill($this->validated($request, $roleright))->save();
        $after = $roleright->rightsList();

        Log::info('Role updated', [
            'id' => $roleright->id, 'role_name' => $roleright->role_name,
            'added' => array_values(array_diff($after, $before)), 'removed' => array_values(array_diff($before, $after)),
            'by_admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect(self::LIST_URL)->with('success', 'Role Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $roleright = $this->editable($id);

        $admins = Admin::where('priority', $roleright->id)->count();
        if ($admins > 0) {
            return redirect(self::LIST_URL)->with('error', "\"{$roleright->role_name}\" is given to {$admins} admin(s). Give them another role in Manage Admin first.");
        }

        $roleright->delete();

        Log::info('Role deleted', ['id' => $roleright->id, 'role_name' => $roleright->role_name, 'rights' => $roleright->rights, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Role Successfully Deleted!');
    }

    /** A role this page may change: not the current admin's own, and with no rights they lack. */
    private function editable($id): RoleRights
    {
        $roleright = RoleRights::findOrFail($id);

        if (!$this->canChange($roleright)) {
            abort(403, $this->isOwnRole($roleright) ? 'You cannot change your own role.' : 'This role has rights you do not have.');
        }

        return $roleright;
    }

    private function canChange(RoleRights $roleright): bool
    {
        $admin = $this->currentAdmin();
        if (!$admin || $admin->isSuperAdmin()) {
            return true;
        }

        return !$this->isOwnRole($roleright) && array_diff($roleright->rightsList(), $admin->moduleRights()) === [];
    }

    private function isOwnRole(RoleRights $roleright): bool
    {
        $admin = $this->currentAdmin();

        return $admin && (int) $admin->priority === (int) $roleright->id;
    }

    /** Rights the current admin may tick: the whole module list for a super admin, else the ones they have. */
    private function grantable(): array
    {
        $all = RoleRights::allRights();
        $admin = $this->currentAdmin();

        return !$admin || $admin->isSuperAdmin() ? $all : array_values(array_intersect($all, $admin->moduleRights()));
    }

    /** Rights of the role that the form does not offer: kept unchanged on save. */
    private function kept(RoleRights $roleright): array
    {
        return array_values(array_diff($roleright->rightsList(), $this->grantable()));
    }

    private function validated(Request $request, RoleRights $roleright): array
    {
        $request->merge(['role_name' => trim((string) $request->input('role_name'))]);
        $grantable = $this->grantable();

        $data = $request->validate([
            'role_name' => ['required', 'string', 'max:150', Rule::unique('role_rights', 'role_name')->ignore($roleright->id)],
            'rights' => ['nullable', 'array'],
            'rights.*' => ['string', Rule::in($grantable)],
        ], [
            'role_name.unique' => 'Another role already has this name.',
            'rights.*.in' => 'You can only give rights you have yourself.',
        ], [
            'role_name' => 'name',
        ]);

        $chosen = $data['rights'] ?? [];
        foreach ($chosen as $right) {
            // An action needs its page: "20_Edit" also gives "20"
            $chosen[] = strtok($right, '_');
        }

        // Form order, then the kept rights as they were
        $rights = array_merge(array_values(array_intersect($grantable, $chosen)), $roleright->exists ? $this->kept($roleright) : []);

        return ['role_name' => $data['role_name'], 'rights' => implode(',', array_unique($rights))];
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
