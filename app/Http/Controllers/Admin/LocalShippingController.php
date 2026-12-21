<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\LocalShipping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Local Shipping Methods (module 30): Singapore delivery rates (see LocalShipping).
 * AuthorizeAdminModule checks access to the module; the Add / Edit / Delete / Status rights are
 * checked here.
 *
 * Checkout uses only the first active method (by display order), and fails without one, so the last
 * active method cannot be deactivated or deleted. Delete sets Status 2 (kept for tracing).
 */
class LocalShippingController extends Controller
{
    private const MODULE = 30;

    private const LIST_URL = '/admin/local_shipping_methods';

    private const LAST_ACTIVE = 'Singapore checkout needs an active local shipping method: activate another one first.';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $Local_shipping_methods = LocalShipping::notDeleted()
            ->select(array_merge(['Id', 'EnName', 'Hint', 'FreeShipAvailable', 'FreeShipCost', 'Status', 'DisplayOrder', 'updated_at'], array_keys(LocalShipping::BANDS)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('EnName', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('Hint', 'like', '%' . addcslashes($search, '%_\\') . '%')))
            ->when(in_array($status, ['0', '1'], true), fn ($q) => $q->where('Status', (int) $status))
            ->orderBy('DisplayOrder')->orderBy('Id')
            ->paginate(25)
            ->withQueryString();

        $checkoutId = LocalShipping::forCheckout()?->Id;

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.localshipping.index', compact('Local_shipping_methods', 'checkoutId', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $method = (new LocalShipping())->forceFill([
            'Status' => LocalShipping::ACTIVE,
            'FreeShipAvailable' => 1,
            'DisplayOrder' => (int) LocalShipping::notDeleted()->max('DisplayOrder') + 1,
        ]);

        return view('admin.localshipping.form', ['method' => $method]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $method = new LocalShipping();
        $method->forceFill($this->validated($request, $method) + ['WeightFrom' => 0, 'UniqueKey' => ''])->save();

        Log::info('Local shipping method created', ['id' => $method->Id, 'name' => $method->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Local Shipping Method Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.localshipping.form', ['method' => $this->find($id)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $method = $this->find($id);
        $data = $this->validated($request, $method);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $method->only(array_keys($data)))));
        $method->forceFill($data)->save();

        Log::info('Local shipping method updated', ['id' => $method->Id, 'name' => $method->EnName, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Local Shipping Method Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $method = $this->find($id);
        if ($this->isLastActive($method)) {
            return redirect(self::LIST_URL)->with('error', self::LAST_ACTIVE);
        }

        $method->forceFill(['Status' => LocalShipping::DELETED])->save();

        Log::info('Local shipping method deleted', ['id' => $method->Id, 'name' => $method->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Local Shipping Method Successfully Deleted!');
    }

    /** Flips the method's status ($status from the old links is ignored: the stored one counts). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $method = $this->find($id);
        if ($this->isLastActive($method)) {
            return redirect(self::LIST_URL)->with('error', self::LAST_ACTIVE);
        }

        $method->forceFill(['Status' => (int) $method->Status === LocalShipping::ACTIVE ? LocalShipping::INACTIVE : LocalShipping::ACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'Local Shipping Method Status Successfully Updated!');
    }

    private function find($id): LocalShipping
    {
        return LocalShipping::notDeleted()->findOrFail($id);
    }

    private function isLastActive(LocalShipping $method): bool
    {
        return (int) $method->Status === LocalShipping::ACTIVE
            && !LocalShipping::where('Status', LocalShipping::ACTIVE)->where('Id', '!=', $method->Id)->exists();
    }

    private function validated(Request $request, LocalShipping $method): array
    {
        $request->merge([
            'EnName' => trim((string) $request->input('EnName')),
            'Hint' => trim((string) $request->input('Hint')),
        ]);

        $price = ['nullable', 'numeric', 'min:0', 'max:99999'];
        $data = $request->validate([
            'EnName' => ['required', 'string', 'max:255', Rule::unique('local_shipping_methods', 'EnName')->ignore($method->Id, 'Id')->where(fn ($q) => $q->where('Status', '!=', LocalShipping::DELETED))],
            'Hint' => ['nullable', 'string', 'max:255'],
            'PriceRange5' => $price,
            'PriceRange15' => $price,
            'PriceRange30' => $price,
            'PriceRangeAbove30' => $price,
            'FreeShipAvailable' => ['nullable', 'boolean'],
            'FreeShipCost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'Status' => ['required', Rule::in(array_keys(LocalShipping::STATUSES))],
        ], [
            'EnName.unique' => 'Another method already has this name.',
        ], [
            'EnName' => 'delivery type', 'FreeShipCost' => 'free shipping amount', 'DisplayOrder' => 'display order',
            'PriceRange5' => '5 kg price', 'PriceRange15' => '15 kg price', 'PriceRange30' => '30 kg price', 'PriceRangeAbove30' => 'above 30 kg price',
        ]);

        $active = (int) $data['Status'] === LocalShipping::ACTIVE;
        if (!$active && $method->exists && $this->isLastActive($method)) {
            throw ValidationException::withMessages(['Status' => self::LAST_ACTIVE]);
        }
        // Checkout ships free once the cart reaches this amount: 0 would make every Singapore order free
        if ($active && (float) ($data['FreeShipCost'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['FreeShipCost' => 'An active method needs a free shipping amount above 0: checkout ships every order from this amount free.']);
        }

        $fields = [
            'EnName' => $data['EnName'],
            'Hint' => (string) ($data['Hint'] ?? ''),
            'FreeShipAvailable' => !empty($data['FreeShipAvailable']) ? 1 : 0, // was never saved on edit
            'FreeShipCost' => (float) ($data['FreeShipCost'] ?? 0),
            'Status' => (int) $data['Status'],
        ];
        foreach (array_keys(LocalShipping::BANDS) as $band) {
            $fields[$band] = (float) ($data[$band] ?? 0);
        }
        if (isset($data['DisplayOrder'])) {
            $fields['DisplayOrder'] = (int) $data['DisplayOrder'];
        } elseif (!$method->exists) {
            $fields['DisplayOrder'] = (int) LocalShipping::notDeleted()->max('DisplayOrder') + 1;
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
