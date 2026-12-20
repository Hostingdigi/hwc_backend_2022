<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Couponcode;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Admin > Coupon codes (module 17). AuthorizeAdminModule checks access to the module;
 * the Add / Edit / Delete / Status rights are checked here too, not only in the list page.
 *
 * How a coupon is applied at checkout is in App\Services\Coupons (web) and
 * CartMobileController::discountcoupon (app). 0 in customer_id / category_id / brand_id means "any".
 *
 * Status (Couponcode constants): 0 inactive, 1 active, 2 expired (coupons:expire), 3 deleted.
 * Delete only sets status 3, so orders keep their coupon; deleted coupons are hidden here.
 */
class CouponcodeController extends Controller
{
    private const MODULE = 17;

    public const DISCOUNT_TYPES = [1 => 'Percentage', 2 => 'Fixed Amount'];

    // Also decides how nooftimes is counted: per customer (1, 3) or in total (2)
    public const CUSTOMER_TYPES = [1 => 'Individual', 2 => 'Overall', 3 => 'Group Admin'];

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $couponcodes = Couponcode::notDeleted()
            ->withCount('usages')
            ->when($search !== '', fn ($query) => $query->where('coupon_code', 'like', "%{$search}%"))
            ->when(in_array($status, ['0', '1', '2'], true), fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        // Names for the restrictions shown in the list: one query per table for the whole page
        $customers = Customer::whereIn('cust_id', $couponcodes->pluck('customer_id')->filter()->unique())
            ->get(['cust_id', 'cust_firstname', 'cust_lastname', 'cust_email'])->keyBy('cust_id');
        $categories = Category::whereIn('TypeId', $couponcodes->pluck('category_id')->filter()->unique())->pluck('EnName', 'TypeId');
        $brands = Brand::whereIn('BrandId', $couponcodes->pluck('brand_id')->filter()->unique())->pluck('EnName', 'BrandId');

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.couponcode.index', compact('couponcodes', 'customers', 'categories', 'brands', 'search', 'status', 'moduleaccess', 'adminrole'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $defaults = (new Couponcode())->forceFill(['discount_type' => 1, 'customer_type' => 1, 'status' => 1]);

        return view('admin.couponcode.create', $this->formData($defaults));
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $coupon = new Couponcode();
        $coupon->forceFill($this->validated($request))->save();

        return redirect('/admin/couponcode')->with('success', 'Coupon code ' . $coupon->coupon_code . ' successfully created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.couponcode.edit', $this->formData(Couponcode::notDeleted()->findOrFail($id)));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $coupon = Couponcode::notDeleted()->findOrFail($id);
        $coupon->forceFill($this->validated($request, $coupon->id))->save();

        return redirect('/admin/couponcode')->with('success', 'Coupon code ' . $coupon->coupon_code . ' successfully updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        // Kept as status 3 (deleted), so orders that used it still show which coupon it was
        $coupon = Couponcode::notDeleted()->findOrFail($id);
        $coupon->forceFill(['status' => Couponcode::DELETED])->save();

        return redirect('/admin/couponcode')->with('success', 'Coupon code ' . $coupon->coupon_code . ' successfully deleted!');
    }

    /**
     * Toggles active / inactive. The {status} in the URL is ignored: the stored status is flipped,
     * so a stale list page can't set the wrong value. An expired coupon can be re-activated only
     * once its validity date has been moved to today or later (Edit).
     */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $coupon = Couponcode::notDeleted()->findOrFail($id);

        if ((int) $coupon->status === Couponcode::EXPIRED && self::isPastValidity($coupon->validity)) {
            return redirect('/admin/couponcode')->with('error', 'Coupon code ' . $coupon->coupon_code . ' has expired. Edit it and set a new validity date to use it again.');
        }

        $coupon->forceFill(['status' => (int) $coupon->status === Couponcode::ACTIVE ? Couponcode::INACTIVE : Couponcode::ACTIVE])->save();

        return redirect('/admin/couponcode')->with('success', 'Coupon code ' . $coupon->coupon_code . ' status successfully updated!');
    }

    /**
     * GET /admin/couponcode/customers?q=...: customer search for the form's select2 box.
     * The form used to list every active customer (100,000+) in one dropdown.
     */
    public function customers(Request $request)
    {
        if (!$this->can('Add') && !$this->can('Edit')) {
            abort(403, 'You do not have access to this action.');
        }

        $term = trim((string) $request->query('q', ''));
        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $customers = Customer::where('cust_status', 1)
            ->where(function ($query) use ($term) {
                $query->where('cust_email', 'like', "%{$term}%")
                    ->orWhere('cust_firstname', 'like', "%{$term}%")
                    ->orWhere('cust_lastname', 'like', "%{$term}%");
                if (ctype_digit($term)) {
                    $query->orWhere('cust_id', (int) $term);
                }
            })
            ->orderBy('cust_firstname')
            ->limit(20)
            ->get(['cust_id', 'cust_firstname', 'cust_lastname', 'cust_email']);

        return response()->json([
            'results' => $customers->map(fn ($customer) => ['id' => $customer->cust_id, 'text' => self::customerLabel($customer)])->values(),
        ]);
    }

    public static function customerLabel($customer): string
    {
        return trim($customer->cust_firstname . ' ' . $customer->cust_lastname) . ' - ' . $customer->cust_email;
    }

    private function formData(Couponcode $couponcode): array
    {
        $customer = $couponcode->customer_id
            ? Customer::where('cust_id', $couponcode->customer_id)->first(['cust_id', 'cust_firstname', 'cust_lastname', 'cust_email'])
            : null;

        // A customer picked before a failed save is shown again
        if (old('customer_id') && (int) old('customer_id') !== (int) $couponcode->customer_id) {
            $customer = Customer::where('cust_id', old('customer_id'))->first(['cust_id', 'cust_firstname', 'cust_lastname', 'cust_email']);
        }

        return [
            'couponcode' => $couponcode,
            'selectedCustomer' => $customer,
            'categoryOptions' => $this->categoryOptions(),
            'brands' => Brand::orderBy('EnName')->get(['BrandId', 'EnName']),
            'discountTypes' => self::DISCOUNT_TYPES,
            'customerTypes' => self::CUSTOMER_TYPES,
        ];
    }

    /**
     * Category > sub-category > sub-sub-category, as [TypeId => label], from one query
     * (the form used to run a query for every category and sub-category).
     */
    private function categoryOptions(): array
    {
        $byParent = Category::orderBy('EnName')->get(['TypeId', 'EnName', 'ParentLevel'])->groupBy('ParentLevel');

        $options = [];
        $add = function ($parentId, $depth) use (&$add, &$options, $byParent) {
            if ($depth > 2) {
                return;
            }
            foreach ($byParent->get($parentId, []) as $category) {
                $options[$category->TypeId] = str_repeat("\u{00A0}\u{00A0}\u{00A0}\u{00A0}", $depth) . str_repeat('>', $depth) . ($depth ? ' ' : '') . $category->EnName;
                $add($category->TypeId, $depth + 1);
            }
        };
        $add(0, 0);

        return $options;
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        $request->merge(['coupon_code' => trim((string) $request->input('coupon_code'))]);

        $data = $request->validate([
            // A deleted coupon's code can be used again
            'coupon_code' => ['required', 'string', 'max:50', Rule::unique('coupon_code', 'coupon_code')->ignore($ignoreId)->where(fn ($query) => $query->where('status', '!=', Couponcode::DELETED))],
            'customer_id' => ['nullable', 'integer', Rule::when((int) $request->input('customer_id') > 0, [Rule::exists('customer_master', 'cust_id')])],
            'category_id' => ['nullable', 'integer', Rule::when((int) $request->input('category_id') > 0, [Rule::exists('types', 'TypeId')])],
            'brand_id' => ['nullable', 'integer', Rule::when((int) $request->input('brand_id') > 0, [Rule::exists('brands', 'BrandId')])],
            'validity' => ['required', 'date_format:Y-m-d'],
            'nooftimes' => ['required', 'integer', 'min:1', 'max:1000000'],
            'discount_type' => ['required', Rule::in(array_keys(self::DISCOUNT_TYPES))],
            'discount' => ['required', 'numeric', 'gt:0', Rule::when((int) $request->input('discount_type') === 1, ['max:100'], ['max:99999999'])],
            'customer_type' => ['required', Rule::in(array_keys(self::CUSTOMER_TYPES))],
            'status' => ['required', Rule::in(array_keys(Couponcode::STATUSES))],
        ], [
            'coupon_code.unique' => 'This coupon code already exists.',
            'validity.date_format' => 'The validity must be a date (YYYY-MM-DD).',
            'nooftimes.min' => 'No of times must be at least 1.',
            'discount.max' => 'A percentage discount cannot be more than 100.',
        ]);

        // The table stores 0 for "any customer / category / brand" (the columns are NOT NULL)
        foreach (['customer_id', 'category_id', 'brand_id'] as $field) {
            $data[$field] = (int) ($data[$field] ?? 0);
        }

        // Active with a date already past is saved as expired (what coupons:expire would do tonight)
        $data['status'] = (int) $data['status'];
        if ($data['status'] === Couponcode::ACTIVE && self::isPastValidity($data['validity'])) {
            $data['status'] = Couponcode::EXPIRED;
        }

        return $data;
    }

    public static function isPastValidity($validity): bool
    {
        return !$validity || substr((string) $validity, 0, 10) < now()->toDateString();
    }

    private function can(string $action): bool
    {
        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();

        return !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);
    }

    private function authorizeAction(string $action): void
    {
        if (!$this->can($action)) {
            abort(403, 'You do not have access to this action.');
        }
    }
}
