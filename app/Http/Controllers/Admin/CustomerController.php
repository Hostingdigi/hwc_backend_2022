<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\UserLoggedDevices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Customers (module 16). AuthorizeAdminModule checks access to the module; the Add / Edit /
 * Delete / Status rights are checked here. Delete keeps the row (cust_status 2) so orders keep
 * their customer; see Customer for the statuses.
 */
class CustomerController extends Controller
{
    private const MODULE = 16;

    private const PER_PAGE = 20;

    /** sort value => [column, direction] */
    private const SORTS = [
        'newest' => ['cust_id', 'desc'],
        'oldest' => ['cust_id', 'asc'],
        'first_asc' => ['cust_firstname', 'asc'],
        'first_desc' => ['cust_firstname', 'desc'],
        'last_asc' => ['cust_lastname', 'asc'],
        'last_desc' => ['cust_lastname', 'desc'],
    ];

    public function index(Request $request)
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'group' => (string) $request->query('group', ''),
            'status' => (string) $request->query('status', ''),
            'group_admin' => (string) $request->query('group_admin', ''),
            'sort' => array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'newest',
        ];

        [$sortColumn, $sortDirection] = self::SORTS[$filters['sort']];

        $customers = Customer::notDeleted()
            ->select(['cust_id', 'cust_firstname', 'cust_lastname', 'cust_email', 'cust_username', 'cust_phone', 'cust_type', 'cust_status', 'group_admin', 'cust_create_datetime'])
            ->when($filters['search'] !== '', fn (Builder $query) => $this->applySearch($query, $filters['search']))
            ->when(ctype_digit($filters['group']), fn (Builder $query) => $query->where('cust_type', (int) $filters['group']))
            ->when(array_key_exists($filters['status'], Customer::STATUSES), fn (Builder $query) => $query->where('cust_status', (int) $filters['status']))
            ->when(in_array($filters['group_admin'], ['0', '1'], true), fn (Builder $query) => $query->where('group_admin', (int) $filters['group_admin']))
            ->orderBy($sortColumn, $sortDirection)
            ->when($sortColumn !== 'cust_id', fn (Builder $query) => $query->orderBy('cust_id', $sortDirection)) // stable pages; same direction, so the name index is used
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Every group's name in one query (deleted ones too: customers may still point at them)
        $groupNames = CustomerGroup::query()->pluck('GroupTitle', 'Id');
        $groups = CustomerGroup::notDeleted()->orderBy('Id')->get(['Id', 'GroupTitle', 'Status']);

        /** @var \App\Models\Admin|null $admin */
        $admin = Auth::guard('admin')->user();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.customer.index', compact('customers', 'groups', 'groupNames', 'filters', 'moduleaccess', 'adminrole') + ['sorts' => self::SORTS]);
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $customer = new Customer();
        $customer->forceFill(['cust_type' => CustomerGroup::DEFAULT_ID, 'cust_status' => Customer::ACTIVE, 'cust_newsletter' => 0, 'group_admin' => 0]);

        return view('admin.customer.create', $this->formData($customer));
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $data = $this->validated($request);
        $data['cust_password'] = Hash::make($data['cust_password']);
        $data['cust_added_by'] = 'admin';

        (new Customer())->forceFill($data)->save();

        return redirect('/admin/customer')->with('success', 'Customer Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.customer.edit', $this->formData($this->findCustomer($id)));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $customer = $this->findCustomer($id);
        $data = $this->validated($request, $customer);

        // Password: only when a new one is typed
        if (($data['cust_password'] ?? '') !== '') {
            $data['cust_password'] = Hash::make($data['cust_password']);
        } else {
            unset($data['cust_password']);
        }

        $wasActive = (int) $customer->cust_status === Customer::ACTIVE;
        $customer->forceFill($data)->save();

        if ($wasActive && (int) $customer->cust_status !== Customer::ACTIVE) {
            $this->endSessions($customer);
        }

        return redirect('/admin/customer')->with('success', 'Customer Successfully Updated!');
    }

    /** Marks the customer deleted (status 2): orders, quotations and coupons keep pointing at the row. */
    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $customer = $this->findCustomer($id);
        $previousStatus = $customer->cust_status;

        $customer->forceFill(['cust_status' => Customer::DELETED])->save();
        $this->endSessions($customer);

        Log::info('Customer deleted (status 2)', [
            'cust_id' => $customer->cust_id,
            'email' => $customer->cust_email,
            'previous_status' => $previousStatus,
            'admin_id' => Auth::guard('admin')->id(),
        ]);

        return redirect('/admin/customer')->with('success', 'Customer Successfully Deleted!');
    }

    /** Toggles the status. The {status} URL segment is kept for the old links, but the saved status decides. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $customer = $this->findCustomer($id);
        $activate = (int) $customer->cust_status !== Customer::ACTIVE;

        $customer->forceFill(['cust_status' => $activate ? Customer::ACTIVE : Customer::INACTIVE])->save();
        if (!$activate) {
            $this->endSessions($customer);
        }

        return redirect()->back(fallback: url('/admin/customer'))->with('success', 'Customer Status Successfully Updated!');
    }

    /** Words in any order; each must match the name, email, username or phone. A number also matches the customer id. */
    private function applySearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $outer) use ($search) {
            $outer->where(function (Builder $words) use ($search) {
                foreach (array_slice(preg_split('/\s+/', $search), 0, 5) as $word) {
                    $like = '%' . addcslashes($word, '%_\\') . '%';
                    $words->where(fn (Builder $q) => $q
                        ->where('cust_firstname', 'like', $like)
                        ->orWhere('cust_lastname', 'like', $like)
                        ->orWhere('cust_email', 'like', $like)
                        ->orWhere('cust_username', 'like', $like)
                        ->orWhere('cust_phone', 'like', $like));
                }
            });
            if (ctype_digit($search)) {
                $outer->orWhere('cust_id', (int) $search);
            }
        });
    }

    private function formData(Customer $customer): array
    {
        // Active groups, plus the customer's own group if it is in-active, so saving does not move them
        $groups = CustomerGroup::query()
            ->where(fn ($query) => $query->where('Status', CustomerGroup::ACTIVE)->orWhere('Id', (int) $customer->cust_type))
            ->orderBy('Id')
            ->get(['Id', 'GroupTitle', 'Status']);

        $countries = Country::where('country_status', 1)
            ->orWhere('countryid', (int) $customer->cust_country)
            ->orderBy('countryname')
            ->get(['countryid', 'countryname']);

        return compact('customer', 'groups', 'countries');
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        foreach (['cust_email', 'cust_username'] as $field) {
            $request->merge([$field => trim((string) $request->input($field)) ?: null]);
        }
        // Digits only: spaces, dashes, dots, brackets and + are dropped ("+65 9173-4095" => "6591734095");
        // letters are left in, so they fail validation
        foreach (['cust_zip', 'cust_phone'] as $field) {
            $request->merge([$field => preg_replace('/[\s\-.()+\x{00A0}]/u', '', (string) $request->input($field))]);
        }

        $data = $request->validate([
            'cust_firstname' => ['required', 'string', 'max:50'],
            'cust_lastname' => ['required', 'string', 'max:50'],
            'cust_email' => ['nullable', 'required_without:cust_username', 'email', 'max:100', $this->uniqueUnlessUnchanged('cust_email', $customer)],
            'cust_username' => ['nullable', 'required_without:cust_email', 'string', 'max:100', $this->uniqueUnlessUnchanged('cust_username', $customer)],
            'cust_password' => [$customer ? 'nullable' : 'required', 'string', 'min:6', 'max:50', 'confirmed'],
            'cust_type' => ['required', 'integer', Rule::exists('groups', 'Id')->where(fn ($query) => $query
                ->where('Status', CustomerGroup::ACTIVE)
                ->when($customer, fn ($query) => $query->orWhere('Id', (int) $customer->cust_type)))],
            'group_admin' => ['nullable', 'boolean'],
            'cust_address1' => ['required', 'string', 'max:100'],
            'cust_address2' => ['nullable', 'string', 'max:100'],
            'cust_city' => ['required', 'string', 'max:50'],
            'cust_state' => ['nullable', 'string', 'max:50'],
            'cust_country' => ['required', 'integer', Rule::exists('country', 'countryid')],
            'cust_zip' => ['required', 'regex:/^[0-9]{3,10}$/'],
            'cust_phone' => ['required', 'regex:/^[0-9]{6,15}$/'],
            'cust_landline' => ['nullable', 'string', 'max:20'],
            'cust_office' => ['nullable', 'string', 'max:20'],
            'cust_newsletter' => ['nullable', 'boolean'],
            'cust_status' => ['required', Rule::in(array_keys(Customer::STATUSES))],
        ], [
            'cust_zip.regex' => 'The zip code must be 3 to 10 digits.',
            'cust_phone.regex' => 'The mobile must be 6 to 15 digits (same as registration).',
            'cust_email.required_without' => 'Enter an email (normal customer) or a username (corporate customer).',
            'cust_username.required_without' => 'Enter an email (normal customer) or a username (corporate customer).',
        ], [
            'cust_firstname' => 'first name',
            'cust_lastname' => 'last name',
            'cust_email' => 'email',
            'cust_username' => 'username',
            'cust_password' => 'password',
            'cust_type' => 'group',
            'cust_address1' => 'address line 1',
            'cust_address2' => 'address line 2',
            'cust_city' => 'city',
            'cust_state' => 'state',
            'cust_country' => 'country',
            'cust_zip' => 'zip code',
            'cust_phone' => 'mobile',
        ]);

        // Unticked checkboxes are not sent
        $data['group_admin'] = $request->boolean('group_admin') ? 1 : 0;
        $data['cust_newsletter'] = $request->boolean('cust_newsletter') ? 1 : 0;
        $data['cust_type'] = (int) $data['cust_type'];
        $data['cust_status'] = (int) $data['cust_status'];

        return $data;
    }

    /**
     * Unique among the customers not deleted, checked only when the value changes: the existing
     * data already has duplicate emails and usernames, and editing such a customer must still work.
     */
    private function uniqueUnlessUnchanged(string $column, ?Customer $customer)
    {
        return function (string $attribute, $value, \Closure $fail) use ($column, $customer) {
            if ($value === null || ($customer && strcasecmp((string) $customer->{$column}, (string) $value) === 0)) {
                return;
            }
            $taken = Customer::notDeleted()
                ->where($column, $value)
                ->when($customer, fn ($query) => $query->where('cust_id', '!=', $customer->cust_id))
                ->exists();
            if ($taken) {
                $fail($column === 'cust_email' ? 'Another customer already uses this email address.' : 'Another customer already uses this username.');
            }
        };
    }

    private function findCustomer($id): Customer
    {
        return Customer::notDeleted()->where('cust_id', (int) $id)->firstOrFail();
    }

    /** Logs the customer out of the website (CheckStatus ends flagged sessions) and revokes app v2 tokens. */
    private function endSessions(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            UserLoggedDevices::where('user_id', $customer->cust_id)->update(['is_log_off' => 1]);
            $customer->tokens()->delete();
        });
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
