<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductGallery;
use App\Models\ProductOptions;
use App\Models\ProductPrices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin > Products (module 20): the product list, add / edit, stock, pictures, options and customer
 * group prices. AuthorizeAdminModule checks access to the module; each action's right (Add, Edit,
 * Delete, Status, Bulk Action, Quantity Update, Group Price, Product Options, Images, Export CSV)
 * is checked here.
 *
 * Delete sets status 2 (products.ProdStatus, product_options / prod_gallery / product_prices.Status)
 * and is logged; orders and carts keep pointing at the row. The list filters are remembered in the
 * session, so the list comes back as it was after an edit.
 *
 * The "Product Manager" role (BARCODE_ONLY_ROLE) may only change barcodes: on the product and on
 * its options.
 */
class ProductController extends Controller
{
    private const MODULE = 20;

    private const LIST_URL = '/admin/products';

    private const PER_PAGE = 100;

    /** role_rights.id of "Product Manager": edits barcodes only. */
    private const BARCODE_ONLY_ROLE = 5;

    /** List filter => session key it is remembered under. */
    private const FILTERS = [
        'status' => 'searchStatus',
        'Types' => 'searchTypes',
        'Brand' => 'searchBrand',
        'Nametype' => 'searchNametype',
        'EnName' => 'searchEnName',
        'Qtytype' => 'searchQtytype',
        'Qty' => 'searchQty',
        'productcode' => 'searchProductCode',
        'barcode' => 'searchbarcode',
        'IsNewarrival' => 'searchIsNewarrival',
        'IsPromotion' => 'searchIsPromotion',
        'sortcolumn' => 'searchSortColumn',
    ];

    /** sortcolumn => [column, direction]; anything else: newest first. */
    private const SORTS = [
        '1' => ['Brand', 'asc'],
        '2' => ['Types', 'asc'],
        '3' => ['EnName', 'asc'],
        '4' => ['EnName', 'desc'],
    ];

    /** bulk action => [right, fields set on every selected product] */
    private const BULK_SET = [
        'status_active' => ['Status', ['ProdStatus' => Product::ACTIVE]],
        'status_inactive' => ['Status', ['ProdStatus' => Product::INACTIVE]],
        'assign_promo' => ['Bulk Action', ['IsPromotion' => 1]],
        'remove_promo' => ['Bulk Action', ['IsPromotion' => 0]],
        'assign_new' => ['Bulk Action', ['IsNewarrival' => 1]],
        'remove_new' => ['Bulk Action', ['IsNewarrival' => 0]],
    ];

    /** bulk action => [row field prefix (+ id), column, label]: each selected row's own value */
    private const BULK_FIELDS = [
        'update_price' => ['Price', 'Price', 'Price'],
        'update_weight' => ['Weight', 'Weight', 'Weight'],
        'update_qty' => ['Qty', 'Quantity', 'Quantity'],
        'update_boxsize' => ['ShippingBox', 'ShippingBox', 'Box size'],
        'update_custqty' => ['cust_qty', 'cust_qty_per_day', 'Customer qty / day'],
        'update_disporder' => ['dorder', 'DisplayOrder', 'Display order'],
    ];

    /** Same for the option list of a product. */
    private const OPTION_BULK_FIELDS = [
        'update_price' => ['Price', 'Price', 'Price'],
        'update_qty' => ['Quantity', 'Quantity', 'Quantity'],
        'update_boxsize' => ['ShippingBox', 'ShippingBox', 'Box size'],
        'update_custqty' => ['custqty', 'cust_qty_per_day', 'Customer qty / day'],
    ];

    private const FILES = ['Image', 'LargeImage', 'MobileImage', 'MobileLargeImage', 'Tds', 'Sds'];

    private const FLAGS = ['gebiz_item', 'IsFeatured', 'IsPromotion', 'IsNewarrival', 'IsOverseasShippingTrue', 'enquiryProduct', 'onlineExclusive', 'selfCollection', 'localShipping'];

    // ---------------------------------------------------------------- list

    public function index(Request $request)
    {
        $filters = $this->rememberFilters($request);
        $tree = Category::tree();
        $brands = Brand::notDeleted()->orderBy('EnName')->get(['BrandId', 'EnName', 'BrandStatus']);

        $products = $this->filteredProducts($filters, $tree)
            ->paginate(self::PER_PAGE, ['Id', 'EnName', 'ProdCode', 'barcode', 'Types', 'Brand', 'IsPromotion', 'IsNewarrival', 'Price', 'Quantity', 'Weight', 'ShippingBox', 'cust_qty_per_day', 'DisplayOrder', 'ProdStatus'])
            ->withQueryString();

        // Page URLs used by more than one product: /prod/{key} opens only one of them
        $duplicateKeys = Product::notDeleted()->selectRaw('LOWER(UniqueKey) as k')->groupBy('k')->havingRaw('COUNT(*) > 1')->pluck('k')->all();

        return view('admin.product.index', [
            'products' => $products,
            'filters' => $filters,
            'tree' => $tree,
            'brands' => $brands,
            'brandNames' => $brands->pluck('EnName', 'BrandId'),
            'duplicateKeys' => $duplicateKeys,
            'rights' => $this->rights(),
        ]);
    }

    public function exportproducts(Request $request)
    {
        $this->authorizeAction('Export CSV');

        $filters = array_map(fn ($field) => trim((string) $request->query($field, '')), array_combine(array_keys(self::FILTERS), array_keys(self::FILTERS)));
        $tree = Category::tree();
        $query = $this->filteredProducts($filters, $tree);
        $brandNames = Brand::pluck('EnName', 'BrandId');

        return response()->streamDownload(function () use ($query, $tree, $brandNames) {
            $fp = fopen('php://output', 'w');
            $fileUrl = fn ($file) => $file != '' ? url(Product::IMAGE_FOLDER . '/' . $file) : '';

            fputcsv($fp, ['Product #', 'Name', 'Code', 'Category', 'Brand', 'Size', 'Color', 'Standard Price ($)', 'Price ($)', 'Vendor', 'Supplier', 'Quantity', 'Customer Qty Per Day', 'Shipping Box', 'Weight', 'Dimension', 'MOQ', 'Gebiz Item', 'IsFeatured', 'IsPromotion', 'Image', 'TDS', 'SDS', 'Options', 'Status']);

            // 1000 products at a time, with their options in one query per chunk
            $query->chunk(1000, function ($products) use ($fp, $tree, $brandNames, $fileUrl) {
                $options = ProductOptions::whereIn('Prod', $products->pluck('Id'))->orderBy('Id')->get(['Prod', 'Title'])->groupBy('Prod');

                foreach ($products as $product) {
                    fputcsv($fp, [
                        $product->Id,
                        $product->EnName,
                        $product->ProdCode,
                        $tree[$product->Types]['path'] ?? '',
                        $brandNames[$product->Brand] ?? '',
                        $product->Size,
                        $product->Color,
                        $product->StandardPrice,
                        $product->Price,
                        $product->Vendor,
                        $product->Supplier,
                        $product->Quantity,
                        $product->cust_qty_per_day,
                        $product->ShippingBox,
                        $product->Weight,
                        $product->Dimension,
                        $product->MOQ,
                        $product->gebiz_item,
                        $product->IsFeatured == 1 ? 'Yes' : 'No',
                        $product->IsPromotion == 1 ? 'Yes' : 'No',
                        $fileUrl($product->Image),
                        $fileUrl($product->Tds),
                        $fileUrl($product->Sds),
                        isset($options[$product->Id]) ? $options[$product->Id]->pluck('Title')->implode(',') : '',
                        Product::STATUSES[(int) $product->ProdStatus] ?? '',
                    ]);
                }
            });

            fclose($fp);
        }, 'products_' . date('YmdHis') . '.csv', ['Content-Type' => 'text/csv']);
    }

    public function clearproductsearch()
    {
        Session::forget(array_values(self::FILTERS));

        return redirect(self::LIST_URL);
    }

    // ---------------------------------------------------------------- add / edit

    public function create()
    {
        $this->authorizeAction('Add');

        $product = (new Product())->forceFill([
            'ProdStatus' => Product::ACTIVE, 'Brand' => 0, 'Quantity' => 0, 'cust_qty_per_day' => 0, 'ShippingBox' => '0',
            'selfCollection' => 1, 'localShipping' => 1, 'IsOverseasShippingTrue' => 0,
        ]);

        return $this->formView($product);
    }

    public function store(Request $request)
    {
        $this->authorizeAction('Add');
        abort_if($this->barcodeOnly(), 403, 'You do not have access to this action.');

        $product = new Product();
        $product->forceFill($this->validated($request, $product))->save();

        Log::info('Product created', ['id' => $product->Id, 'name' => $product->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $this->backToList('Product Successfully Added!');
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        return $this->formView($this->find($id));
    }

    public function update(Request $request, $id = null)
    {
        $this->authorizeAction('Edit');

        $product = $this->find($id ?? $request->input('id'));

        if ($this->barcodeOnly()) {
            $data = $request->validate(['barcode' => ['nullable', 'string', 'max:2000']]);
            $data = ['barcode' => trim((string) ($data['barcode'] ?? ''))];
        } else {
            $data = $this->validated($request, $product);
        }

        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $product->only(array_keys($data)))));
        $product->forceFill($data)->save();

        Log::info('Product updated', ['id' => $product->Id, 'name' => $product->EnName, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $this->backToList('Product Successfully Updated!');
    }

    public function destroy($id)
    {
        $this->authorizeAction('Delete');

        $product = $this->find($id);
        $product->forceFill(['ProdStatus' => Product::DELETED])->save();

        Log::info('Product deleted', ['id' => $product->Id, 'name' => $product->EnName, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $this->backToList('Product Successfully Deleted!');
    }

    /** Flips the stored status ($status from the old links is ignored). */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $product = $this->find($id);
        $product->forceFill(['ProdStatus' => (int) $product->ProdStatus === Product::ACTIVE ? Product::INACTIVE : Product::ACTIVE])->save();

        return $this->backToList('Product Status Successfully Updated!');
    }

    public function bulkupdate(Request $request)
    {
        $action = (string) $request->input('bulk_action', '');
        $ids = Product::notDeleted()->whereIn('Id', array_map('intval', (array) $request->input('productids', [])))->pluck('Id')->all();

        if (!$ids) {
            return $this->backToList('Select the products first.', 'error');
        }

        if ($action === 'delete') {
            $this->authorizeAction('Delete');
            Product::whereIn('Id', $ids)->update(['ProdStatus' => Product::DELETED]);
            Log::info('Products deleted', ['ids' => $ids, 'by_admin_id' => Auth::guard('admin')->id()]);

            return $this->backToList(count($ids) . ' product(s) deleted.');
        }

        if (isset(self::BULK_SET[$action])) {
            [$right, $fields] = self::BULK_SET[$action];
            $this->authorizeAction($right);
            Product::whereIn('Id', $ids)->update($fields);
            Log::info('Products bulk update', ['action' => $action, 'ids' => $ids, 'by_admin_id' => Auth::guard('admin')->id()]);

            return $this->backToList(count($ids) . ' product(s) updated.');
        }

        if (isset(self::BULK_FIELDS[$action])) {
            $this->authorizeAction('Bulk Action');
            $error = $this->bulkRowValues(Product::class, $request, $ids, self::BULK_FIELDS[$action]);
            if ($error) {
                return $this->backToList($error, 'error');
            }
            Log::info('Products bulk update', ['action' => $action, 'ids' => $ids, 'by_admin_id' => Auth::guard('admin')->id()]);

            return $this->backToList(count($ids) . ' product(s) updated.');
        }

        return $this->backToList('Choose a bulk action.', 'error');
    }

    // ---------------------------------------------------------------- stock

    public function quantity($id)
    {
        $this->authorizeAction('Quantity Update');

        return view('admin.product.quantity', ['product' => $this->find($id)]);
    }

    public function updatequantity(Request $request)
    {
        $this->authorizeAction('Quantity Update');

        $product = $this->find($request->input('id'));
        $data = $request->validate(
            ['Quantity' => ['required', 'integer', 'min:-999999', 'max:999999', 'not_in:0']],
            ['Quantity.not_in' => 'Enter the quantity to add (or a minus number to take off).'],
            ['Quantity' => 'quantity']
        );
        $add = (int) $data['Quantity'];

        if ((int) $product->Quantity + $add < 0) {
            throw ValidationException::withMessages(['Quantity' => 'The stock is ' . (int) $product->Quantity . ': you can take off at most that many.']);
        }

        // Added in the database, so a sale made while the page was open is not lost
        Product::whereKey($product->Id)->update(['Quantity' => DB::raw('GREATEST(IFNULL(Quantity, 0) + ' . $add . ', 0)')]);
        Log::info('Product stock changed', ['id' => $product->Id, 'added' => $add, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $this->backToList('Product Quantity Successfully Updated!');
    }

    // ---------------------------------------------------------------- pictures

    public function gallery($id)
    {
        $this->authorizeAction('Images');

        $product = $this->find($id);
        $galleries = ProductGallery::notDeleted()->where('ProdId', $product->Id)->orderBy('DisplayOrder')->orderBy('Id')->get();

        return view('admin.product.gallery', compact('galleries', 'product'));
    }

    public function addgallery(Request $request)
    {
        $this->authorizeAction('Images');

        $product = $this->find($request->input('id'));
        $data = $request->validate([
            'Title' => ['required', 'string', 'max:255'],
            'Image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'LargeImage' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:99999'],
        ], [], ['Image' => 'picture', 'LargeImage' => 'large picture', 'DisplayOrder' => 'display order']);

        $gallery = (new ProductGallery())->forceFill([
            'ProdId' => $product->Id,
            'Title' => trim($data['Title']),
            'Image' => $this->upload($request, 'Image'),
            'LargeImage' => $this->upload($request, 'LargeImage'),
            'Status' => ProductGallery::ACTIVE,
            'DisplayOrder' => $data['DisplayOrder'] ?? (int) ProductGallery::notDeleted()->where('ProdId', $product->Id)->max('DisplayOrder') + 1,
        ]);
        $gallery->save();

        Log::info('Product picture added', ['product_id' => $product->Id, 'id' => $gallery->Id, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'gallery'))->with('success', 'Product Gallery Successfully Added!');
    }

    public function updategallerystatus($id, $status = null)
    {
        $this->authorizeAction('Images');

        $gallery = $this->findGallery($id);
        $gallery->forceFill(['Status' => (int) $gallery->Status === ProductGallery::ACTIVE ? ProductGallery::INACTIVE : ProductGallery::ACTIVE])->save();

        return redirect(self::LIST_URL . '/' . $gallery->ProdId . '/gallery')->with('success', 'Product Picture Status Successfully Updated!');
    }

    public function destroygallery($id)
    {
        $this->authorizeAction('Images');

        $gallery = $this->findGallery($id);
        $gallery->forceFill(['Status' => ProductGallery::DELETED])->save();
        Log::info('Product picture deleted', ['product_id' => $gallery->ProdId, 'id' => $gallery->Id, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::LIST_URL . '/' . $gallery->ProdId . '/gallery')->with('success', 'Product Picture Successfully Deleted!');
    }

    // ---------------------------------------------------------------- options

    public function productoptions($id)
    {
        $this->authorizeAction('Product Options');

        return $this->optionsPage($this->find($id), new ProductOptions());
    }

    public function editproductoptions($id, $prodid)
    {
        $this->authorizeAction('Product Options');

        $product = $this->find($prodid);

        return $this->optionsPage($product, $this->findOption($product, $id));
    }

    public function addoptions(Request $request)
    {
        $this->authorizeAction('Product Options');
        abort_if($this->barcodeOnly(), 403, 'You do not have access to this action.');

        $product = $this->find($request->input('id'));
        $option = (new ProductOptions())->forceFill($this->validatedOption($request, $product, new ProductOptions()) + ['Prod' => $product->Id]);
        $option->save();

        Log::info('Product option added', ['product_id' => $product->Id, 'id' => $option->Id, 'title' => $option->Title, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'productoptions'))->with('success', 'Product Option Successfully Added!');
    }

    public function updateoptions(Request $request)
    {
        $this->authorizeAction('Product Options');

        $product = $this->find($request->input('id'));
        $option = $this->findOption($product, $request->input('editid'));

        if ($this->barcodeOnly()) {
            $data = $request->validate(['barcode' => ['nullable', 'string', 'max:2000']]);
            $data = ['barcode' => trim((string) ($data['barcode'] ?? ''))];
        } else {
            $data = $this->validatedOption($request, $product, $option);
        }

        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $option->only(array_keys($data)))));
        $option->forceFill($data)->save();
        Log::info('Product option updated', ['product_id' => $product->Id, 'id' => $option->Id, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'productoptions'))->with('success', 'Product Option Successfully Updated!');
    }

    public function updateoptionstatus($id, $status = null)
    {
        $this->authorizeAction('Product Options');
        abort_if($this->barcodeOnly(), 403, 'You do not have access to this action.');

        $option = ProductOptions::findOrFail((int) $id);
        $product = $this->find($option->Prod);
        $option->forceFill(['Status' => (int) $option->Status === ProductOptions::ACTIVE ? ProductOptions::INACTIVE : ProductOptions::ACTIVE])->save();

        return redirect($this->productUrl($product, 'productoptions'))->with('success', 'Product Option Status Successfully Updated!');
    }

    public function destroyoption($id)
    {
        $this->authorizeAction('Product Options');
        abort_if($this->barcodeOnly(), 403, 'You do not have access to this action.');

        $option = ProductOptions::findOrFail((int) $id);
        $product = $this->find($option->Prod);
        $option->forceFill(['Status' => ProductOptions::DELETED])->save();
        Log::info('Product option deleted', ['product_id' => $product->Id, 'id' => $option->Id, 'title' => $option->Title, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'productoptions'))->with('success', 'Product Option Successfully Deleted!');
    }

    public function bulkoptionupdate(Request $request)
    {
        $this->authorizeAction('Product Options');
        abort_if($this->barcodeOnly(), 403, 'You do not have access to this action.');

        $product = $this->find($request->input('prodid'));
        $back = redirect($this->productUrl($product, 'productoptions'));
        $action = (string) $request->input('bulk_action', '');
        $ids = ProductOptions::where('Prod', $product->Id)->whereIn('Id', array_map('intval', (array) $request->input('optionids', [])))->pluck('Id')->all();

        if (!$ids) {
            return $back->with('error', 'Select the options first.');
        }

        if ($action === 'delete') {
            ProductOptions::whereIn('Id', $ids)->update(['Status' => ProductOptions::DELETED]);
        } elseif (isset(self::OPTION_BULK_FIELDS[$action])) {
            if ($error = $this->bulkRowValues(ProductOptions::class, $request, $ids, self::OPTION_BULK_FIELDS[$action])) {
                return $back->with('error', $error);
            }
        } else {
            return $back->with('error', 'Choose a bulk action.');
        }

        Log::info('Product options bulk update', ['product_id' => $product->Id, 'action' => $action, 'ids' => $ids, 'by_admin_id' => Auth::guard('admin')->id()]);

        return $back->with('success', count($ids) . ' option(s) ' . ($action === 'delete' ? 'deleted.' : 'updated.'));
    }

    // ---------------------------------------------------------------- customer group prices

    public function groupprice($id)
    {
        $this->authorizeAction('Group Price');

        return $this->groupPricePage($this->find($id), new ProductPrices());
    }

    public function editgroupprice($id, $productid)
    {
        $this->authorizeAction('Group Price');

        $product = $this->find($productid);

        return $this->groupPricePage($product, $this->findPrice($product, $id));
    }

    public function addgroupprice(Request $request)
    {
        $this->authorizeAction('Group Price');

        $product = $this->find($request->input('productid'));
        $price = (new ProductPrices())->forceFill($this->validatedPrice($request, $product, new ProductPrices()) + ['Prod' => $product->Id]);
        $price->save();

        Log::info('Product group price added', ['product_id' => $product->Id, 'id' => $price->Id, 'group_id' => $price->GroupId, 'price' => $price->Price, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'groupprice'))->with('success', 'Group Price Successfully Added!');
    }

    public function updategroupprice(Request $request)
    {
        $this->authorizeAction('Group Price');

        $product = $this->find($request->input('productid'));
        $price = $this->findPrice($product, $request->input('editid'));
        $data = $this->validatedPrice($request, $product, $price);
        $changed = array_keys(array_diff_assoc(array_map('strval', $data), array_map('strval', $price->only(array_keys($data)))));
        $price->forceFill($data)->save();

        Log::info('Product group price updated', ['product_id' => $product->Id, 'id' => $price->Id, 'changed' => $changed, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'groupprice'))->with('success', 'Group Price Successfully Updated!');
    }

    public function destroygroupprice($id, $productid)
    {
        $this->authorizeAction('Group Price');

        $product = $this->find($productid);
        $price = $this->findPrice($product, $id);
        $price->forceFill(['Status' => ProductPrices::DELETED])->save();

        Log::info('Product group price deleted', ['product_id' => $product->Id, 'id' => $price->Id, 'group_id' => $price->GroupId, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect($this->productUrl($product, 'groupprice'))->with('success', 'Group Price Successfully Deleted!');
    }

    // ---------------------------------------------------------------- helpers: list

    /** A value in the request is used and remembered; a filter the request leaves out uses the remembered one. */
    private function rememberFilters(Request $request): array
    {
        $filters = [];
        foreach (self::FILTERS as $field => $sessionKey) {
            if ($request->query->has($field)) {
                Session::put($sessionKey, trim((string) $request->query($field, '')));
            }
            $filters[$field] = (string) Session::get($sessionKey, '');
        }

        return $filters;
    }

    /** The list / export query for the filters: all values bound or cast. */
    private function filteredProducts(array $f, array $tree): Builder
    {
        $like = fn (string $value) => '%' . addcslashes($value, '%_\\') . '%';
        $flag = fn (string $value) => in_array($value, ['0', '1'], true);

        // A category includes its sub-categories
        $categoryIds = [];
        if (ctype_digit($f['Types']) && isset($tree[(int) $f['Types']])) {
            $path = $tree[(int) $f['Types']]['path'];
            foreach ($tree as $id => $row) {
                if ($row['path'] === $path || str_starts_with($row['path'], $path . ' > ')) {
                    $categoryIds[] = $id;
                }
            }
        }

        [$sortby, $direction] = self::SORTS[$f['sortcolumn']] ?? ['Id', 'desc'];

        return Product::notDeleted()
            ->when($flag($f['status']), fn ($q) => $q->where('ProdStatus', (int) $f['status']))
            ->when($categoryIds, fn ($q) => $q->whereIn('Types', $categoryIds))
            ->when(ctype_digit($f['Types']) && !$categoryIds && $f['Types'] !== '0', fn ($q) => $q->where('Types', (int) $f['Types']))
            ->when(ctype_digit($f['Brand']) && $f['Brand'] !== '0', fn ($q) => $q->where('Brand', (int) $f['Brand']))
            ->when($f['EnName'] !== '', fn ($q) => $f['Nametype'] === '1'
                ? $q->where('EnName', $f['EnName'])
                : $q->where('EnName', 'like', $like($f['EnName'])))
            ->when(ctype_digit($f['Qty']), fn ($q) => $q->where('Quantity', $f['Qtytype'] === '1' ? '=' : '<=', (int) $f['Qty']))
            ->when($f['productcode'] !== '', fn ($q) => $q->where('ProdCode', 'like', $like($f['productcode'])))
            // The product's own barcode or the barcode of one of its options
            ->when($f['barcode'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('barcode', 'like', $like($f['barcode']))
                ->orWhereIn('Id', ProductOptions::select('Prod')->where('barcode', 'like', $like($f['barcode'])))))
            ->when($flag($f['IsPromotion']), fn ($q) => $q->where('IsPromotion', (int) $f['IsPromotion']))
            ->when($flag($f['IsNewarrival']), fn ($q) => $q->where('IsNewarrival', (int) $f['IsNewarrival']))
            ->orderBy($sortby, $direction)
            ->orderByDesc('Id');
    }

    private function backToList(string $message, string $type = 'success')
    {
        return redirect(self::LIST_URL)->with($type, $message);
    }

    /**
     * Bulk "update <field>" from the list: each selected row posts its own value as <prefix><id>.
     * All values are checked first; nothing is saved if one is wrong. Returns the error, or null.
     */
    private function bulkRowValues(string $model, Request $request, array $ids, array $spec): ?string
    {
        [$prefix, $column, $label] = $spec;
        $current = $model::whereIn('Id', $ids)->pluck($column, 'Id');
        $values = [];

        foreach ($ids as $id) {
            $value = trim((string) $request->input($prefix . $id, ''));
            $valid = match ($column) {
                'Price' => is_numeric($value) && $value >= 0 && $value <= 9999999,
                'Weight' => is_numeric($value) && $value >= 0 && $value <= 99999,
                'Quantity', 'cust_qty_per_day', 'DisplayOrder' => preg_match('/^\d{1,6}$/', $value) === 1,
                'ShippingBox' => $value === '0' || isset(Product::SHIPPING_BOXES[strtoupper($value)]) || $value === (string) $current[$id],
                default => false,
            };
            if (!$valid) {
                return $label . ' "' . $value . '" (id ' . $id . ') is not valid' . match ($column) {
                    'Price', 'Weight' => ': enter a number, 0 or more.',
                    'ShippingBox' => ': use ' . implode(', ', array_keys(Product::SHIPPING_BOXES)) . ' or 0.',
                    default => ': enter a whole number, 0 or more.',
                } . ' Nothing was saved.';
            }
            $values[$id] = $column === 'ShippingBox' && isset(Product::SHIPPING_BOXES[strtoupper($value)]) ? strtoupper($value) : $value;
        }

        DB::transaction(function () use ($model, $values, $column) {
            foreach ($values as $id => $value) {
                $model::whereKey($id)->update([$column => $value]);
            }
        });

        return null;
    }

    // ---------------------------------------------------------------- helpers: form

    private function formView(Product $product)
    {
        $tree = Category::tree();
        $brands = Brand::notDeleted()->orderBy('EnName')->get(['BrandId', 'EnName', 'BrandStatus']);

        return view('admin.product.form', [
            'product' => $product,
            'tree' => $tree,
            'brands' => $brands,
            'barcodeOnly' => $this->barcodeOnly(),
        ]);
    }

    /** The product form's fields, checked. Files: a new upload replaces the old one. */
    private function validated(Request $request, Product $product): array
    {
        foreach (['EnName', 'UniqueKey', 'ProdCode'] as $field) {
            $request->merge([$field => trim((string) $request->input($field))]);
        }
        if (!$product->exists && $request->input('UniqueKey') === '') {
            $request->merge(['UniqueKey' => $this->keyFromName($request->input('EnName'))]);
        }

        // The saved values (read as attributes: $product->Brand would be the brand() relation on a new product)
        $was = $product->getAttributes() + ['UniqueKey' => null, 'Types' => null, 'Brand' => null, 'ShippingBox' => null];
        $keyChanged = !$product->exists || strcasecmp((string) $was['UniqueKey'], $request->input('UniqueKey')) !== 0;
        $categoryIds = array_keys(Category::tree());
        $text = ['nullable', 'string', 'max:65000'];
        $money = ['required', 'numeric', 'min:0', 'max:9999999'];
        $count = ['required', 'integer', 'min:0', 'max:999999'];
        $image = ['nullable', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'];
        $pdf = ['nullable', 'file', 'mimes:pdf', 'max:5120'];

        $data = $request->validate([
            'EnName' => ['required', 'string', 'max:500'],
            'UniqueKey' => array_merge(
                ['required', 'string', 'max:255'],
                // Old URLs stay as they are; new or changed ones must be URL-safe and not used by another product
                $keyChanged ? ['regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/', function ($attribute, $value, $fail) use ($product) {
                    $taken = Product::notDeleted()->whereRaw('LOWER(UniqueKey) = ?', [mb_strtolower($value)])
                        ->when($product->exists, fn ($q) => $q->where('Id', '!=', $product->Id))->exists();
                    if ($taken) {
                        $fail('Another product already uses this page URL.');
                    }
                }] : []
            ),
            'ProdCode' => ['required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:2000'],
            // An existing product may keep a category or brand that was deleted since
            'Types' => ['required', 'integer', function ($attribute, $value, $fail) use ($categoryIds, $was) {
                if (!in_array((int) $value, $categoryIds, true) && (string) $value !== (string) $was['Types']) {
                    $fail('Choose a category from the list.');
                }
            }],
            'Brand' => ['nullable', 'integer', function ($attribute, $value, $fail) use ($was) {
                if ((int) $value !== 0 && (int) $value !== (int) $was['Brand'] && !Brand::notDeleted()->whereKey((int) $value)->exists()) {
                    $fail('Choose a brand from the list.');
                }
            }],
            'Price' => $money,
            'StandardPrice' => $money,
            'Vendor' => $text,
            'Supplier' => $text,
            'Color' => $text,
            'Size' => $text,
            'Specs' => $text,
            'Dimension' => $text,
            'MOQ' => ['nullable', 'string', 'max:100'],
            'unspsc' => ['nullable', 'string', 'max:100'],
            'Quantity' => $count,
            'cust_qty_per_day' => $count,
            'ShippingBox' => ['nullable', 'string', function ($attribute, $value, $fail) use ($was) {
                if ($value !== '0' && !isset(Product::SHIPPING_BOXES[$value]) && $value !== (string) $was['ShippingBox']) {
                    $fail('Choose a shipping box size from the list.');
                }
            }],
            'Weight' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'ProdTags' => ['nullable', 'string', 'max:255'],
            'Video' => $text,
            'enquiryNotes' => $text,
            'warningMessage' => $text,
            'onlineExclusiveNotes' => $text,
            'EnShortDesc' => $text,
            'EnInfo' => ['nullable', 'string', 'max:4000000'],
            'MetaTitle' => ['nullable', 'string', 'max:255'],
            'MetaKey' => $text,
            'MetaDesc' => $text,
            'DisplayOrder' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'ProdStatus' => ['required', Rule::in(array_keys(Product::STATUSES))],
            'Image' => $image,
            'LargeImage' => $image,
            'MobileImage' => $image,
            'MobileLargeImage' => $image,
            'Tds' => $pdf,
            'Sds' => $pdf,
        ] + array_fill_keys(self::FLAGS, ['nullable', 'boolean']), [
            'UniqueKey.regex' => 'The page URL may only contain letters, numbers, - and _ (e.g. bosch-drill-gsb-550).',
        ], [
            'EnName' => 'name', 'UniqueKey' => 'page URL', 'ProdCode' => 'code', 'Types' => 'category', 'Price' => 'standard price',
            'StandardPrice' => 'cost price', 'cust_qty_per_day' => 'customer daily purchase limit', 'ShippingBox' => 'shipping box size',
            'ProdStatus' => 'status', 'Tds' => 'TDS', 'Sds' => 'SDS', 'MobileImage' => 'mobile picture', 'LargeImage' => 'large picture',
            'MobileLargeImage' => 'mobile large picture', 'Image' => 'picture', 'DisplayOrder' => 'display order',
        ]);

        $fields = [
            'EnName' => $data['EnName'],
            'UniqueKey' => $data['UniqueKey'],
            'ProdCode' => $data['ProdCode'],
            'barcode' => trim((string) ($data['barcode'] ?? '')),
            'Types' => (string) (int) $data['Types'],
            'Brand' => (int) ($data['Brand'] ?? 0),
            'Price' => $data['Price'],
            'StandardPrice' => $data['StandardPrice'],
            'Quantity' => (int) $data['Quantity'],
            'cust_qty_per_day' => (int) $data['cust_qty_per_day'],
            'ShippingBox' => (string) ($data['ShippingBox'] ?? '0'),
            'Weight' => $data['Weight'] ?? 0,
            'ProdStatus' => (int) $data['ProdStatus'],
        ];
        foreach (['Vendor', 'Supplier', 'Color', 'Size', 'Specs', 'Dimension', 'MOQ', 'unspsc', 'ProdTags', 'Video', 'enquiryNotes', 'warningMessage', 'onlineExclusiveNotes', 'EnShortDesc', 'EnInfo', 'MetaTitle', 'MetaKey', 'MetaDesc'] as $field) {
            $fields[$field] = (string) ($data[$field] ?? '');
        }
        foreach (self::FLAGS as $field) {
            $fields[$field] = !empty($data[$field]) ? 1 : 0;
        }
        foreach (self::FILES as $field) {
            if ($request->hasFile($field)) {
                $fields[$field] = $this->upload($request, $field);
            } elseif (!$product->exists) {
                $fields[$field] = '';
            }
        }

        if (isset($data['DisplayOrder'])) {
            $fields['DisplayOrder'] = (int) $data['DisplayOrder'];
        } elseif (!$product->exists) {
            $fields['DisplayOrder'] = (int) Product::max('Id') + 1;
        }

        return $fields;
    }

    /** "Bosch Drill GSB 550 / 13mm" => "bosch-drill-gsb-550-13mm" */
    private function keyFromName(string $name): string
    {
        return trim(preg_replace('/-+/', '-', preg_replace('/[^a-z0-9]+/', '-', strtolower($name))), '-');
    }

    private function upload(Request $request, string $field): string
    {
        if (!$request->hasFile($field)) {
            return '';
        }

        $file = $request->file($field);
        $name = $this->safeUploadName($file);
        $this->storeUpload($file, public_path(Product::IMAGE_FOLDER), $name);

        return $name;
    }

    // ---------------------------------------------------------------- helpers: options and prices

    private function optionsPage(Product $product, ProductOptions $editoption)
    {
        return view('admin.product.options', [
            'product' => $product,
            'prodoptions' => ProductOptions::where('Prod', $product->Id)->orderBy('Id')->get(),
            'editoption' => $editoption,
            'barcodeOnly' => $this->barcodeOnly(),
        ]);
    }

    private function validatedOption(Request $request, Product $product, ProductOptions $option): array
    {
        $request->merge(['Title' => trim((string) $request->input('Title'))]);

        $data = $request->validate([
            'Title' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($product, $option) {
                $taken = ProductOptions::where('Prod', $product->Id)->where('Title', $value)
                    ->when($option->exists, fn ($q) => $q->where('Id', '!=', $option->Id))->exists();
                if ($taken) {
                    $fail('This product already has an option with this title.');
                }
            }],
            'barcode' => ['nullable', 'string', 'max:2000'],
            'Price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'Quantity' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'cust_qty_per_day' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'ShippingBox' => ['nullable', 'string', function ($attribute, $value, $fail) use ($option) {
                if ($value !== '0' && !isset(Product::SHIPPING_BOXES[$value]) && $value !== (string) $option->ShippingBox) {
                    $fail('Choose a shipping box size from the list.');
                }
            }],
            'Weight' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'Status' => ['required', Rule::in(array_keys(ProductOptions::STATUSES))],
        ], [], ['Title' => 'option title', 'cust_qty_per_day' => 'customer daily purchase limit', 'ShippingBox' => 'shipping box size']);

        return [
            'Title' => $data['Title'],
            'barcode' => trim((string) ($data['barcode'] ?? '')),
            'Price' => $data['Price'],
            'Quantity' => (int) ($data['Quantity'] ?? 0),
            'cust_qty_per_day' => (int) ($data['cust_qty_per_day'] ?? 0),
            'ShippingBox' => (string) ($data['ShippingBox'] ?? '0'),
            'Weight' => $data['Weight'] ?? 0,
            'Status' => (int) $data['Status'],
        ];
    }

    private function groupPricePage(Product $product, ProductPrices $editprice)
    {
        $groups = CustomerGroup::where('Status', 1)->orderBy('GroupTitle')->get(['Id', 'GroupTitle']);
        $groupprices = ProductPrices::notDeleted()->where('Prod', $product->Id)->whereNotIn('GroupId', CustomerGroup::deletedIds())->orderBy('Id')->get();
        $groupNames = CustomerGroup::whereIn('Id', $groupprices->pluck('GroupId')->push(0))->pluck('GroupTitle', 'Id');

        return view('admin.product.groupprice', compact('product', 'groups', 'groupprices', 'groupNames', 'editprice'));
    }

    private function validatedPrice(Request $request, Product $product, ProductPrices $price): array
    {
        $data = $request->validate([
            'GroupId' => ['required', 'integer', function ($attribute, $value, $fail) use ($price) {
                $active = CustomerGroup::where('Status', 1)->whereKey((int) $value)->exists();
                if (!$active && !($price->exists && (int) $value === (int) $price->GroupId)) {
                    $fail('Choose an active customer group.');
                }
            }],
            'Price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'Status' => ['required', Rule::in(array_keys(ProductPrices::STATUSES))],
        ], [], ['GroupId' => 'group']);

        // Price uses one active price per group: a second one would be ignored
        if ((int) $data['Status'] === ProductPrices::ACTIVE) {
            $other = ProductPrices::where('Prod', $product->Id)->where('GroupId', (int) $data['GroupId'])->where('Status', ProductPrices::ACTIVE)
                ->when($price->exists, fn ($q) => $q->where('Id', '!=', $price->Id))->exists();
            if ($other) {
                throw ValidationException::withMessages(['GroupId' => 'This group already has an active price for this product: edit that one instead.']);
            }
        }

        return ['GroupId' => (int) $data['GroupId'], 'Price' => $data['Price'], 'Status' => (int) $data['Status']];
    }

    // ---------------------------------------------------------------- helpers: lookups and rights

    private function productUrl(Product $product, string $page): string
    {
        return self::LIST_URL . '/' . $product->Id . '/' . $page;
    }

    private function find($id): Product
    {
        return Product::notDeleted()->findOrFail((int) $id);
    }

    private function findOption(Product $product, $id): ProductOptions
    {
        return ProductOptions::where('Prod', $product->Id)->findOrFail((int) $id);
    }

    private function findGallery($id): ProductGallery
    {
        $gallery = ProductGallery::notDeleted()->findOrFail((int) $id);
        $this->find($gallery->ProdId);

        return $gallery;
    }

    private function findPrice(Product $product, $id): ProductPrices
    {
        return ProductPrices::notDeleted()->where('Prod', $product->Id)->findOrFail((int) $id);
    }

    private function barcodeOnly(): bool
    {
        $admin = $this->currentAdmin();

        return $admin && (int) $admin->priority === self::BARCODE_ONLY_ROLE;
    }

    /** @return array<string, bool> */
    private function rights(): array
    {
        $admin = $this->currentAdmin();
        $can = fn (string $action) => !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);
        $barcodeOnly = $this->barcodeOnly();

        return [
            'add' => $can('Add') && !$barcodeOnly,
            'edit' => $can('Edit'),
            'delete' => $can('Delete'),
            'status' => $can('Status'),
            'bulk' => $can('Bulk Action'),
            'quantity' => $can('Quantity Update'),
            'groupprice' => $can('Group Price'),
            'options' => $can('Product Options'),
            'images' => $can('Images'),
            'export' => $can('Export CSV'),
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
