<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Country;
use App\Models\InternationalShipping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin > Shipping Countries (module 29): the countries customers can ship to, with their tax and
 * phone code (see Country). AuthorizeAdminModule checks access to the module; the Add / Edit /
 * Delete / Status rights are checked here.
 *
 * Delete sets country_status 2 (orders keep their country name and tax). A code is unique across
 * every row, deleted ones too, because checkout looks countries up by code. Once orders use a code
 * it cannot change, and Singapore cannot be deactivated, deleted or recoded (local shipping).
 */
class CountryController extends Controller
{
    private const MODULE = 29;

    private const LIST_URL = '/admin/country';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $countries = Country::notDeleted()
            ->select(['countryid', 'countryname', 'countrycode', 'taxtitle', 'taxpercentage', 'phonecode', 'country_status'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('countryname', 'like', $like)->orWhere('countrycode', $search)->orWhere('taxtitle', 'like', $like));
            })
            ->when(in_array($status, ['0', '1'], true), fn ($q) => $q->where('country_status', (int) $status))
            ->orderBy('countryname')
            ->paginate(25)
            ->withQueryString();

        // Zone of each country, from one query
        $zones = [];
        foreach (InternationalShipping::notDeleted()->orderBy('Id')->get(['Zone', 'CountriesList', 'Status']) as $zone) {
            foreach ($zone->countryIds() as $id) {
                $zones[$id] ??= $zone->Zone . ((int) $zone->Status === InternationalShipping::ACTIVE ? '' : ' (inactive)');
            }
        }

        // Codes used by more than one country: checkout picks one of them
        $duplicateCodes = Country::notDeleted()->selectRaw('countrycode')->groupBy('countrycode')->havingRaw('COUNT(*) > 1')->pluck('countrycode')->all();

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.country.index', compact('countries', 'zones', 'duplicateCodes', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return view('admin.country.form', ['country' => (new Country())->forceFill(['country_status' => Country::ACTIVE, 'taxpercentage' => 0]), 'codeLocked' => false]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $country = new Country();
        $country->forceFill($this->validated($request, $country))->save();

        Log::info('Country created', ['id' => $country->countryid, 'code' => $country->countrycode, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Country Successfully Created!');
    }

    public function show($id)
    {
        return redirect(self::LIST_URL);
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $country = $this->find($id);

        return view('admin.country.form', ['country' => $country, 'codeLocked' => $this->codeLocked($country)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $country = $this->find($id);
        $data = $this->validated($request, $country);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $country->only(array_keys($data)))));
        $country->forceFill($data)->save();

        Log::info('Country updated', ['id' => $country->countryid, 'code' => $country->countrycode, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Country Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $country = $this->find($id);
        if ($country->isHome()) {
            return redirect(self::LIST_URL)->with('error', 'Singapore cannot be deleted: local shipping depends on it.');
        }

        $country->forceFill(['country_status' => Country::DELETED])->save();

        Log::info('Country deleted', ['id' => $country->countryid, 'code' => $country->countrycode, 'name' => $country->countryname, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Country Successfully Deleted!');
    }

    /** Flips the country's status ($status from the old links is ignored: the stored one counts). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $country = $this->find($id);
        $active = (int) $country->country_status === Country::ACTIVE;
        if ($active && $country->isHome()) {
            return redirect(self::LIST_URL)->with('error', 'Singapore cannot be deactivated: local shipping depends on it.');
        }

        $country->forceFill(['country_status' => $active ? Country::INACTIVE : Country::ACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'Country Status Successfully Updated!');
    }

    private function find($id): Country
    {
        return Country::notDeleted()->findOrFail($id);
    }

    private function codeLocked(Country $country): bool
    {
        return $country->exists && ($country->isHome() || $country->codeInUse());
    }

    private function validated(Request $request, Country $country): array
    {
        $locked = $this->codeLocked($country);
        $request->merge([
            'countryname' => trim((string) $request->input('countryname')),
            'countrycode' => $locked ? $country->countrycode : strtoupper(trim((string) $request->input('countrycode'))),
            'taxtitle' => trim((string) $request->input('taxtitle')),
            'phonecode' => ltrim(trim((string) $request->input('phonecode')), '+'),
        ]);

        $data = $request->validate([
            'countryname' => ['required', 'string', 'max:100', Rule::unique('country', 'countryname')->ignore($country->countryid, 'countryid')->where(fn ($q) => $q->where('country_status', '!=', Country::DELETED))],
            'countrycode' => $locked ? ['required'] : ['required', 'regex:/^[A-Z]{2}$/', Rule::unique('country', 'countrycode')->ignore($country->countryid, 'countryid')],
            'taxtitle' => ['nullable', 'string', 'max:255'],
            'taxpercentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'phonecode' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'country_status' => ['required', Rule::in(array_keys(Country::STATUSES))],
        ], [
            'countryname.unique' => 'Another country already has this name.',
            'countrycode.regex' => 'The code is the 2-letter ISO code, e.g. SG.',
            'countrycode.unique' => 'Another country (maybe a deleted one) already has this code.',
        ], [
            'countryname' => 'country name', 'countrycode' => 'code', 'taxtitle' => 'tax title',
            'taxpercentage' => 'tax percentage', 'phonecode' => 'phone code', 'country_status' => 'status',
        ]);

        if ($country->isHome() && (int) $data['country_status'] !== Country::ACTIVE) {
            throw \Illuminate\Validation\ValidationException::withMessages(['country_status' => 'Singapore cannot be deactivated: local shipping depends on it.']);
        }

        return [
            'countryname' => $data['countryname'],
            'countrycode' => $data['countrycode'],
            'taxtitle' => ($data['taxtitle'] ?? '') !== '' ? $data['taxtitle'] : null,
            'taxpercentage' => (float) $data['taxpercentage'],
            'phonecode' => (int) ($data['phonecode'] ?? 0), // NOT NULL
            'country_status' => (int) $data['country_status'],
        ];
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
