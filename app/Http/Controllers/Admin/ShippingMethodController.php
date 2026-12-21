<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\ShippingMethods;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Shipping Methods (module 28): the delivery choices at checkout (see ShippingMethods).
 * AuthorizeAdminModule checks access to the module; the Add / Edit / Delete / Status rights are
 * checked here.
 *
 * Checkout needs an active method for Singapore and one for overseas addresses, so the last active
 * one of a type cannot be deactivated, deleted or moved to the other type. Delete sets Status 2:
 * orders keep pointing at the method.
 */
class ShippingMethodController extends Controller
{
    private const MODULE = 28;

    private const LIST_URL = '/admin/shipping_methods';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');

        $shippingmethods = ShippingMethods::notDeleted()
            ->when($search !== '', fn ($q) => $q->where('EnName', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->when(array_key_exists($status, ShippingMethods::STATUSES) && $status !== '', fn ($q) => $q->where('Status', (int) $status))
            ->when(array_key_exists($type, ShippingMethods::TYPES) && $type !== '', fn ($q) => $q->where('shipping_type', (int) $type))
            ->orderBy('shipping_type')->orderBy('DisplayOrder')->orderBy('Id')
            ->get();

        // Orders per method, one query
        $orderCounts = $shippingmethods->isEmpty() ? collect() : DB::table('order_master')
            ->whereIn('ship_method', $shippingmethods->pluck('Id'))
            ->groupBy('ship_method')
            ->pluck(DB::raw('COUNT(*)'), 'ship_method');

        $missing = array_diff_key(ShippingMethods::TYPES, ShippingMethods::where('Status', ShippingMethods::ACTIVE)->distinct()->pluck('shipping_type')->flip()->all());

        $rights = $this->rights();

        return view('admin.shippingmethods.index', compact('shippingmethods', 'orderCounts', 'missing', 'rights', 'search', 'status', 'type'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $method = (new ShippingMethods())->forceFill([
            'Status' => ShippingMethods::ACTIVE,
            'shipping_type' => ShippingMethods::LOCAL,
            'FreeShipAvailable' => 0,
            'DisplayOrder' => (int) ShippingMethods::notDeleted()->max('DisplayOrder') + 1,
        ]);

        return view('admin.shippingmethods.form', ['method' => $method]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $method = new ShippingMethods();
        $method->forceFill($this->validated($request, $method) + ['UniqueKey' => ''])->save();

        Log::info('Shipping method created', ['id' => $method->Id, 'name' => $method->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Shipping Method Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.shippingmethods.form', ['method' => $this->find($id)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $method = $this->find($id);
        $data = $this->validated($request, $method);

        $roleBefore = ShippingMethods::checkoutRole((int) $method->shipping_type, (string) $method->EnName);
        $roleAfter = ShippingMethods::checkoutRole($data['shipping_type'], $data['EnName']);

        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $method->only(array_keys($data)))));
        $method->forceFill($data)->save();

        Log::info('Shipping method updated', ['id' => $method->Id, 'name' => $method->EnName, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        $redirect = redirect(self::LIST_URL)->with('success', 'Shipping Method Successfully Updated!');

        return $roleBefore === $roleAfter ? $redirect
            : $redirect->with('warning', '"' . $method->EnName . '" is now treated at checkout as: ' . $roleAfter . '.');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $method = $this->find($id);
        if ($message = $this->lastActiveMessage($method)) {
            return redirect(self::LIST_URL)->with('error', $message);
        }

        $method->forceFill(['Status' => ShippingMethods::DELETED])->save();

        Log::info('Shipping method deleted', ['id' => $method->Id, 'name' => $method->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Shipping Method Successfully Deleted!');
    }

    /** Flips the stored status ($status from the old links is ignored). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $method = $this->find($id);
        if ($message = $this->lastActiveMessage($method)) {
            return redirect(self::LIST_URL)->with('error', $message);
        }

        $method->forceFill(['Status' => (int) $method->Status === ShippingMethods::ACTIVE ? ShippingMethods::INACTIVE : ShippingMethods::ACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'Shipping Method Status Successfully Updated!');
    }

    private function find($id): ShippingMethods
    {
        return ShippingMethods::notDeleted()->findOrFail((int) $id);
    }

    /** The refusal message when $method is the last active method of its type, else null. */
    private function lastActiveMessage(ShippingMethods $method): ?string
    {
        $type = (int) $method->shipping_type;
        $last = (int) $method->Status === ShippingMethods::ACTIVE
            && !ShippingMethods::where('Status', ShippingMethods::ACTIVE)->where('shipping_type', $type)->where('Id', '!=', $method->Id)->exists();

        return $last
            ? 'Checkout needs an active ' . strtolower(ShippingMethods::TYPES[$type] ?? 'shipping') . ' method: activate another one first.'
            : null;
    }

    private function validated(Request $request, ShippingMethods $method): array
    {
        $request->merge(['EnName' => trim((string) $request->input('EnName'))]);

        $data = $request->validate([
            'EnName' => ['required', 'string', 'max:255', Rule::unique('shipping_methods', 'EnName')->ignore($method->Id, 'Id')->where(fn ($q) => $q->where('Status', '!=', ShippingMethods::DELETED))],
            'shipping_type' => ['required', Rule::in(array_keys(ShippingMethods::TYPES))],
            'Price' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'FreeShipAvailable' => ['nullable', 'boolean'],
            'FreeShipCost' => ['nullable', 'required_if:FreeShipAvailable,1', 'numeric', 'min:0', 'max:9999999'],
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'Status' => ['required', Rule::in(array_keys(ShippingMethods::STATUSES))],
        ], [
            'EnName.unique' => 'Another method already has this name.',
            'FreeShipCost.required_if' => 'Enter the order amount for free shipping, or untick free shipping.',
        ], [
            'EnName' => 'title', 'shipping_type' => 'shipping method for', 'Price' => 'flat price',
            'FreeShipCost' => 'free shipping amount', 'DisplayOrder' => 'display order',
        ]);

        $fields = [
            'EnName' => $data['EnName'],
            'shipping_type' => (int) $data['shipping_type'],
            'Price' => (float) ($data['Price'] ?? 0),
            'FreeShipAvailable' => !empty($data['FreeShipAvailable']) ? 1 : 0,
            'FreeShipCost' => (float) ($data['FreeShipCost'] ?? 0),
            'Status' => (int) $data['Status'],
            'DisplayOrder' => isset($data['DisplayOrder'])
                ? (int) $data['DisplayOrder']
                : ($method->exists ? (int) $method->DisplayOrder : (int) ShippingMethods::notDeleted()->max('DisplayOrder') + 1),
        ];

        // Leaving inactive, or moving to the other type, must not leave a type without an active method.
        $leaves = $fields['Status'] !== ShippingMethods::ACTIVE || $fields['shipping_type'] !== (int) $method->shipping_type;
        if ($method->exists && $leaves && ($message = $this->lastActiveMessage($method))) {
            throw ValidationException::withMessages([$fields['Status'] !== ShippingMethods::ACTIVE ? 'Status' : 'shipping_type' => $message]);
        }

        return $fields;
    }

    /** @return array{add: bool, edit: bool, delete: bool, status: bool} */
    private function rights(): array
    {
        $admin = $this->currentAdmin();
        $can = fn (string $action) => !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);

        return ['add' => $can('Add'), 'edit' => $can('Edit'), 'delete' => $can('Delete'), 'status' => $can('Status')];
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
