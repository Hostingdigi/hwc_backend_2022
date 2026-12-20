<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductGallery;
use App\Models\ProductOptions;
use App\Models\ProductPrices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class ProductController extends Controller
{
    /** Product list filters: request field => session key it is remembered under. */
    private const SEARCH_FILTERS = [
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

    /** sortcolumn value => [column, direction]; anything else sorts by newest first. */
    private const SORT_OPTIONS = [
        1 => ['Brand', 'asc'],
        2 => ['Types', 'asc'],
        3 => ['EnName', 'asc'],
        4 => ['EnName', 'desc'],
    ];

    private const UPLOAD_DIR = 'uploads/product';

    public function index(Request $request)
    {
        $filters = $this->rememberSearchFilters($request);
        [$sortby, $sortorder] = $this->productSort($filters['sortcolumn']);

        $products = Product::whereRaw($this->productFilterSql($filters))->orderBy($sortby, $sortorder)->paginate(100);
        $categories = Category::where('ParentLevel', '=', 0)->orderBy('EnName', 'asc')->get();
        $brands = Brand::where('ParentLevel', '=', 0)->orderBy('EnName', 'asc')->get();
        $moduleaccess = Session::get('accessrights', []);
        $adminrole = $this->adminRole(0);

        return view('admin.product.index', array_merge($filters, compact('products', 'categories', 'brands', 'moduleaccess', 'adminrole')));
    }

    public function exportproducts(Request $request)
    {
        $filters = [];
        foreach (array_keys(self::SEARCH_FILTERS) as $field) {
            $filters[$field] = $request->{$field} ?? '';
        }
        [$sortby, $sortorder] = $this->productSort($filters['sortcolumn']);

        $products = Product::whereRaw($this->productFilterSql($filters))->orderBy($sortby, $sortorder)->get();

        // One query per lookup table instead of three queries per product.
        $categoryNames = Category::pluck('EnName', 'TypeId');
        $brandNames = Brand::pluck('EnName', 'BrandId');
        $optionTitles = collect();
        foreach ($products->pluck('Id')->chunk(1000) as $ids) {
            $optionTitles = $optionTitles->union(
                ProductOptions::whereIn('Prod', $ids->all())->orderBy('Id')->get(['Prod', 'Title'])->groupBy('Prod')
            );
        }

        $filename = 'products_' . date('YmdHis') . '.csv';

        return response()->streamDownload(function () use ($products, $categoryNames, $brandNames, $optionTitles) {
            $fp = fopen('php://output', 'w');
            $uploadUrl = url('/') . '/' . self::UPLOAD_DIR . '/';
            $fileUrl = fn ($file) => $file != '' ? $uploadUrl . $file : '';

            fputcsv($fp, ['Product #', 'Name', 'Code', 'Category', 'Brand', 'Size', 'Color', 'Standard Price ($)', 'Price ($)', 'Vendor', 'Supplier', 'Quantity', 'Customer Qty Per Day', 'Shipping Box', 'Weight', 'Dimension', 'MOQ', 'Gebiz Item', 'IsFeatured', 'IsPromotion', 'Image', 'TDS', 'SDS', 'Options']);

            foreach ($products as $product) {
                fputcsv($fp, [
                    $product->Id,
                    $product->EnName,
                    $product->Code,
                    $categoryNames[$product->Types] ?? '',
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
                    isset($optionTitles[$product->Id]) ? $optionTitles[$product->Id]->pluck('Title')->implode(',') : '',
                ]);
            }

            fclose($fp);
        }, $filename, ['Content-Type' => 'application/csv']);
    }

    public function create()
    {
        $brands = Brand::all();
        $categories = Category::where('ParentLevel', '=', 0)->get();
        $displayorder = (int) Product::max('Id') + 1;

        return view('admin.product.create', compact('brands', 'categories', 'displayorder'));
    }

    public function store(Request $request)
    {
        $product = new Product();
        $product->EnName = $request->EnName;
        if ($request->UniqueKey != '') {
            $product->UniqueKey = $request->UniqueKey;
        } else {
            $uniqkey = str_replace([' ', '/', '&', '@', '#'], '-', $request->EnName);
            $product->UniqueKey = str_replace(['"', '---', '--', "'", ':', ';', ',', '%'], '', $uniqkey);
        }
        $product->ProdCode = $request->ProdCode;
        $product->barcode = $request->barcode;
        $product->Types = $request->Types;
        $product->Brand = $request->Brand;
        $product->Price = $request->Price;
        $product->StandardPrice = $request->StandardPrice;
        $product->Vendor = $request->Vendor;
        $product->Supplier = $request->Supplier;
        $product->gebiz_item = $request->gebiz_item ?? 0;
        $product->Color = $request->Color;
        $product->Size = $request->Size;
        $product->Specs = $request->Specs;
        $product->Dimension = $request->Dimension;
        $product->MOQ = $request->MOQ;
        $product->unspsc = $request->unspsc;
        $product->Quantity = $request->Quantity;
        $product->cust_qty_per_day = $request->cust_qty_per_day;
        $product->ShippingBox = $request->ShippingBox;
        $product->Weight = $request->Weight;
        $product->Video = $request->Video;
        $product->IsFeatured = $request->IsFeatured;
        $product->IsPromotion = $request->IsPromotion;
        $product->IsNewarrival = (int) ($request->IsNewarrival ?? $request->isNewarrival ?? 0);
        $product->IsOverseasShippingTrue = $request->IsOverseasShippingTrue;
        $product->EnInfo = $request->EnInfo;
        $product->EnShortDesc = $request->EnShortDesc;
        $product->MetaTitle = $request->MetaTitle;
        $product->MetaKey = $request->MetaKey;
        $product->MetaDesc = $request->MetaDesc;
        $product->ProdStatus = $request->ProdStatus;
        $product->ProdTags = $request->ProdTags;

        foreach (['Image', 'LargeImage', 'MobileImage', 'MobileLargeImage', 'Tds', 'Sds'] as $field) {
            $product->{$field} = $this->uploadProductFile($request, $field);
        }

        foreach ($this->productExtraFields($request) as $column => $value) {
            $product->{$column} = $value;
        }

        $product->DisplayOrder = $request->DisplayOrder;
        $product->save();

        return redirect('/admin/products')->with('message', 'Product added successfully');
    }

    public function edit($id)
    {
        $brands = Brand::all();
        $categories = Category::where('ParentLevel', '=', 0)->get();
        $product = Product::find($id);
        $adminrole = $this->adminRole();

        return view('admin.product.edit', compact('product', 'brands', 'categories', 'adminrole'));
    }

    public function update(Request $request)
    {
        $id = $request->id;

        if ($this->adminRole() == 5) {
            Product::where('Id', '=', $id)->update(['barcode' => $request->barcode]);
            return $this->redirectToProducts('Product Successfully Updated!');
        }

        $productdata = [
            'EnName' => $request->EnName,
            'UniqueKey' => $request->UniqueKey,
            'ProdCode' => $request->ProdCode,
            'barcode' => $request->barcode,
            'Types' => $request->Types,
            'Brand' => $request->Brand,
            'Price' => $request->Price,
            'StandardPrice' => $request->StandardPrice,
            'Vendor' => $request->Vendor,
            'Supplier' => $request->Supplier,
            'gebiz_item' => $request->gebiz_item ?? 0,
            'Color' => $request->Color,
            'Size' => $request->Size,
            'Specs' => $request->Specs,
            'Dimension' => $request->Dimension,
            'MOQ' => $request->MOQ,
            'unspsc' => $request->unspsc,
            'Quantity' => $request->Quantity,
            'cust_qty_per_day' => $request->cust_qty_per_day,
            'ShippingBox' => $request->ShippingBox,
            'Weight' => $request->Weight,
            'Video' => $request->Video,
            'IsFeatured' => $request->IsFeatured,
            'IsPromotion' => $request->IsPromotion,
            'IsOverseasShippingTrue' => $request->IsOverseasShippingTrue,
            'EnInfo' => $request->EnInfo,
            'MetaTitle' => $request->MetaTitle,
            'MetaKey' => $request->MetaKey,
            'MetaDesc' => $request->MetaDesc,
            'ProdStatus' => $request->ProdStatus,
            'EnShortDesc' => $request->EnShortDesc,
            'ProdTags' => $request->ProdTags,
        ];

        // A new upload replaces the file; otherwise keep the one the form posted back.
        foreach (['Image', 'LargeImage', 'MobileImage', 'MobileLargeImage', 'Tds', 'Sds'] as $field) {
            $productdata[$field] = $this->uploadProductFile($request, $field, $request->{'Exist' . $field});
        }

        if ($request->has('IsNewarrival')) {
            $productdata['IsNewarrival'] = (int) $request->IsNewarrival;
        }

        Product::where('Id', '=', $id)->update(array_merge($productdata, $this->productExtraFields($request)));

        return $this->redirectToProducts('Product Successfully Updated!');
    }

    public function destroy($id)
    {
        Product::where('Id', '=', $id)->delete();

        return $this->redirectToProducts('Product Successfully Deleted!');
    }

    public function updatestatus($id, $status)
    {
        Product::where('Id', '=', $id)->update(['ProdStatus' => $status == 1 ? 0 : 1]);

        return $this->redirectToProducts('Product Status Successfully Updated!');
    }

    public function quantity($id)
    {
        $product = Product::find($id);

        return view('admin.product.quantity', compact('product'));
    }

    public function updatequantity(Request $request)
    {
        Product::where('Id', '=', $request->id)->update(['Quantity' => $request->Quantity + $request->remaining_qty]);

        return $this->redirectToProducts('Product Status Successfully Updated!');
    }

    public function gallery($id)
    {
        $product = Product::where('Id', '=', $id)->first();
        $galleries = ProductGallery::where('ProdId', '=', $id)->get();

        return view('admin.product.gallery', compact('galleries', 'product'));
    }

    public function addgallery(Request $request)
    {
        $id = $request->id;

        $productgallery = new ProductGallery();
        $productgallery->ProdId = $id;
        $productgallery->Title = $request->Title;
        $productgallery->Image = $this->uploadProductFile($request, 'Image');
        $productgallery->LargeImage = $this->uploadProductFile($request, 'LargeImage');
        $productgallery->Status = $request->Status;
        $productgallery->save();

        return redirect('/admin/products/' . $id . '/gallery')->with('success', 'Product Gallery Successfully Added!');
    }

    public function updategallerystatus($id, $status)
    {
        ProductGallery::where('Id', '=', $id)->update(['Status' => $status == 1 ? 0 : 1]);
        $productid = ProductGallery::where('Id', '=', $id)->value('ProdId') ?? 0;

        return redirect('/admin/products/' . $productid . '/gallery')->with('success', 'Product Status Successfully Updated!');
    }

    public function productoptions($id)
    {
        $product = Product::where('Id', '=', $id)->first();
        $prodoptions = ProductOptions::where('Prod', '=', $id)->get();
        $editoption = [];
        $adminrole = $this->adminRole();

        return view('admin.product.options', compact('prodoptions', 'product', 'editoption', 'id', 'adminrole'));
    }

    public function addoptions(Request $request)
    {
        $id = $request->id;

        $productoptions = new ProductOptions();
        $productoptions->Prod = $id;
        $productoptions->Title = $request->Title;
        $productoptions->barcode = $request->barcode;
        $productoptions->Price = $request->Price;
        $productoptions->Quantity = $request->Quantity ?? 0;
        $productoptions->cust_qty_per_day = $request->cust_qty_per_day ?? 0;
        $productoptions->ShippingBox = $request->ShippingBox;
        $productoptions->Weight = $request->Weight;
        $productoptions->Status = $request->Status;
        $productoptions->save();

        return redirect('/admin/products/' . $id . '/productoptions')->with('success', 'Product Options Successfully Added!');
    }

    public function editproductoptions($id, $prodid)
    {
        $product = Product::where('Id', '=', $prodid)->first();
        $prodoptions = ProductOptions::where('Prod', '=', $prodid)->get();
        $editoption = ProductOptions::where('Id', '=', $id)->first();
        $adminrole = $this->adminRole();

        return view('admin.product.options', compact('prodoptions', 'product', 'editoption', 'adminrole'));
    }

    public function updateoptions(Request $request)
    {
        $editid = $request->editid;

        if ($this->adminRole() == 5) {
            ProductOptions::where('Id', '=', $editid)->update(['barcode' => $request->barcode]);
        } else {
            ProductOptions::where('Id', '=', $editid)->update([
                'Title' => $request->Title,
                'barcode' => $request->barcode,
                'Price' => $request->Price,
                'Quantity' => $request->Quantity ?? 0,
                'cust_qty_per_day' => $request->cust_qty_per_day ?? 0,
                'ShippingBox' => $request->ShippingBox,
                'Weight' => $request->Weight,
                'Status' => $request->Status,
            ]);
        }

        return redirect('/admin/products/' . $request->id . '/productoptions')->with('success', 'Product Options Successfully Added!');
    }

    public function updateoptionstatus($id, $status)
    {
        $prodid = ProductOptions::where('Id', '=', $id)->value('Prod');
        ProductOptions::where('Id', '=', $id)->update(['Status' => $status == 1 ? 0 : 1]);

        return redirect('/admin/products/' . $prodid . '/productoptions')->with('success', 'Product Option Status Successfully Updated!');
    }

    public function bulkoptionupdate(Request $request)
    {
        $this->applyBulkAction(ProductOptions::class, $request, $request->optionids, [], [
            // bulk_action => [request field prefix (+ option id), column]
            'update_price' => ['Price', 'Price'],
            'update_qty' => ['Quantity', 'Quantity'],
            'update_boxsize' => ['ShippingBox', 'ShippingBox'],
            'update_custqty' => ['custqty', 'cust_qty_per_day'],
        ]);

        return redirect('/admin/products/' . $request->prodid . '/productoptions')->with('success', 'Product Option Successfully Updated!');
    }

    public function bulkupdate(Request $request)
    {
        $this->applyBulkAction(Product::class, $request, $request->productids, [
            // bulk_action => [column, value] set on every selected product
            'assign_promo' => ['IsPromotion', 1],
            'remove_promo' => ['IsPromotion', 0],
            'assign_new' => ['IsNewarrival', 1],
            'remove_new' => ['IsNewarrival', 0],
            'status_active' => ['ProdStatus', 1],
            'status_inactive' => ['ProdStatus', 0],
        ], [
            // bulk_action => [request field prefix (+ product id), column]
            'update_price' => ['Price', 'Price'],
            'update_weight' => ['Weight', 'Weight'],
            'update_qty' => ['Qty', 'Quantity'],
            'update_boxsize' => ['ShippingBox', 'ShippingBox'],
            'update_custqty' => ['cust_qty', 'cust_qty_per_day'],
            'update_disporder' => ['dorder', 'DisplayOrder'],
        ]);

        return $this->redirectToProducts('Product Successfully Updated!');
    }

    public function groupprice($id)
    {
        $product = Product::where('Id', '=', $id)->first();
        $groupprices = ProductPrices::where('Prod', '=', $id)->whereNotIn('GroupId', CustomerGroup::deletedIds())->get();
        $groups = CustomerGroup::where('Status', '=', '1')->get();
        $editprice = [];

        return view('admin.product.groupprice', compact('groupprices', 'product', 'editprice', 'groups'));
    }

    public function addgroupprice(Request $request)
    {
        $productprice = new ProductPrices;
        $productprice->GroupId = $request->GroupId;
        $productprice->Prod = $request->productid;
        $productprice->Price = $request->Price;
        $productprice->Status = $request->Status;
        $productprice->save();

        return redirect('/admin/products/' . $request->productid . '/groupprice')->with('success', 'Group Price Successfully Added!');
    }

    public function editgroupprice($id, $productid)
    {
        $product = Product::where('Id', '=', $productid)->first();
        $groups = CustomerGroup::where('Status', '=', '1')->get();
        $groupprices = ProductPrices::where('Prod', '=', $productid)->whereNotIn('GroupId', CustomerGroup::deletedIds())->get();
        $editprice = $groupprices->firstWhere('Id', $id);

        return view('admin.product.groupprice', compact('product', 'groups', 'groupprices', 'editprice'));
    }

    public function updategroupprice(Request $request)
    {
        ProductPrices::where('Id', '=', $request->editid)->update([
            'GroupId' => $request->GroupId,
            'Prod' => $request->productid,
            'Price' => $request->Price,
            'Status' => $request->Status,
        ]);

        return redirect('admin/products/' . $request->productid . '/groupprice')->with('success', 'Group Price Successfully Updated');
    }

    public function destroygroupprice($id, $productid)
    {
        ProductPrices::where('Id', '=', $id)->delete();

        return redirect('admin/products/' . $productid . '/groupprice')->with('success', 'Group Price Successfully Deleted');
    }

    public function clearproductsearch()
    {
        Session::forget(array_values(self::SEARCH_FILTERS));

        return redirect('admin/products');
    }

    /**
     * The list filters: a value in the request is used and remembered in the
     * session; a filter the request leaves out falls back to the remembered one.
     */
    private function rememberSearchFilters(Request $request)
    {
        $filters = [];
        foreach (self::SEARCH_FILTERS as $field => $sessionKey) {
            if (isset($request->{$field})) {
                Session::put($sessionKey, $request->{$field});
            }
            $filters[$field] = Session::get($sessionKey, '');
        }

        return $filters;
    }

    /**
     * Raw WHERE clause for the product list and export. Numbers are cast and
     * text is quoted, so no request value reaches the SQL as written.
     */
    private function productFilterSql(array $f)
    {
        $where = ['Id > 0'];

        if ($f['status'] != '') {
            $where[] = 'ProdStatus = ' . (int) $f['status'];
        }
        if ($f['Types'] != '' && $f['Types'] > 0) {
            $where[] = 'Types = ' . (int) $f['Types'];
        }
        if ($f['Brand'] != '' && $f['Brand'] > 0) {
            $where[] = 'Brand = ' . (int) $f['Brand'];
        }
        if ($f['EnName'] != '') {
            $where[] = $f['Nametype'] == 1
                ? 'EnName = ' . $this->sqlQuote($f['EnName'])
                : 'EnName LIKE ' . $this->sqlLike($f['EnName']);
        }
        if ($f['Qty'] != '' && $f['Qty'] > 0) {
            $where[] = 'Quantity ' . ($f['Qtytype'] == 1 ? '=' : '<=') . ' ' . (int) $f['Qty'];
        }
        if ($f['productcode'] != '') {
            $where[] = 'Code = ' . $this->sqlQuote($f['productcode']);
        }
        if ($f['barcode'] != '') {
            // Match the product's own barcode or the barcode of any of its options.
            $optionProductIds = ProductOptions::where('barcode', 'LIKE', '%' . $f['barcode'] . '%')->pluck('Prod')->all();
            $where[] = '(barcode LIKE ' . $this->sqlLike($f['barcode']) . ' OR Id in(' . $this->sqlIdList($optionProductIds) . '))';
        }
        if ($f['IsPromotion'] != '') {
            $where[] = 'IsPromotion = ' . (int) $f['IsPromotion'];
        }
        if ($f['IsNewarrival'] != '') {
            $where[] = 'IsNewarrival = ' . (int) $f['IsNewarrival'];
        }

        return implode(' AND ', $where);
    }

    /** [column, direction] for a sortcolumn value. */
    private function productSort($sortcolumn)
    {
        return self::SORT_OPTIONS[(int) $sortcolumn] ?? ['Id', 'DESC'];
    }

    /** Back to the product list with the remembered filters in the URL. */
    private function redirectToProducts($message)
    {
        $query = [];
        foreach (self::SEARCH_FILTERS as $field => $sessionKey) {
            if (Session::has($sessionKey)) {
                $query[$field] = Session::get($sessionKey);
            }
        }

        $url = '/admin/products' . ($query ? '?' . http_build_query($query) : '');

        return redirect($url)->with('success', $message);
    }

    /**
     * Store an uploaded product file and return its name, or $fallback when
     * the field has no upload.
     */
    private function uploadProductFile(Request $request, $field, $fallback = '')
    {
        if (!$request->hasFile($field)) {
            return $fallback;
        }

        $file = $request->file($field);
        $filename = $this->safeUploadName($file);
        $this->storeUpload($file, public_path(self::UPLOAD_DIR), $filename);

        return $filename;
    }

    /**
     * Runs a bulk action from the list pages on the selected ids: 'delete',
     * one of $setActions (same value on every row) or one of $fieldActions
     * (each row's value posted as <prefix><id>).
     */
    private function applyBulkAction($model, Request $request, $ids, array $setActions, array $fieldActions)
    {
        if (!is_array($ids) || empty($ids)) {
            return;
        }

        $action = $request->bulk_action;

        if ($action == 'delete') {
            $model::whereIn('Id', $ids)->delete();
        } elseif (isset($setActions[$action])) {
            [$column, $value] = $setActions[$action];
            $model::whereIn('Id', $ids)->update([$column => $value]);
        } elseif (isset($fieldActions[$action])) {
            [$prefix, $column] = $fieldActions[$action];
            DB::transaction(function () use ($model, $request, $ids, $prefix, $column) {
                foreach ($ids as $id) {
                    $model::where('Id', '=', $id)->update([$column => $request->{$prefix . $id}]);
                }
            });
        }
    }

    private function adminRole($default = '')
    {
        return Session::get('priority', $default);
    }

    /**
     * Fields added on live (online exclusive / enquiry / delivery options).
     * Only returned when the product form actually has them, so an older form
     * can't reset selfCollection/localShipping (DB default 1) to 0.
     */
    private function productExtraFields(Request $request)
    {
        // if (!$request->has('enquiryNotes') && !$request->has('onlineExclusiveNotes') && !$request->has('warningMessage')) {
        //     return [];
        // }

        return [
            'onlineExclusive' => (int) ($request->onlineExclusive ?? 0),
            'onlineExclusiveNotes' => $request->onlineExclusiveNotes,
            'enquiryProduct' => (int) ($request->enquiryProduct ?? 0),
            'enquiryNotes' => $request->enquiryNotes,
            'warningMessage' => $request->warningMessage,
            'selfCollection' => (int) ($request->selfCollection ?? 0),
            'localShipping' => (int) ($request->localShipping ?? 0),
        ];
    }
}
