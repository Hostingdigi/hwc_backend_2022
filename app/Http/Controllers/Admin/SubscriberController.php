<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Admin > Newsletter subscribers (module 24). AuthorizeAdminModule checks access to the module;
 * the Add / Edit / Delete / Status rights the list page shows or hides are checked here too.
 */
class SubscriberController extends Controller
{
    private const MODULE = 24;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $subscribers = Subscriber::query()
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $query->where('email', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('ContactNo', 'like', "%{$search}%");
            }))
            ->when(in_array($status, ['0', '1'], true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.subsriber.index', compact('subscribers', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.subsriber.add');
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        Subscriber::create($this->validated($request));

        return redirect('/admin/subscriber')->with('success', 'Subscriber Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $subscriber = Subscriber::findOrFail($id);

        return view('admin.subsriber.edit', compact('subscriber'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $subscriber = Subscriber::findOrFail($id);
        $subscriber->update($this->validated($request, $subscriber->id));

        return redirect('/admin/subscriber')->with('success', 'Subscriber Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        Subscriber::findOrFail($id)->delete();

        return redirect('/admin/subscriber')->with('success', 'Subscriber Successfully Deleted!');
    }

    /**
     * Toggles active / inactive. The {status} in the URL is ignored: the stored status is flipped,
     * so a stale list page can't set the wrong value.
     */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $subscriber = Subscriber::findOrFail($id);
        $subscriber->update(['status' => (int) $subscriber->status === 1 ? 0 : 1]);

        return redirect('/admin/subscriber')->with('success', 'Subscriber Status Successfully Updated!');
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('subscriber', 'email')->ignore($ignoreId)],
            'ContactNo' => ['nullable', 'string', 'max:100'],
            'status' => ['required', Rule::in(['0', '1'])],
        ], [
            'email.unique' => 'This email address is already a subscriber.',
        ]);

        $data['email'] = strtolower(trim($data['email']));

        return $data;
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
