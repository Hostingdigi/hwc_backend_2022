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
use Illuminate\Validation\Validator;

/**
 * Admin > International Shipping Methods (module 31): the overseas zones, their countries and rates
 * (see InternationalShipping). AuthorizeAdminModule checks access to the module; the Add / Edit /
 * Delete / Status rights are checked here.
 *
 * A country can be in one zone only (checkout takes the first active zone that lists it), and an
 * active zone needs bands up to 30 kg: a parcel heavier than the last band used to ship for free.
 * Delete sets Status 2 (kept for tracing, never used by checkout).
 */
class InternationalShippingController extends Controller
{
    private const MODULE = 31;

    private const LIST_URL = '/admin/international_shipping_methods';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');

        $countryNames = Country::orderBy('countryname')->pluck('countryname', 'countryid');

        $query = InternationalShipping::notDeleted()
            ->select(['Id', 'Zone', 'CountriesList', 'ShipCost', 'PriceRange70', 'PriceRange300', 'PriceRange99999', 'FreeShippingCost', 'Status', 'updated_at'])
            ->when(in_array($status, ['0', '1'], true), fn ($q) => $q->where('Status', (int) $status));

        if ($search !== '') {
            // Zone name, or a zone that lists a country with this name
            $ids = $countryNames->filter(fn ($name) => stripos((string) $name, $search) !== false)->keys();
            $query->where(function ($q) use ($search, $ids) {
                $q->where('Zone', 'like', '%' . addcslashes($search, '%_\\') . '%');
                foreach ($ids as $id) {
                    $q->orWhereRaw("FIND_IN_SET(?, REPLACE(CountriesList, ' ', ''))", [$id]);
                }
            });
        }

        $internationalshippings = $query->orderBy('Id')->paginate(25)->withQueryString();

        // Active countries that no active zone lists: they cannot be priced at checkout
        $covered = InternationalShipping::where('Status', InternationalShipping::ACTIVE)->pluck('CountriesList')
            ->flatMap(fn ($list) => InternationalShipping::parseIds($list))->all();
        $singapore = Country::where('countrycode', 'SG')->value('countryid');
        $uncovered = Country::where('country_status', 1)
            ->whereNotIn('countryid', array_merge($covered, [(int) $singapore]))
            ->orderBy('countryname')->pluck('countryname')->all();

        $admin = $this->currentAdmin();
        $adminrole = $admin ? (int) $admin->priority : 0;
        $moduleaccess = $admin ? $admin->moduleRights() : [];

        return view('admin.internationalshipping.index', compact('internationalshippings', 'countryNames', 'uncovered', 'moduleaccess', 'adminrole', 'search', 'status'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        return $this->form((new InternationalShipping())->forceFill(['Status' => InternationalShipping::ACTIVE]));
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $zone = new InternationalShipping();
        $zone->forceFill($this->validated($request, $zone))->save();

        Log::info('International shipping zone created', ['id' => $zone->Id, 'zone' => $zone->Zone, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'International Shipping Method Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return $this->form($this->find($id));
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $zone = $this->find($id);
        $data = $this->validated($request, $zone);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $zone->only(array_keys($data)))));
        $zone->forceFill($data)->save();

        Log::info('International shipping zone updated', ['id' => $zone->Id, 'zone' => $zone->Zone, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'International Shipping Method Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $zone = $this->find($id);
        $zone->forceFill(['Status' => InternationalShipping::DELETED])->save();

        Log::info('International shipping zone deleted', ['id' => $zone->Id, 'zone' => $zone->Zone, 'countries' => $zone->CountriesList, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'International Shipping Method Successfully Deleted!');
    }

    /** Flips the zone's status ($status from the old links is ignored: the stored one counts). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $zone = $this->find($id);
        $activate = (int) $zone->Status !== InternationalShipping::ACTIVE;

        if ($activate && ($problem = $this->activationProblem($zone))) {
            return redirect(self::LIST_URL)->with('error', "\"{$zone->Zone}\" cannot be activated: {$problem}");
        }

        $zone->forceFill(['Status' => $activate ? InternationalShipping::ACTIVE : InternationalShipping::INACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'International Shipping Method Status Successfully Updated!');
    }

    private function form(InternationalShipping $zone)
    {
        // Countries other zones already list => that zone's name (shown, not selectable)
        $taken = [];
        foreach (InternationalShipping::notDeleted()->where('Id', '!=', (int) $zone->Id)->get(['Id', 'Zone', 'CountriesList']) as $other) {
            foreach ($other->countryIds() as $countryId) {
                $taken[$countryId] = $other->Zone;
            }
        }

        // Deleted countries only when the zone still lists them
        $countries = Country::where(fn ($q) => $q->notDeleted()->orWhereIn('countryid', $zone->countryIds()))
            ->orderBy('countryname')->get(['countryid', 'countryname', 'country_status']);

        return view('admin.internationalshipping.form', ['zone' => $zone, 'countries' => $countries, 'taken' => $taken]);
    }

    private function find($id): InternationalShipping
    {
        return InternationalShipping::notDeleted()->findOrFail($id);
    }

    /** Why an inactive zone could not be activated as it is, or null. */
    private function activationProblem(InternationalShipping $zone): ?string
    {
        $bands = InternationalShipping::bands($zone->ShipCost);
        if (!$bands || end($bands)[0] < InternationalShipping::BAND_LIMIT_KG) {
            return 'its shipping amounts must reach ' . InternationalShipping::BAND_LIMIT_KG . ' kg. Edit it first.';
        }
        if (!$zone->countryIds()) {
            return 'it has no countries. Edit it first.';
        }

        return null;
    }

    private function validated(Request $request, InternationalShipping $zone): array
    {
        $request->merge([
            'Zone' => trim((string) $request->input('Zone')),
            'ShipCost' => trim((string) $request->input('ShipCost')),
        ]);

        $validator = validator($request->all(), [
            'Zone' => ['required', 'string', 'max:255', Rule::unique('international_shipping_methods', 'Zone')->ignore($zone->Id, 'Id')->where(fn ($q) => $q->where('Status', '!=', InternationalShipping::DELETED))],
            'CountryIds' => ['nullable', 'array'],
            'CountryIds.*' => ['integer', Rule::exists('country', 'countryid')],
            'ShipCost' => ['nullable', 'string', 'max:5000'],
            'PriceRange70' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'PriceRange300' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'PriceRange99999' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'FreeShippingCost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'Status' => ['required', Rule::in(array_keys(InternationalShipping::STATUSES))],
        ], [
            'Zone.unique' => 'Another zone already has this name.',
            'CountryIds.*.exists' => 'Choose countries from the list.',
        ], [
            'ShipCost' => 'shipping amount', 'PriceRange70' => '30.1–70 kg rate', 'PriceRange300' => '70.1–300 kg rate',
            'PriceRange99999' => 'over 300 kg rate', 'FreeShippingCost' => 'free shipping amount', 'CountryIds' => 'countries',
        ]);

        $validator->after(function (Validator $v) use ($request, $zone) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $active = (int) $request->input('Status') === InternationalShipping::ACTIVE;

            $bands = InternationalShipping::bands($request->input('ShipCost'));
            if ($bands === null) {
                $v->errors()->add('ShipCost', 'Write the shipping amount as "kg:price" pairs separated by commas, e.g. 0.5:10.66,1:11.13');
            } elseif ($bands) {
                $weights = array_column($bands, 0);
                $sorted = $weights;
                sort($sorted);
                if ($weights !== $sorted || count(array_unique($weights)) !== count($weights)) {
                    $v->errors()->add('ShipCost', 'The weights in the shipping amount must go up, each once.');
                } elseif ($active && end($weights) < InternationalShipping::BAND_LIMIT_KG) {
                    $v->errors()->add('ShipCost', 'The shipping amount must reach ' . InternationalShipping::BAND_LIMIT_KG . ' kg (heavier parcels use the per-kg rates); a parcel above the last weight would ship free.');
                }
            } elseif ($active) {
                $v->errors()->add('ShipCost', 'An active zone needs a shipping amount.');
            }

            $countries = InternationalShipping::parseIds(implode(',', (array) $request->input('CountryIds', [])));
            if ($active && !$countries) {
                $v->errors()->add('CountryIds', 'An active zone needs at least one country.');
            }

            // One zone per country
            $clashes = [];
            foreach (InternationalShipping::notDeleted()->where('Id', '!=', (int) $zone->Id)->get(['Zone', 'CountriesList']) as $other) {
                foreach (array_intersect($countries, $other->countryIds()) as $countryId) {
                    $clashes[$countryId] = $other->Zone;
                }
            }
            if ($clashes) {
                $names = Country::whereIn('countryid', array_keys($clashes))->pluck('countryname', 'countryid');
                $clashes = array_map(fn ($id) => ($names[$id] ?? "#{$id}") . ' (' . $clashes[$id] . ')', array_keys($clashes));
                $v->errors()->add('CountryIds', 'Already in another zone, remove them there first: ' . implode(', ', $clashes));
            }
        });

        $data = $validator->validate();

        $bands = InternationalShipping::bands($data['ShipCost'] ?? '') ?: [];

        return [
            'Zone' => $data['Zone'],
            'CountriesList' => implode(',', InternationalShipping::parseIds(implode(',', $data['CountryIds'] ?? []))),
            // Stored the way checkout reads it: "kg:price,kg:price"
            'ShipCost' => implode(',', array_map(fn ($b) => self::number($b[0]) . ':' . number_format($b[1], 2, '.', ''), $bands)),
            'PriceRange70' => (float) ($data['PriceRange70'] ?? 0),
            'PriceRange300' => (float) ($data['PriceRange300'] ?? 0),
            'PriceRange99999' => (float) ($data['PriceRange99999'] ?? 0),
            'FreeShippingCost' => (float) ($data['FreeShippingCost'] ?? 0),
            'Status' => (int) $data['Status'],
        ];
    }

    /** 0.5 => "0.5", 1.0 => "1" */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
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
