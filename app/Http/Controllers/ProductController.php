<?php

namespace App\Http\Controllers;

use App\Models as HWCModel;
use App\Jobs\SendProductEnquiryEmail;
use App\Mail\TemplateMail;
use App\Models\Bannerads;
use App\Models\Brand;
use App\Models\BrandPrice;
use App\Models\Category;
use App\Models\EmailTemplate;
use App\Models\PaymentMethods;
use App\Models\PaymentSettings;
use App\Models\Price;
use App\Models\Product;
use App\Models\ProductEnquiry;
use App\Models\ProductGallery;
use App\Models\ProductOptions;
use App\Models\ProductReviews;
use App\Models\Settings;
use App\Services\OrderServices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

/**
 * Storefront product pages: category / sub category / all categories, brands, brand products,
 * product details, promotions, new arrivals, search, and their "Load More" endpoints.
 *
 * Every listing shows only what a customer may buy: active products of an active (or no) brand,
 * hidden from the current punchout client when its brand is (Product::visibleToPunchout). Sort and
 * page size come from fixed choices, filter ids are bound as integers.
 */
class ProductController extends Controller
{
    /** Product sort choices of the listings (descending, as the listing pages show them). */
    private const PRODUCT_SORTS = ['DisplayOrder', 'EnName', 'StandardPrice', 'Price'];
    /** Category sort choices (ascending). */
    private const CATEGORY_SORTS = ['DisplayOrder', 'EnName'];
    private const PAGE_SIZES = [20, 28, 36, 60];

    /** The columns a product card needs (includes/products). */
    private const CARD_COLUMNS = ['Id', 'UniqueKey', 'Image', 'EnName', 'Price', 'Quantity', 'enquiryProduct', 'onlineExclusive'];

    // ---------------------------------------------------------------- categories

    /** The products of one category (/category/{key}), filtered by brand. */
    public function productsByCategory($category, Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request);

        $categorydata = Category::select('TypeId', 'ParentLevel', 'EnName', 'UniqueKey')->active()
            ->whereRaw('LOWER(UniqueKey) = ?', [strtolower(trim((string) $category))])->first();
        if (!$categorydata) {
            return $this->pageNotFound();
        }

        $categoryid = $categorydata->TypeId ?? 0;
        $parentlevel = $categorydata->ParentLevel ?? 0;
        $categoryname = $parentname = $categorydata->EnName ?? '';
        $urlkey = $parenturl = $categorydata->UniqueKey ?? '';
        $grandparentname = $grandparenturl = '';

        // breadcrumb: up to the parent and grandparent
        $ancestors = $categorydata ? $this->ancestors($categorydata) : [];
        if (isset($ancestors[0])) {
            [$parentname, $parenturl] = [$ancestors[0]->EnName, $ancestors[0]->UniqueKey];
        }
        if (isset($ancestors[1])) {
            [$grandparentname, $grandparenturl] = [$ancestors[1]->EnName, $ancestors[1]->UniqueKey];
        }

        $brandIds = $this->ids($request->input('bid'));
        $bid = implode(',', $brandIds);

        // the brand filter: brands of this category and its parents
        $catIds = array_merge([$categoryid], array_map(fn ($c) => (int) $c->TypeId, $ancestors));
        $brands = Brand::select('BrandId as id', 'EnName as name')->where('BrandStatus', Brand::ACTIVE)->visibleToPunchout()
            ->when($categorydata, fn ($q) => $q->whereIn('BrandId', $this->shownProducts()->whereIn('Types', $this->typeKeys($catIds))->select('Brand')))
            ->orderBy('DisplayOrder')->get();

        $inCategory = fn () => $this->shownProducts()->where('Types', (string) $categoryid)->when($brandIds, fn ($q) => $q->whereIn('Brand', $brandIds));
        $producttags = $this->productTags($inCategory());
        $products = $inCategory()->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show);

        return view('frontend.product.products_by_category', $this->withCards($products, compact('products', 'parentname', 'parenturl', 'parentlevel', 'categoryname',
            'grandparenturl', 'grandparentname', 'page', 'show', 'sortby', 'urlkey', 'brands', 'bid', 'producttags', 'categoryid') + [
            'adbanners' => getBanners('types'),
        ]));
    }

    /** The sub categories of a category (/categories/{key}); without any, its products. */
    public function listSubCategories($category, Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request, self::CATEGORY_SORTS);

        $categorydata = Category::findActiveByKey((string) $category);
        if (!$categorydata) {
            return $this->pageNotFound();
        }

        $types = $this->subCategories((int) $categorydata->TypeId, $sortby, $show);
        if ($types->isEmpty()) {
            return redirect('category/' . $category);
        }

        $parent = Category::active()->where('TypeId', $categorydata->ParentLevel)->first(['EnName', 'UniqueKey']);

        // the side menu: the sub categories and theirs
        $categories = Category::selectRaw('TypeId, LOWER(UniqueKey) as UniqueKey, Image, EnName')->active()->where('ParentLevel', $categorydata->TypeId)
            ->with('children', fn ($q) => $q->selectRaw('TypeId, ParentLevel, LOWER(UniqueKey) as UniqueKey, EnName')->active()->orderBy('DisplayOrder'))
            ->orderByDesc('DisplayOrder')->get();

        return view('frontend.product.types', $this->categoryCards($types) + [
            'types' => $types,
            'categoryname' => $categorydata->EnName,
            'page' => $page, 'show' => $show, 'sortby' => $sortby,
            'urlkey' => $category,
            'parentlevel' => $categorydata->ParentLevel,
            'parentId' => (int) $categorydata->TypeId,
            'products' => [],
            'categories' => $categories,
            'parenturl' => $parent->UniqueKey ?? '',
            'parentname' => $parent->EnName ?? '',
            'adbanners' => Bannerads::onPage('types')->get(),
        ]);
    }

    /** All top categories (/types). */
    public function alltypes(Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request, self::CATEGORY_SORTS);
        $types = $this->subCategories(0, $sortby, $show);

        return view('frontend.product.alltypes', $this->categoryCards($types) + compact('types', 'page', 'show', 'sortby'));
    }

    /** "Load More" of /types and /categories/{key} (parent: the category, 0 = top categories). */
    public function gettypeslist(Request $request)
    {
        [, $show, $sortby] = $this->listing($request, self::CATEGORY_SORTS);
        $types = $this->subCategories(max(0, (int) $request->input('parent', 0)), $sortby, $show);

        return response(view('frontend.product.partials.type-cards', $this->categoryCards($types) + ['types' => $types])->render());
    }

    // ---------------------------------------------------------------- brands

    /** All brands A-Z (/brands), searched by name, or one letter. */
    public function brands(Request $request)
    {
        $filter = (string) $request->input('filter', '');
        $brandname = mb_substr(trim((string) $request->input('brandname', '')), 0, 100);

        $brandGroups = Brand::select('BrandId', 'EnName', 'UniqueKey')->where('BrandStatus', Brand::ACTIVE)->visibleToPunchout()
            ->when($brandname !== '', fn ($q) => $q->where('EnName', 'like', '%' . addcslashes($brandname, '%_\\') . '%'))
            ->orderBy('EnName')->get()
            ->groupBy(function ($brand) {
                $first = strtoupper(mb_substr(ltrim((string) $brand->EnName), 0, 1));

                return ctype_digit($first) ? '0-9' : $first;
            });

        return view('frontend.product.brands', compact('filter', 'brandname', 'brandGroups'));
    }

    /** The products of one brand (/brand/{key}), filtered by category. */
    public function branditems($brand, Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request);

        // A brand hidden from the current punchout client is not found; unknown, inactive and deleted brands neither.
        $branddata = Brand::whereRaw('LOWER(UniqueKey) = ?', [strtolower(trim((string) $brand))])
            ->where('BrandStatus', Brand::ACTIVE)->visibleToPunchout()->first();
        if (!$branddata) {
            return $this->pageNotFound();
        }

        $bid = $branddata->BrandId;
        $catIds = $this->ids($request->input('cid'));
        $catid = implode(',', $catIds);

        $categories = Category::select('TypeId as id', 'EnName as name')->active()
            ->whereIn('TypeId', $this->shownProducts()->where('Brand', $bid)->select('Types'))->get();

        $ofBrand = fn () => $this->shownProducts()->where('Brand', $bid)->when($catIds, fn ($q) => $q->whereIn('Types', $this->typeKeys($catIds)));
        $producttags = $this->productTags($ofBrand());
        $products = $ofBrand()->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show);

        return view('frontend.product.branditems', $this->withCards($products, compact('products', 'branddata', 'categories', 'brand', 'sortby', 'show', 'page',
            'catid', 'bid', 'producttags') + ['adbanners' => Bannerads::onPage('brands')->get()]));
    }

    // ---------------------------------------------------------------- one product

    public function productDetails(Request $request, $productKey)
    {
        $productdetail = Product::where(['UniqueKey' => (string) $productKey, 'ProdStatus' => 1])->ofActiveBrand()->first();
        if (!$productdetail || $productdetail->isHiddenForPunchout()) {
            return $this->pageNotFound();
        }

        // breadcrumb: the top category first, then the sub categories down to the product's own
        $own = Category::select('TypeId', 'ParentLevel', 'EnName', 'UniqueKey')->where('TypeId', $productdetail->Types)->first();
        $trail = $own ? array_reverse(array_merge([$own], $this->ancestors($own))) : [];
        [$category, $categoryurl] = isset($trail[0]) ? [$trail[0]->EnName, $trail[0]->UniqueKey] : ['', ''];
        [$subcategory, $subcategoryurl] = isset($trail[1]) ? [$trail[1]->EnName, $trail[1]->UniqueKey] : ['', ''];
        [$childcategory, $childcategoryurl] = isset($trail[2]) ? [$trail[2]->EnName, $trail[2]->UniqueKey] : ['', ''];

        $relatedproducts = $this->shownProducts()->select(['Id', 'EnName', 'UniqueKey', 'Image', 'Quantity', 'Price'])
            ->where('Types', $productdetail->Types)->where('Id', '!=', $productdetail->Id)
            ->inRandomOrder()->take(6)->get();

        // favourite ids for the product's button and the related product hearts (empty for guests)
        $favproducts = getFavProductsIds();

        return view('frontend.product.productdetails', [
            'productdetail' => $productdetail,
            'category' => $category, 'categoryurl' => $categoryurl,
            'subcategory' => $subcategory, 'subcategoryurl' => $subcategoryurl,
            'childcategory' => $childcategory, 'childcategoryurl' => $childcategoryurl,
            'relatedproducts' => $relatedproducts,
            'variants' => $productdetail->variants()->select(['Id', 'Title'])->where('Status', ProductOptions::ACTIVE)->get(),
            'galleries' => ProductGallery::where(['ProdId' => $productdetail->Id, 'Status' => 1])->orderBy('DisplayOrder')->get(),
            'paymentmethods' => PaymentMethods::select(['id', 'payment_logo'])->where(['type' => 1, 'status' => 1])->get(),
            'brandObj' => Brand::select('youtube_available')->where('BrandId', $productdetail->Brand)->first(),
            'isFavourite' => in_array($productdetail->Id, $favproducts),
            'favproducts' => $favproducts,
        ]);
    }

    /**
     * Price of a product with an option, for the product page and the admin order page.
     * Reply (unchanged): "price#price with GST#discounted (1/0)#price before discount#with GST".
     */
    public function setOptionPrice(Request $request)
    {
        $productid = (int) $request->input('prodid');
        $optionid = (int) $request->input('optionid');
        $displayprice = (float) $request->input('displayprice');

        $price = new Price();
        $gstprice = $price->getGSTPrice($displayprice, 'SG');
        $oldprice = $oldgstprice = 0;
        $isdiscount = 0;

        $product = Product::select('Id', 'StandardPrice', 'IsPromotion', 'Types', 'Brand', 'Price')->find($productid);
        $option = $product ? ProductOptions::select('Id', 'Price')->where('Id', $optionid)->where('Prod', $productid)->first() : null;

        if ($option) {
            $displayprice += $price->getOptionPrice($productid, $optionid);
            $gstprice = $price->getGSTPrice($displayprice, 'SG');

            $settings = PaymentSettings::current();
            $globaldiscount = (float) ($settings->discount_percentage ?? 0);
            $promodiscount = (float) ($settings->promo_discount_percentage ?? 0);

            $brand = $product->Brand > 0 ? Brand::select('exclude_global_dis', 'dis_type')->where('BrandId', $product->Brand)->first() : null;
            $generalDiscountAllowed = !$brand || (int) $brand->exclude_global_dis !== 1;
            $groupPriceAllowed = !$brand || (int) $brand->dis_type !== 0;
            $hasGroupPrice = BrandPrice::where(['Brand' => $product->Brand, 'GroupId' => 1, 'Status' => 1])->exists();

            if (($hasGroupPrice && $groupPriceAllowed) || ($globaldiscount > 0 && $generalDiscountAllowed)
                || ($promodiscount > 0 && $generalDiscountAllowed && (int) $product->IsPromotion === 1)) {
                $isdiscount = 1;
                $oldprice = $product->Price + $option->Price;
                $oldgstprice = $price->getGSTPrice($oldprice, 'SG');
            }
        }

        return response(number_format($displayprice, 2) . '#' . number_format($gstprice, 2) . '#' . $isdiscount . '#' . number_format($oldprice, 2) . '#' . number_format($oldgstprice, 2));
    }

    /** A logged-in customer's rating (0-5) and comment on a product; one per customer and product. */
    public function productrating(Request $request)
    {
        $customerId = (int) Auth::id();
        $data = Validator::make($request->all(), [
            'prodid' => ['required', 'integer', 'exists:products,Id'],
            'rating' => ['required', 'numeric', 'min:0', 'max:5'],
            'comments' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($customerId <= 0 || $data->fails()) {
            return response('Failed', 422);
        }

        $values = $data->validated();
        $key = ['ProdId' => (int) $values['prodid'], 'CustomerId' => $customerId];
        (ProductReviews::where($key)->first() ?? new ProductReviews())
            ->forceFill($key + ['rating' => $values['rating'], 'comments' => (string) ($values['comments'] ?? ''), 'status' => 1])
            ->save();

        return response('Success');
    }

    /** "Email us" on the product page: emails the enquiry to the shop (email template 7). */
    public function enquiryemailus(Request $request)
    {
        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'message' => ['required', 'string', 'max:5000'],
            'productname' => ['nullable', 'string', 'max:255'],
        ]);
        if ($data->fails()) {
            return response('Failed', 422);
        }
        $values = $data->validated();

        $settings = Settings::where('id', 1)->first();
        $template = EmailTemplate::where(['template_type' => 7, 'status' => 1])->first();
        if (!$settings || !$template) {
            return response('Success');
        }

        // what the customer typed goes into an HTML email: escaped
        $replace = [
            '{companyname}' => e($settings->company_name),
            '{logo}' => '<img src="' . url('/img/logo.png') . '">',
            '{name}' => e($values['name']),
            '{email}' => e($values['email']),
            '{phone}' => e($values['phone']),
            '{message}' => nl2br(e($values['message'])),
            '{productdetails}' => e($values['productname'] ?? ''),
        ];

        try {
            Mail::to($settings->admin_email)->cc(array_filter([$settings->cc_email]))
                ->send(new TemplateMail(strtr((string) $template->subject, ['{companyname}' => $settings->company_name]), strtr((string) $template->content, $replace)));
        } catch (\Throwable $e) {
            Log::error('Product enquiry email failed', ['error' => $e->getMessage()]);
        }

        return response('Success');
    }

    /** A question about a product: kept first, then emailed by the queue. */
    public function submitqa(Request $request)
    {
        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'question' => ['required', 'string', 'max:5000'],
            'productid' => ['nullable', 'integer'],
            'productcode' => ['nullable', 'string', 'max:255'],
            'productname' => ['nullable', 'string', 'max:255'],
        ]);
        if ($data->fails()) {
            return response()->json(['status' => false, 'message' => $data->errors()->first(), 'data' => null]);
        }
        $values = $data->validated();

        $enquiry = ProductEnquiry::create([
            'product_id' => Product::where('Id', (int) ($values['productid'] ?? 0))->value('Id'), // null if the id isn't a real product
            'user_id' => Auth::id(),
            'name' => $values['name'],
            'email' => $values['email'],
            'notes' => $values['question'],
            'status' => ProductEnquiry::STATUS_NEW,
        ]);

        SendProductEnquiryEmail::dispatch($enquiry, (string) ($values['productname'] ?? ''), (string) ($values['productcode'] ?? ''));

        return response()->json(['status' => true, 'message' => null, 'data' => null]);
    }

    // ---------------------------------------------------------------- promotions, new arrivals, search

    public function promotions(Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request);
        $catIds = $this->ids($request->input('cid'));
        $brandIds = $this->ids($request->input('bid'));
        [$catid, $bid] = [implode(',', $catIds), implode(',', $brandIds)];

        $promoted = fn () => $this->shownProducts()->where('isPromotion', 1);

        // the filters: categories and brands that have promotions
        $categories = Category::select('TypeId as id', 'EnName as name')->active()->whereIn('TypeId', $promoted()->select('Types'))->orderBy('DisplayOrder')->get();
        $brands = Brand::select('BrandId as id', 'EnName as name')->where('BrandStatus', Brand::ACTIVE)->visibleToPunchout()
            ->whereIn('BrandId', $promoted()->select('Brand'))->orderBy('EnName')->get();

        $filtered = fn () => $promoted()->when($catIds, fn ($q) => $q->whereIn('Types', $this->typeKeys($catIds)))->when($brandIds, fn ($q) => $q->whereIn('Brand', $brandIds));
        $producttags = $this->productTags($filtered());
        $products = $filtered()->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show);

        return view('frontend.product.promotions', $this->withCards($products, compact('products', 'categories', 'brands', 'page', 'show', 'sortby', 'catid', 'bid', 'producttags') + [
            'parentcategory' => '',
            'adbanners' => Bannerads::onPage('promotions')->get(),
        ]));
    }

    /** The newest products. */
    public function newArrivals(Request $request)
    {
        [$page, $show, $sortby] = $this->listing($request, [...self::PRODUCT_SORTS, 'Id'], 'Id', app()->environment('local') ? 20 : 60);
        $catIds = $this->ids($request->input('cid'));
        $brandIds = $this->ids($request->input('bid'));
        [$catid, $bid] = [implode(',', $catIds), implode(',', $brandIds)];

        $filtered = fn () => $this->shownProducts()->when($catIds, fn ($q) => $q->whereIn('Types', $this->typeKeys($catIds)))->when($brandIds, fn ($q) => $q->whereIn('Brand', $brandIds));
        $producttags = $this->productTags($filtered());
        $products = $filtered()->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show);

        // (the page has no category / brand filter)
        return view('frontend.product.newarrivals', $this->withCards($products, compact('products', 'page', 'show', 'sortby', 'catid', 'bid', 'producttags') + [
            'categories' => collect(), 'brands' => collect(), 'parentcategory' => '',
            'adbanners' => Bannerads::select('Video', 'ban_link', 'EnBanimage', 'ban_name')->onPage('new-arrival')->get(),
        ]));
    }

    /** Products whose name or code contains the search words. */
    public function search(Request $request)
    {
        $searchkey = mb_substr(trim((string) $request->input('searchkey')), 0, 200);
        if ($searchkey === '') {
            return redirect('/');
        }

        [$page, $show, $sortby] = $this->listing($request);
        $catIds = $this->ids($request->input('cid'));
        $brandIds = $this->ids($request->input('bid'));
        [$catid, $bid] = [implode(',', $catIds), implode(',', $brandIds)];

        $found = fn () => $this->shownProducts()->where(fn ($q) => $this->matchSearch($q, $searchkey));

        $categories = Category::select('TypeId as id', 'EnName as name')->active()->whereIn('TypeId', $found()->select('Types'))->orderBy('DisplayOrder')->get();
        $brands = Brand::select('BrandId as id', 'EnName as name')->where('BrandStatus', Brand::ACTIVE)->visibleToPunchout()
            ->whereIn('BrandId', $found()->select('Brand'))->orderBy('EnName')->get();

        $filtered = fn () => $found()->when($catIds, fn ($q) => $q->whereIn('Types', $this->typeKeys($catIds)))->when($brandIds, fn ($q) => $q->whereIn('Brand', $brandIds));
        $promoproducts = $filtered()->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show)->withQueryString();
        // the view reads ->ProdTags of each row
        $producttags = $filtered()->whereNotNull('ProdTags')->where('ProdTags', '<>', '')->select('ProdTags')->distinct()->orderBy('ProdTags')->get();

        return view('frontend.product.search', $this->withCards($promoproducts, compact('promoproducts', 'categories', 'brands', 'page', 'show', 'sortby', 'catid', 'bid', 'searchkey', 'producttags') + [
            'parentcategory' => '',
        ]));
    }

    /** "Load More" of the product listings: the next page of cards (same filters as the page). */
    public function getproductslist(Request $request)
    {
        [, $show, $sortby] = $this->listing($request, [...self::PRODUCT_SORTS, 'Id']);
        $catIds = $this->ids($request->input('cid'));
        $brandIds = $this->ids($request->input('bid'));
        $searchkey = mb_substr(trim((string) $request->input('searchkey', '')), 0, 200);

        $products = $this->shownProducts()
            ->when((int) $request->input('IsPromotion') === 1, fn ($q) => $q->where('isPromotion', 1))
            ->when($catIds, fn ($q) => $q->whereIn('Types', $this->typeKeys($catIds)))
            ->when($brandIds, fn ($q) => $q->whereIn('Brand', $brandIds))
            ->when($searchkey !== '', fn ($q) => $q->where(fn ($w) => $this->matchSearch($w, $searchkey)))
            ->select(self::CARD_COLUMNS)->orderByDesc($sortby)->paginate($show);

        return response(view('includes.products', $this->withCards($products, ['products' => $products]))->render());
    }

    // ---------------------------------------------------------------- helpers

    /** Products a customer may see and buy here. */
    private function shownProducts(): Builder
    {
        return Product::where('ProdStatus', 1)->visibleToPunchout()->ofActiveBrand();
    }

    /** [page, page size, sort column]: only the offered choices, anything else the default. */
    private function listing(Request $request, array $sorts = self::PRODUCT_SORTS, ?string $defaultSort = null, int $defaultShow = 20): array
    {
        $sort = (string) $request->input('sortby', '');
        $show = (int) $request->input('show', $defaultShow);

        return [
            max(1, (int) $request->input('page', 1)),
            in_array($show, self::PAGE_SIZES, true) ? $show : $defaultShow,
            in_array($sort, $sorts, true) ? $sort : ($defaultSort ?? $sorts[0]),
        ];
    }

    /** Positive ids from "1,2,3" or an array. */
    private function ids($value): array
    {
        $ids = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
    }

    /**
     * Category ids as text, for searching products.Types. The column is text: compared with a number
     * the database converts every row and cannot use the index on it.
     */
    private function typeKeys(array $ids): array
    {
        return array_map('strval', $ids);
    }

    /** Name or product code contains the words (bound, LIKE characters escaped). */
    private function matchSearch($query, string $searchkey)
    {
        $like = '%' . addcslashes($searchkey, '%_\\') . '%';

        return $query->where('EnName', 'like', $like)->orWhere('ProdCode', 'like', $like);
    }

    /** The distinct tags of the listed products, for the tag filter. */
    private function productTags(Builder $products): Collection
    {
        return $products->whereNotNull('ProdTags')->where('ProdTags', '<>', '')->distinct()->orderBy('ProdTags')->pluck('ProdTags');
    }

    /** The view data the product cards need: favourites, and which products have active options (one query). */
    private function withCards($products, array $data): array
    {
        return $data + [
            'favproducts' => getFavProductsIds(),
            'withOptions' => Product::idsWithActiveOptions(collect($products->items())->pluck('Id')->all()),
            'roundObj' => app(OrderServices::class),
        ];
    }

    /** The parent and grandparent of a category (active ones only), nearest first. */
    private function ancestors(Category $category): array
    {
        $ancestors = [];
        $parentId = (int) $category->ParentLevel;
        while ($parentId > 0 && count($ancestors) < Category::MAX_DEPTH - 1) {
            $parent = Category::select('TypeId', 'ParentLevel', 'EnName', 'UniqueKey')->active()->where('TypeId', $parentId)->first();
            if (!$parent) {
                break;
            }
            $ancestors[] = $parent;
            $parentId = (int) $parent->ParentLevel;
        }

        return $ancestors;
    }

    private function subCategories(int $parentId, string $sortby, int $show)
    {
        return Category::selectRaw('TypeId, ParentLevel, LOWER(UniqueKey) as UniqueKey, Image, EnName')->active()
            ->where('ParentLevel', $parentId)->orderBy($sortby)->paginate($show);
    }

    /**
     * For category cards: typeCounts (TypeId => active products in it and its sub categories, down
     * to Category::MAX_DEPTH) and typeParents (TypeId => true when it has sub categories).
     * Two queries for the whole page.
     */
    private function categoryCards($types): array
    {
        $children = Category::active()->get(['TypeId', 'ParentLevel'])->groupBy('ParentLevel');

        $tree = [];
        foreach ($types as $type) {
            $ids = [(int) $type->TypeId];
            $level = [(int) $type->TypeId];
            for ($depth = 1; $depth < Category::MAX_DEPTH && $level; $depth++) {
                $level = collect($level)->flatMap(fn ($id) => ($children[$id] ?? collect())->pluck('TypeId'))->map(fn ($id) => (int) $id)->all();
                $ids = array_merge($ids, $level);
            }
            $tree[(int) $type->TypeId] = $ids;
        }

        $direct = $tree ? $this->shownProducts()->whereIn('Types', $this->typeKeys(array_merge(...array_values($tree))))
            ->select('Types', DB::raw('COUNT(*) AS total'))->groupBy('Types')->pluck('total', 'Types') : collect();

        return [
            'typeCounts' => array_map(fn ($ids) => (int) collect($ids)->sum(fn ($id) => $direct[$id] ?? 0), $tree),
            'typeParents' => collect(array_keys($tree))->filter(fn ($id) => isset($children[$id]))->mapWithKeys(fn ($id) => [$id => true])->all(),
        ];
    }
}
