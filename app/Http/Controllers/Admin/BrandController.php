<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\BrandPrice;
use App\Models\CustomerGroup;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Brands (module 19) and each brand's customer group prices (see Brand, BrandPrice).
 * AuthorizeAdminModule checks access to the module; the Add / Edit / Delete / Status /
 * Bulk Action rights are checked here. Group prices need Edit.
 *
 * Delete sets BrandStatus 2, and only for a brand without products. The page URL (UniqueKey) is
 * unique among brands that are not deleted: the storefront opens /brand/{key}. The SiteLayout menu
 * cache is flushed by FlushSiteLayoutCache on every POST here.
 */
class BrandController extends Controller
{
    private const MODULE = 19;

    private const LIST_URL = '/admin/brands';

    private const PER_PAGE = 50;

    /** bulk action => [right, fields to set] */
    private const BULK_SET = [
        'status_active' => ['Status', ['BrandStatus' => Brand::ACTIVE]],
        'status_inactive' => ['Status', ['BrandStatus' => Brand::INACTIVE]],
        'assign_promo' => ['Bulk Action', ['dis_type' => 1]],
        'remove_promo' => ['Bulk Action', ['dis_type' => 0]],
        'assign_papular' => ['Bulk Action', ['PopularBrand' => 1]],
        'remove_papular' => ['Bulk Action', ['PopularBrand' => 0]],
        'exclude_discount' => ['Bulk Action', ['exclude_global_dis' => 1]],
        'include_discount' => ['Bulk Action', ['exclude_global_dis' => 0]],
    ];

    public function index(Request $request)
    {
        $filters = [
            'EnName' => trim((string) $request->query('EnName', '')),
            'Nametype' => (string) $request->query('Nametype', '2'),
            'PopularBrand' => (string) $request->query('PopularBrand', ''),
            'dis_type' => (string) $request->query('dis_type', ''),
            'exclude_global_dis' => (string) $request->query('exclude_global_dis', ''),
            'BrandStatus' => (string) $request->query('BrandStatus', ''),
        ];

        $brands = Brand::notDeleted()
            ->when($filters['EnName'] !== '', function ($q) use ($filters) {
                $filters['Nametype'] === '1'
                    ? $q->where('EnName', $filters['EnName'])
                    : $q->where(fn ($w) => $w->where('EnName', 'like', '%' . addcslashes($filters['EnName'], '%_\\') . '%')
                        ->orWhere('UniqueKey', 'like', '%' . addcslashes($filters['EnName'], '%_\\') . '%'));
            })
            ->when(in_array($filters['PopularBrand'], ['0', '1'], true), fn ($q) => $q->where('PopularBrand', (int) $filters['PopularBrand']))
            ->when(in_array($filters['dis_type'], ['0', '1'], true), fn ($q) => $q->where('dis_type', (int) $filters['dis_type']))
            ->when(in_array($filters['exclude_global_dis'], ['0', '1'], true), fn ($q) => $q->where('exclude_global_dis', (int) $filters['exclude_global_dis']))
            ->when(in_array($filters['BrandStatus'], ['0', '1'], true), fn ($q) => $q->where('BrandStatus', (int) $filters['BrandStatus']))
            ->orderByDesc('BrandId')
            ->paginate(self::PER_PAGE, ['BrandId', 'EnName', 'UniqueKey', 'Image', 'PopularBrand', 'dis_type', 'exclude_global_dis', 'BrandStatus', 'DisplayOrder'])
            ->withQueryString();

        // One query each for the page: product counts and the General Members price
        $pageIds = $brands->getCollection()->pluck('BrandId')->all();
        $productCounts = $pageIds ? Product::notDeleted()->whereIn('Brand', $pageIds)->groupBy('Brand')->pluck(DB::raw('COUNT(*)'), 'Brand') : collect();
        $generalPrices = $pageIds ? BrandPrice::whereIn('Brand', $pageIds)->where('GroupId', BrandPrice::GENERAL_GROUP)
            ->where('Status', BrandPrice::ACTIVE)->orderBy('Id')->get(['Brand', 'type', 'Price'])->unique('Brand')->keyBy('Brand') : collect();

        // Page URLs used by more than one brand: /brand/{key} opens only one of them
        $duplicateKeys = Brand::notDeleted()->selectRaw('LOWER(UniqueKey) as k')->groupBy('k')->havingRaw('COUNT(*) > 1')->pluck('k')->all();

        $rights = $this->rights();

        return view('admin.brand.index', compact('brands', 'filters', 'productCounts', 'generalPrices', 'duplicateKeys', 'rights'));
    }

    public function create()
    {
        $this->authorizeAction('Add');

        $brand = (new Brand())->forceFill(['BrandStatus' => Brand::ACTIVE, 'PopularBrand' => 0, 'youtube_available' => 0, 'dis_type' => 0, 'exclude_global_dis' => 0]);

        return view('admin.brand.form', ['brand' => $brand]);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');

        $brand = new Brand();
        $brand->forceFill($this->validated($request, $brand) + ['ParentLevel' => 0])->save();

        Log::info('Brand created', ['id' => $brand->BrandId, 'name' => $brand->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Brand Successfully Created!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return view('admin.brand.form', ['brand' => $this->find($id)]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $brand = $this->find($id);
        $data = $this->validated($request, $brand);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $brand->only(array_keys($data)))));
        $brand->forceFill($data)->save();

        Log::info('Brand updated', ['id' => $brand->BrandId, 'name' => $brand->EnName, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Brand Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $brand = $this->find($id);
        if ($count = Product::notDeleted()->where('Brand', $brand->BrandId)->count()) {
            return redirect(self::LIST_URL)->with('error', '"' . $brand->EnName . '" has ' . $count . ' product(s): move them to another brand first, or make the brand In-Active.');
        }

        $brand->forceFill(['BrandStatus' => Brand::DELETED])->save();
        Log::info('Brand deleted', ['id' => $brand->BrandId, 'name' => $brand->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL)->with('success', 'Brand Successfully Deleted!');
    }

    /** Flips the stored status ($status from the old links is ignored). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $brand = $this->find($id);
        $brand->forceFill(['BrandStatus' => (int) $brand->BrandStatus === Brand::ACTIVE ? Brand::INACTIVE : Brand::ACTIVE])->save();

        return redirect(self::LIST_URL)->with('success', 'Brand Status Successfully Updated!');
    }

    public function bulkupdate(Request $request)
    {
        $action = (string) $request->input('bulk_action', '');
        $ids = Brand::notDeleted()->whereIn('BrandId', array_map('intval', (array) $request->input('brandids', [])))->pluck('BrandId')->all();
        $back = redirect()->to(url()->previous() ?: self::LIST_URL);

        if (!$ids) {
            return $back->with('error', 'Select the brands first.');
        }

        if (isset(self::BULK_SET[$action])) {
            [$right, $fields] = self::BULK_SET[$action];
            $this->authorizeAction($right);
            Brand::whereIn('BrandId', $ids)->update($fields);
            Product::clearBrandCache(); // a query update skips the model's saved event
            Log::info('Brands bulk update', ['action' => $action, 'ids' => $ids, 'by_admin_id' => Auth::guard('admin')->id()]);

            return $back->with('success', count($ids) . ' brand(s) updated.');
        }

        if ($action === 'delete') {
            $this->authorizeAction('Delete');
            $withProducts = Product::notDeleted()->whereIn('Brand', $ids)->distinct()->pluck('Brand')->map(fn ($id) => (int) $id)->all();
            $deletable = array_values(array_diff($ids, $withProducts));
            if ($deletable) {
                Brand::whereIn('BrandId', $deletable)->update(['BrandStatus' => Brand::DELETED]);
                Product::clearBrandCache();
                Log::info('Brands deleted', ['ids' => $deletable, 'by_admin_id' => Auth::guard('admin')->id()]);
            }
            $message = count($deletable) . ' brand(s) deleted.' . ($withProducts ? ' ' . count($withProducts) . ' brand(s) with products were kept.' : '');

            return $back->with($deletable ? 'success' : 'error', $message);
        }

        if ($action === 'update_disporder') {
            $this->authorizeAction('Bulk Action');
            $orders = [];
            foreach ($ids as $id) {
                $value = $request->input("DisplayOrder.$id");
                if (!is_numeric($value) || (int) $value != $value || $value < 0 || $value > 99999) {
                    return $back->with('error', 'Display orders must be whole numbers (0 to 99999).');
                }
                $orders[$id] = (int) $value;
            }
            DB::transaction(function () use ($orders) {
                foreach ($orders as $id => $order) {
                    Brand::where('BrandId', $id)->update(['DisplayOrder' => $order]);
                }
            });

            return $back->with('success', 'Display order updated for ' . count($orders) . ' brand(s).');
        }

        if ($action === 'update_group_price') {
            $this->authorizeAction('Edit');

            return $this->bulkGeneralPrices($request, $ids, $back);
        }

        return $back->with('error', 'Choose a bulk action.');
    }

    /**
     * Sets the General Members price of the selected brands from the list's Up/Discount and %
     * fields. A brand with both fields empty is left as it is; only the General Members row changes.
     */
    private function bulkGeneralPrices(Request $request, array $ids, $back)
    {
        $prices = [];
        foreach ($ids as $id) {
            $type = (string) $request->input("type.$id", '');
            $price = trim((string) $request->input("Price.$id", ''));
            if ($type === '' && $price === '') {
                continue;
            }
            if (!isset(BrandPrice::TYPES[(int) $type]) || !$this->validPercent($price, (int) $type)) {
                return $back->with('error', 'For each selected brand, choose Up or Discount and enter a percentage (discount 0 to 100).');
            }
            $prices[$id] = ['type' => (int) $type, 'Price' => round((float) $price, 2)];
        }
        if (!$prices) {
            return $back->with('error', 'Enter the General Members price for the selected brands.');
        }

        DB::transaction(function () use ($prices) {
            foreach ($prices as $brandId => $fields) {
                $row = BrandPrice::where('Brand', $brandId)->where('GroupId', BrandPrice::GENERAL_GROUP)->where('Status', BrandPrice::ACTIVE)->orderBy('Id')->first();
                $row
                    ? $row->forceFill($fields)->save()
                    : (new BrandPrice())->forceFill($fields + ['Brand' => $brandId, 'GroupId' => BrandPrice::GENERAL_GROUP, 'Status' => BrandPrice::ACTIVE])->save();
            }
        });
        Log::info('Brand General Members prices updated', ['prices' => $prices, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $back->with('success', 'General Members price updated for ' . count($prices) . ' brand(s).');
    }

    // ---- Group prices of one brand ----

    public function groupprice($brandid)
    {
        $this->authorizeAction('Edit');

        return $this->groupPricePage($this->find($brandid), new BrandPrice());
    }

    public function editgroupprice($id, $brandid)
    {
        $this->authorizeAction('Edit');

        $brand = $this->find($brandid);

        return $this->groupPricePage($brand, $this->findPrice($brand, $id));
    }

    public function addgroupprice(Request $request)
    {
        $this->authorizeAction('Edit');

        $brand = $this->find($request->input('brandid'));
        $price = (new BrandPrice())->forceFill($this->validatedPrice($request, $brand, new BrandPrice()) + ['Brand' => $brand->BrandId]);
        $price->save();
        Log::info('Brand group price added', ['brand' => $brand->BrandId, 'id' => $price->Id, 'group' => $price->GroupId, 'type' => $price->type, 'price' => $price->Price, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->priceUrl($brand))->with('success', 'Group Price Successfully Added!');
    }

    /** The row must belong to the brand in the form. */
    public function updategroupprice(Request $request)
    {
        $this->authorizeAction('Edit');

        $brand = $this->find($request->input('brandid'));
        $price = $this->findPrice($brand, $request->input('editid'));
        $data = $this->validatedPrice($request, $brand, $price);
        $before = $price->only(array_keys($data));
        $price->forceFill($data)->save();
        Log::info('Brand group price updated', ['brand' => $brand->BrandId, 'id' => $price->Id, 'from' => $before, 'to' => $data, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->priceUrl($brand))->with('success', 'Group Price Successfully Updated');
    }

    public function destroygroupprice($id, $brandid)
    {
        $this->authorizeAction('Edit');

        $brand = $this->find($brandid);
        $price = $this->findPrice($brand, $id);
        $price->forceFill(['Status' => BrandPrice::DELETED])->save();
        Log::info('Brand group price deleted', ['brand' => $brand->BrandId, 'id' => $price->Id, 'group' => $price->GroupId, 'type' => $price->type, 'price' => $price->Price, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->priceUrl($brand))->with('success', 'Group Price Successfully Deleted');
    }

    private function groupPricePage(Brand $brand, BrandPrice $editprice)
    {
        $groupprices = BrandPrice::notDeleted()->where('Brand', $brand->BrandId)->orderBy('GroupId')->orderBy('Id')->get();
        $groupNames = CustomerGroup::pluck('GroupTitle', 'Id');
        // Active groups, plus the edited row's group if it is no longer active
        $groups = CustomerGroup::where('Status', 1)->orWhere('Id', (int) $editprice->GroupId)->orderBy('GroupTitle')->get(['Id', 'GroupTitle', 'Status']);

        return view('admin.brand.groupprice', compact('brand', 'groups', 'groupNames', 'groupprices', 'editprice'));
    }

    private function validatedPrice(Request $request, Brand $brand, BrandPrice $price): array
    {
        $data = $request->validate([
            'GroupId' => ['required', 'integer', Rule::exists('groups', 'Id')],
            'type' => ['required', Rule::in(array_keys(BrandPrice::TYPES))],
            'Price' => ['required', 'numeric', 'min:0', (int) $request->input('type') === BrandPrice::DISCOUNT ? 'max:100' : 'max:1000'],
            'Status' => ['required', Rule::in(array_keys(BrandPrice::STATUSES))],
        ], [
            'GroupId.exists' => 'Choose a customer group.',
            'Price.max' => 'A discount cannot be more than 100%.',
        ], ['GroupId' => 'customer group', 'Price' => 'percentage']);

        // Pricing reads one active row per brand and group
        if ((int) $data['Status'] === BrandPrice::ACTIVE) {
            $other = BrandPrice::where('Brand', $brand->BrandId)->where('GroupId', (int) $data['GroupId'])->where('Status', BrandPrice::ACTIVE)
                ->when($price->exists, fn ($q) => $q->where('Id', '!=', $price->Id))->exists();
            if ($other) {
                throw ValidationException::withMessages(['GroupId' => 'This group already has an active price for this brand: edit that one, or make it In-Active first.']);
            }
        }

        return [
            'GroupId' => (int) $data['GroupId'],
            'type' => (int) $data['type'],
            'Price' => round((float) $data['Price'], 2),
            'Status' => (int) $data['Status'],
        ];
    }

    private function validPercent(string $value, int $type): bool
    {
        return is_numeric($value) && $value >= 0 && $value <= ($type === BrandPrice::DISCOUNT ? 100 : 1000);
    }

    private function priceUrl(Brand $brand): string
    {
        return self::LIST_URL . '/' . $brand->BrandId . '/groupprice';
    }

    private function find($id): Brand
    {
        return Brand::notDeleted()->findOrFail((int) $id);
    }

    private function findPrice(Brand $brand, $id): BrandPrice
    {
        return BrandPrice::notDeleted()->where('Brand', $brand->BrandId)->findOrFail((int) $id);
    }

    private function validated(Request $request, Brand $brand): array
    {
        $request->merge(['EnName' => trim((string) $request->input('EnName')), 'UniqueKey' => trim((string) $request->input('UniqueKey'))]);

        $keyChanged = !$brand->exists || strcasecmp((string) $brand->UniqueKey, $request->input('UniqueKey')) !== 0;
        $image = ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];
        $flag = ['nullable', 'boolean'];

        $data = $request->validate([
            'EnName' => ['required', 'string', 'max:255'],
            'UniqueKey' => array_merge(
                ['required', 'string', 'max:255'],
                // Old keys stay as they are; new or changed ones must be URL-safe and not used by another brand
                $keyChanged ? ['regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/', function ($attribute, $value, $fail) use ($brand) {
                    $taken = Brand::notDeleted()->whereRaw('LOWER(UniqueKey) = ?', [mb_strtolower($value)])
                        ->when($brand->exists, fn ($q) => $q->where('BrandId', '!=', $brand->BrandId))->exists();
                    if ($taken) {
                        $fail('Another brand already uses this page URL.');
                    }
                }] : []
            ),
            'Image' => $image,
            'MobileImage' => $image,
            'Details' => ['nullable', 'string', 'max:65000'],
            'PopularBrand' => $flag,
            'youtube_available' => $flag,
            'dis_type' => $flag,
            'exclude_global_dis' => $flag,
            'meta_title' => ['nullable', 'string', 'max:1000'],
            'meta_keywords' => ['nullable', 'string', 'max:2000'],
            'meta_description' => ['nullable', 'string', 'max:2000'],
            'seo_star_script' => ['nullable', 'string', 'max:65000'],
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'BrandStatus' => ['required', Rule::in(array_keys(Brand::STATUSES))],
        ], [
            'UniqueKey.regex' => 'The page URL may only contain letters, numbers, - and _ (e.g. bosch).',
        ], [
            'EnName' => 'brand title', 'UniqueKey' => 'page URL', 'MobileImage' => 'mobile logo', 'Image' => 'logo',
            'BrandStatus' => 'status', 'DisplayOrder' => 'display order',
        ]);

        $fields = [
            'EnName' => $data['EnName'],
            'UniqueKey' => $data['UniqueKey'],
            'Details' => (string) ($data['Details'] ?? ''),
            'meta_title' => (string) ($data['meta_title'] ?? ''),
            'meta_keywords' => (string) ($data['meta_keywords'] ?? ''),
            'meta_description' => (string) ($data['meta_description'] ?? ''),
            'seo_star_script' => (string) ($data['seo_star_script'] ?? ''),
            'BrandStatus' => (int) $data['BrandStatus'],
        ];
        foreach (['PopularBrand', 'youtube_available', 'dis_type', 'exclude_global_dis'] as $field) {
            $fields[$field] = !empty($data[$field]) ? 1 : 0;
        }

        foreach (['Image', 'MobileImage'] as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $name = $this->safeUploadName($file);
                $this->storeUpload($file, public_path(Brand::IMAGE_FOLDER), $name);
                $fields[$field] = $name;
            } elseif (!$brand->exists) {
                $fields[$field] = '';
            }
        }

        if (isset($data['DisplayOrder'])) {
            $fields['DisplayOrder'] = (int) $data['DisplayOrder'];
        } elseif (!$brand->exists) {
            $fields['DisplayOrder'] = (int) Brand::notDeleted()->max('DisplayOrder') + 1;
        }

        return $fields;
    }

    /** @return array{add: bool, edit: bool, delete: bool, status: bool, bulk: bool} */
    private function rights(): array
    {
        $admin = $this->currentAdmin();
        $can = fn (string $action) => !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);

        return ['add' => $can('Add'), 'edit' => $can('Edit'), 'delete' => $can('Delete'), 'status' => $can('Status'), 'bulk' => $can('Bulk Action')];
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
