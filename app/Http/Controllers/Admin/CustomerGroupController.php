<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BrandPrice;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\ProductPrices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Customer Groups (module 15). A group adjusts its customers' prices: up or down
 * (type), by an amount in SGD or a percentage (DiscountType). Customers point at a group with
 * customer_master.cust_type. AuthorizeAdminModule checks access to the module; the Add / Edit /
 * Delete / Status rights are checked here.
 */
class CustomerGroupController extends Controller
{
    private const MODULE = 15;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $unit = (string) $request->query('unit', '');

        $customergroups = CustomerGroup::notDeleted()
            ->when($search !== '', fn ($query) => $query->where('GroupTitle', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->when(array_key_exists($status, CustomerGroup::STATUSES), fn ($query) => $query->where('Status', $status))
            ->when(array_key_exists($type, CustomerGroup::TYPES), fn ($query) => $query->where('type', $type))
            ->when(array_key_exists($unit, CustomerGroup::UNITS), fn ($query) => $query->where('DiscountType', $unit))
            ->orderByDesc('Id')
            ->paginate(20)
            ->withQueryString();

        // Customers per group, for this page only: one grouped query
        $customerCounts = $customergroups->isEmpty() ? collect() : Customer::notDeleted()
            ->whereIn('cust_type', $customergroups->pluck('Id'))
            ->groupBy('cust_type')
            ->pluck(DB::raw('COUNT(*)'), 'cust_type');

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.customergroup.index', compact('customergroups', 'customerCounts', 'moduleaccess', 'adminrole', 'search', 'status', 'type', 'unit'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.customergroup.create', ['customergroup' => new CustomerGroup(['type' => 2, 'DiscountType' => 2, 'Status' => 1])]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        CustomerGroup::create($this->validated($request));

        return redirect('/admin/customergroup')->with('success', 'Customer Group Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.customergroup.edit', ['customergroup' => CustomerGroup::notDeleted()->findOrFail($id)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $customergroup = CustomerGroup::notDeleted()->findOrFail($id);
        $customergroup->update($this->validated($request, $customergroup));

        return redirect('/admin/customergroup')->with('success', 'Customer Group Successfully Updated!');
    }

    /**
     * Refused for the default group and for a group that still has customers (they would keep
     * an id that points nowhere). Nothing is removed: the group gets status 2 (deleted) and its
     * product and brand group prices status 0, and the ids of the prices that were active are
     * logged, so a delete can be traced and undone.
     */
    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $customergroup = CustomerGroup::notDeleted()->findOrFail($id);

        if ($customergroup->isDefault()) {
            return redirect('/admin/customergroup')->with('error', 'The default group "' . $customergroup->GroupTitle . '" cannot be deleted.');
        }

        $customers = Customer::notDeleted()->where('cust_type', $customergroup->Id)->count();
        if ($customers > 0) {
            return redirect('/admin/customergroup')->with('error', 'The group "' . $customergroup->GroupTitle . '" still has ' . number_format($customers) . ' customer(s). Move them to another group, or set the group In-Active instead.');
        }

        $activeProductPrices = ProductPrices::where('GroupId', $customergroup->Id)->where('Status', '!=', 0)->pluck('Id')->all();
        $activeBrandPrices = BrandPrice::where('GroupId', $customergroup->Id)->where('Status', '!=', 0)->pluck('Id')->all();

        DB::transaction(function () use ($customergroup) {
            ProductPrices::where('GroupId', $customergroup->Id)->update(['Status' => 0]);
            BrandPrice::where('GroupId', $customergroup->Id)->update(['Status' => 0]);
            $customergroup->update(['Status' => CustomerGroup::DELETED]);
        });

        Log::info('Customer group deleted (status 2)', [
            'group_id' => $customergroup->Id,
            'title' => $customergroup->GroupTitle,
            'admin_id' => Auth::guard('admin')->id(),
            'product_prices_deactivated' => $activeProductPrices,
            'brand_prices_deactivated' => $activeBrandPrices,
        ]);

        return redirect('/admin/customergroup')->with('success', 'Customer Group Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $customergroup = CustomerGroup::notDeleted()->findOrFail($id);
        $customergroup->update(['Status' => (int) $customergroup->Status === CustomerGroup::ACTIVE ? CustomerGroup::INACTIVE : CustomerGroup::ACTIVE]);

        return redirect('/admin/customergroup')->with('success', 'Group Status Successfully Updated!');
    }

    private function validated(Request $request, ?CustomerGroup $ignore = null): array
    {
        $request->merge(['GroupTitle' => trim((string) $request->input('GroupTitle'))]);

        $data = $request->validate([
            'GroupTitle' => ['required', 'string', 'max:255', Rule::unique('groups', 'GroupTitle')->ignore($ignore?->Id, 'Id')->where(fn ($query) => $query->where('Status', '!=', CustomerGroup::DELETED))],
            'type' => ['required', Rule::in(array_keys(CustomerGroup::TYPES))],
            'DiscountType' => ['required', Rule::in(array_keys(CustomerGroup::UNITS))],
            // Whole numbers: the column is an integer. A discount over 100% would make prices negative.
            'DiscountValue' => ['required', 'integer', 'min:0', 'max:' . ($request->input('type') == CustomerGroup::TYPE_DISCOUNT && $request->input('DiscountType') == CustomerGroup::UNIT_PERCENT ? 100 : 100000)],
            'Status' => ['required', Rule::in(array_keys(CustomerGroup::STATUSES))],
        ], [
            'GroupTitle.unique' => 'A group with this name already exists.',
            'DiscountValue.integer' => 'The price adjustment must be a whole number.',
            'DiscountValue.max' => 'The price adjustment cannot be more than :max.',
        ], [
            'GroupTitle' => 'group name',
            'DiscountValue' => 'price adjustment',
        ]);

        foreach (['type', 'DiscountType', 'DiscountValue', 'Status'] as $key) {
            $data[$key] = (int) $data[$key];
        }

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
