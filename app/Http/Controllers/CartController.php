<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Category;
use App\Models as HWCModel;
use App\Models\Brand;
use App\Models\Promotions;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Cart;
use App\Models\Price;
use App\Models\ProductOptions;
use App\Models\Customer;
use App\Models\ShippingMethods;
use App\Models\PaymentMethods;
use App\Models\Country;
use Illuminate\Support\Str;
use App\Models\OrderMaster;
use App\Models\OrderDetails;
use App\Models\PaymentSettings;
use App\Models\Settings;
use App\Models\EmailTemplate;
use App\Models\Couponcode;
use App\Models\CouponCodeUsage;
use App\Models\Bannerads;
use App\Models\InternationalShipping;
use App\Models\SessionCart;

use Illuminate\Support\Facades\Session;
use DB;
use App\Models\PageContent;
use Mail;
use Auth;
use App\Services\CartServices;
use App\Services\OrderServices;

class CartController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    protected $cartServices = null;
    protected $orderServices = null;
    public function __construct(CartServices $cartServices, OrderServices $orderServices)
    {
        $this->cartServices = $cartServices;
        $this->orderServices = $orderServices;
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        $cartItems = $this->cartServices->cartItems();
        $cartdata = $cartItems['cartItems'];
        $subtotal = $cartItems['subTotal'];
        $grandtotal = $cartItems['grandTotal'];
        $couponcode = session()->get('couponcode','');
        $gst = $cartItems['taxDetails']['taxTotal'];
        $taxtitle = $cartItems['taxDetails']['taxLabel'];
        $taxLabelOnly = $cartItems['taxDetails']['taxLabelOnly'];

        return view('frontend.cart.index', compact('cartdata', 'subtotal', 'gst', 'grandtotal', 'taxtitle', 'couponcode', 'taxLabelOnly'));
    }

    public function old_index()
    {
        $cartdata = $taxvals = [];
        $couponcode = '';
        $taxtitle = 'GST (7%)';
        $subtotal = $grandtotal = 0;
        $sesid = Session::get('_token');
        if (Session::has('cartdata')) {
            $cartdata = Session::get('cartdata');
        }
        $cart = new Cart();
        $subtotal = $cart->getSubTotal();
        //$gst = $cart->getGST($subtotal);

        $countryid = 0;
        $country = '';
        if (auth()->check()) {
            $userid = auth()->id();
            $customer = Customer::where('cust_id', '=', $userid)->first();
            $countryid = $customer->cust_country;
            $countrydata = Country::where('countryid', '=', $countryid)->select('countrycode')->first();
            if ($countrydata) {
                $country = $countrydata->countrycode;
            }
        }
        $taxes = $cart->getGST($subtotal, $country);

        if ($country != '') {
            $taxvals = @explode("|", $taxes);
            $taxtitle = $taxvals[0];
            $gst = $taxvals[1];
        } else {
            $gst = $taxes;
        }
        $grandtotal = $cart->getGrandTotal($subtotal, $gst);

        if (Session::has('couponcode')) {
            $couponcode = Session::get('couponcode');
        }

        return view('public/Cart.index', compact('cartdata', 'sesid', 'subtotal', 'gst', 'grandtotal', 'taxtitle', 'country', 'couponcode'));
    }

    public function addtocart(Request $request)
	{
		$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
		$productid = $request->productId;
		$optionid = $request->variantId;
		$optionprice = 0;
		$qty = $request->qty ?? 1;
		$cartdata = [];
		$rowId = Str::uuid();
		
		$prodoption = NULL;
		$sesid = session()->getId();
		$product = Product::where(['Id' => $productid, 'ProdStatus' => 1])->first();

		if(!$product) return [
			'status' => false, 
			'message' => 'Product is not available.', 
			'data' => null
		];

		if(!empty($optionid))
		{
			$options = ProductOptions::where(['Id' => $optionid, 'Status' => 1])->first();

			if(!$options) return [
				'status' => false, 
				'message' => 'Product variant is not available.', 
				'data' => null
			];
		}

		$price = new \App\Models\Price();
		$productprice = $price->getDiscountPrice($productid);

		if(!empty($optionid))
		{
			$optionprice = $options->Price;
			$optionprice = $price->getOptionPrice($productid, $optionid);
			$prodoption = $options->Title;
			$Weight = $options->Weight;
			$ShippingBox = $options->ShippingBox;
		}
		
		$productprice = $roundObj->roundDecimal($productprice + $optionprice);
        
		if(auth()->check())
		{
			$userId = auth()->id();

			$isProductAdded = HWCModel\CartDetail::where([
				'user_id' => $userId,
				'prod_id' => $productid,
				'prod_option_id' => $optionid
			])->first();

			if($isProductAdded){
				$isProductAdded->prod_quantity += $qty;
				$isProductAdded->save();
			}else{
				HWCModel\CartDetail::create([
					'user_id' => $userId,
					'prod_id' => $productid,
					'prod_quantity' => $qty,
					// 'prod_unit_price' => $productprice, 
					// 'prod_code' => $product->Code, 
					// 'Weight' => $product->Weight,
					'prod_option_id' => $optionid
				]);
			}

			$cartCount = HWCModel\CartDetail::where('user_id', auth()->id())->count();

		}else{

			if($request->session()->has('cartdata'))
			{
				$cartItems = session()->get('cartdata',[]);

				// Find the product/variant
				$isProductExistsInCart = array_filter($cartItems, fn($r) => 
					($r['productId'] == $productid && $r['option_id'] == $optionid));

				// If already available in cart
				if($isProductExistsInCart)
				{
					$actualIndex = array_keys($isProductExistsInCart)[0];

					$newQty = $cartItems[$actualIndex]['qty'] + $qty;
					// $cartItems[$actualIndex]['total'] = $newQty * $productprice;
					$cartItems[$actualIndex]['qty'] = $newQty;
					// $cartItems[$actualIndex]['weight'] = $newQty * $cartItems[$actualIndex]['weight'];

				}else{ // If new product
					array_push($cartItems,[
						'row_key' => $rowId,
						'productId' => $productid,
						'qty' => $qty,
						'option_id' => $optionid,
					]);
				}

				// foreach($cartItems as $datakey => $dataval)
				// {
				// 	if($dataval['productId'] == $productid)
				// 	{
				// 		if(!empty($optionid))
				// 		{
				// 			if($optionid == $dataval['option_id']) {
				// 				// if($qty >= $cartItems[$datakey]['qty']) {
				// 				$newQty = $cartItems[$datakey]['qty'] + $qty;
				// 				$cartItems[$datakey]['total'] = $newQty * $productprice;
				// 				$cartItems[$datakey]['qty'] = $newQty;
				// 				$cartItems[$datakey]['weight'] = $newQty * $cartItems[$datakey]['weight'];
				// 				// } else {
				// 				// 	$cartItems[$datakey]['total'] = $qty * $cartItems[$datakey]['price'];
				// 				// 	$cartItems[$datakey]['qty'] = $qty;
				// 				// 	$cartItems[$datakey]['weight'] = $qty * $product->Weight;
				// 				// }
				// 			}else{ // Another new variant in same product

				// 			}
				// 		} else {
				// 			// if($qty >= $cartItems[$datakey]['qty']) {	
				// 			$newQty = $cartItems[$datakey]['qty'] + $qty;
				// 			$cartItems[$datakey]['total'] = $newQty * $productprice;
				// 			$cartItems[$datakey]['qty'] = $newQty;
				// 			$cartItems[$datakey]['weight'] = $newQty * $cartItems[$datakey]['weight'];
				// 			// } else {
				// 			// 	$cartItems[$datakey]['total'] = $qty * $cartItems[$datakey]['price'];
				// 			// 	$cartItems[$datakey]['qty'] = $qty;
				// 			// 	$cartItems[$datakey]['weight'] = $qty * $product->Weight;
				// 			// }
				// 		}
				// 	}
				// }

				$cartdata = $cartItems;
			}else{
				$cartdata[] = [
					'row_key' => $rowId,
					'productId' => $productid,
					'qty' => $qty,
					'option_id' => $optionid
				];
			}

			session()->put('cartdata', $cartdata);
			$cartCount = count($cartdata);
		}
		
		return response()->json([
			'status' => true,
			'message' => 'Successfully item has been added in the cart.',
			'data' => [
				'cart_items' => $cartCount
			]
		]);
	}

    public function addtocartOLD(Request $request)
    {
        $roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
        $productid = $request->prodid;
        $optionid = $request->optionid;

        $optionprice = 0;
        $qty = 1;
        if (isset($request->qty)) {
            $qty = $request->qty;
        }

        $cart = $cartdata = [];
        $cartcount = 1;
        $exist = 0;
        $prodoption = '';
        $sesid = Session::get('_token');
        $product = Product::where('Id', '=', $productid)->first();
        if ($product) {
            if (Session::has('cartdata')) {
                $cartdata = Session::get('cartdata');
                $cartcount = count($cartdata[$sesid]) + 1;
                if (!empty($cartdata)) {
                    foreach ($cartdata as $key => $val) {
                        if (is_array($val)) {
                            foreach ($val as $datakey => $dataval) {
                                if ($dataval['productId'] == $productid) {
                                    if ($optionid > 0) {
                                        if ($optionid == $dataval['option_id']) {
                                            $exist = 1;
                                            if ($qty >= $cartdata[$key][$datakey]['qty']) {
                                                $cartdata[$key][$datakey]['total'] = ($cartdata[$key][$datakey]['qty'] + $qty) * $cartdata[$key][$datakey]['price'];
                                                $cartdata[$key][$datakey]['qty'] = $cartdata[$key][$datakey]['qty'] + $qty;
                                                $cartdata[$key][$datakey]['weight'] = ($cartdata[$key][$datakey]['qty'] + $qty) * $cartdata[$key][$datakey]['weight'];
                                            } else {
                                                $cartdata[$key][$datakey]['total'] = $qty * $cartdata[$key][$datakey]['price'];
                                                $cartdata[$key][$datakey]['qty'] = $qty;
                                                $cartdata[$key][$datakey]['weight'] = $qty * $product->Weight;
                                            }
                                        }
                                    } else {
                                        $exist = 1;
                                        if ($qty >= $cartdata[$key][$datakey]['qty']) {
                                            $cartdata[$key][$datakey]['total'] = ($cartdata[$key][$datakey]['qty'] + $qty) * $cartdata[$key][$datakey]['price'];
                                            $cartdata[$key][$datakey]['qty'] = $cartdata[$key][$datakey]['qty'] + $qty;
                                            $cartdata[$key][$datakey]['weight'] = ($cartdata[$key][$datakey]['qty'] + $qty) * $cartdata[$key][$datakey]['weight'];
                                        } else {
                                            $cartdata[$key][$datakey]['total'] = $qty * $cartdata[$key][$datakey]['price'];
                                            $cartdata[$key][$datakey]['qty'] = $qty;
                                            $cartdata[$key][$datakey]['weight'] = $qty * $product->Weight;
                                        }
                                    }

                                    if (auth()->check()) {
                                        DB::table('cart_details')->where('user_id', '=', auth()->id())->where('row_key', '=', $datakey)->where('prod_id', '=', $productid)->update(array('prod_quantity' => $qty));
                                    } else {
                                        DB::table('cart_details')->where('user_token', '=', $sesid)->where('row_key', '=', $datakey)->where('prod_id', '=', $productid)->update(array('prod_quantity' => $qty));
                                    }
                                }
                            }
                        }
                    }
                }
            }
            if ($exist == 0) {
                $ses_productid = $productid;
                $ses_productname = $product->EnName;
                $ses_qty = $qty;
                $price = new \App\Models\Price();
                //$productprice = $price->getPrice($productid);
                $productprice =  $price->getDiscountPrice($productid);
                if ($optionid > 0) {
                    $options = ProductOptions::where('Id', '=', $optionid)->first();
                    $optionprice = $options->Price;
                    $optionprice = $price->getOptionPrice($productid, $optionid);
                    $prodoption = $options->Title;
                    $Weight = $options->Weight;
                    $ShippingBox = $options->ShippingBox;
                } else {
                    $Weight = $product->Weight;
                    $ShippingBox = $product->ShippingBox;
                }

                $productprice = $roundObj->roundDecimal($productprice + $optionprice);

                $ses_productprice = $productprice;
                $ses_total = $qty * $productprice;
                $cart['productId'] = $ses_productid;
                $cart['productName'] = $ses_productname;
                $cart['qty'] = $ses_qty;
                $cart['price'] = $ses_productprice;
                $cart['total'] = $ses_total;
                $cart['image'] = $product->Image;
                $cart['productoption'] = $prodoption;
                $cart['option_id'] = $optionid;
                $cart['weight'] = $Weight;
                $cart['productWeight'] = $Weight;
                $cart['productcode'] = $product->Code;
                $cart['color'] = $product->Color;
                $cart['size'] = $product->Size;
                $cart['shippingbox'] = $ShippingBox;
                $cartdata[$sesid][$cartcount] = $cart;

                if (auth()->check()) {
                    DB::table('cart_details')->insert(array('user_id' => auth()->id(), 'user_token' => Session::get('_token'), 'prod_id' => $productid, 'prod_name' => $ses_productname, 'prod_option' => $prodoption, 'prod_quantity' => $ses_qty, 'prod_unit_price' => $ses_productprice, 'prod_code' => $product->Code, 'Weight' => $product->Weight, 'row_key' => $cartcount, 'prod_option_id' => $optionid));
                } else {
                    DB::table('cart_details')->insert(array('user_token' => Session::get('_token'), 'prod_id' => $productid, 'prod_name' => $ses_productname, 'prod_option' => $prodoption, 'prod_quantity' => $ses_qty, 'prod_unit_price' => $ses_productprice, 'prod_code' => $product->Code, 'Weight' => $product->Weight, 'row_key' => $cartcount, 'prod_option_id' => $optionid));
                }
            }
            Session::put('cartdata', $cartdata);
            echo count($cartdata[$sesid]);
        } else {
            echo '0';
        }
    }

    public function removeCartItem(Request $request, $key, $productid)
	{
		$user = $request->user();
		if($user)
		{
			HWCModel\CartDetail::where(['detail_id' => $key, 'user_id' => $user->cust_id])->delete();
		} else {
			if(!session()->has('cartdata')) return redirect()->back()->with('failure', __('messages.product_not_available'));
			$cartdata = session()->get('cartdata',[]);
			$updatedCartData = array_values(array_filter($cartdata, fn($r) => $r['row_key']!=$key));

			if(empty($updatedCartData)){
				session()->forget('cartdata');
			}else{
				session()->put('cartdata',$updatedCartData);
			}
		}

		$productName = HWCModel\Product::where('Id', $productid)->value('EnName');
		return redirect('cart')->with('success', '"'.$productName.'" successfully removed from your shopping cart!');
	}

    public function addtocartstatus(Request $request)
    {
        $redirecturl = $request->returnurl;
        $productid = $request->pid;
        $status = $request->status;
        $product = Product::where('Id', '=', $productid)->select('EnName')->first();
        if ($status == 'success') {
            return redirect($redirecturl)->with('success', '"' . $product->EnName . '" successfully added in your shopping cart!');
        } elseif ($status == 'notavailable') {
            return redirect($redirecturl)->with('message', 'Required quantity not available for this item!');
        } else {
            return redirect($redirecturl)->with('message', 'Something went wrong while add product in your shopping cart!');
        }
    }

    public function clearcart()
    {
        session()->forget(['cartdata', 'discount', 'discounttext', 'couponcode', 'discounttype', 'old_order_id']);
        if(auth()->check()) HWCModel\CartDetail::where('user_id', auth()->id())->delete();
        return redirect('cart');
    }

    public function updatecart(Request $request)
    {
        $qtyfield = $itemqty = '';
        $product = [];
        $cartitems = $request->cartitems;
        $sesid = Session::get('_token');
        if (Session::has('cartdata')) {
            $cartdata = Session::get('cartdata');
            $cartcount = count($cartdata) + 1;
            $ci = 0;
            if (!empty($cartdata)) {
                foreach ($cartdata as $key => $val) {
                    if (is_array($val)) {
                        foreach ($val as $datakey => $dataval) {
                            if (in_array($dataval['productId'], $cartitems)) {
                                $productid = $cartitems[$ci];
                                $product = Product::where('Id', '=', $productid)->select('Weight')->first();
                                $qtyfield = 'qty' . $dataval['productId'];
                                $itemqty = $request->{$qtyfield};
                                if ($cartdata[$key][$datakey]['qty'] != $itemqty) {
                                    $cartdata[$key][$datakey]['total'] = $itemqty * $cartdata[$key][$datakey]['price'];
                                    $cartdata[$key][$datakey]['qty'] = $itemqty;
                                    $cartdata[$key][$datakey]['weight'] = $itemqty * $product->Weight;

                                    //DB::table('cart_details')->where('user_token', '=', $sesid)->where('row_key', '=', $datakey)->update(array('prod_quantity' => $itemqty));
                                }
                            }
                            ++$ci;
                        }
                    }
                }
            }
        }
        Session::put('cartdata', $cartdata);
        return redirect('/cart')->with('success', 'Your shopping cart successfully updated!');
    }

    public function updateCartQty(Request $request)
	{	
		$qtyfield = $country = '';
		$product = [];
		$prodid = $request->prodid;
		$qty = $request->qty;
		$optionid = $request->filled('optionid') ? $request->optionid : null;
		$rowid = $request->rowid;
		$itemtotal = 0;
		$product = HWCModel\Product::find($prodid);
		$user = $request->user();

		if(!$product) return response()->json([
			'status' => false,
			'message' => __('messages.product_not_available'),
			'data' => null
		]);

		if(auth()->check())
		{
			$userCartItem = HWCModel\CartDetail::where(['detail_id' => $rowid, 'user_id' => $user->cust_id, 
				'prod_id' => $prodid, 'prod_option_id' => $optionid])->first();

			if(!$userCartItem) return response()->json([
				'status' => false,
				'message' => __('messages.product_not_available'),
				'data' => null
			]);

			$userCartItem->prod_quantity = $qty;
			$userCartItem->save();

		}else if(session()->has('cartdata'))
		{
			$cartdata = session()->get('cartdata',[]);

			$cartItem = array_filter($cartdata, fn($r) => (
				($r['row_key'] == $rowid) && ($r['productId'] == $prodid)
			));

			if(empty($cartItem)) return response()->json([
				'status' => false,
				'message' => __('messages.product_not_available'),
				'data' => null
			]);

			$key = key($cartItem);

			$itemqty = $qty;
			$itemtotal = number_format(($itemqty * $cartdata[$key]['price']) ,2);

			if($optionid > 0)
			{
				$options = ProductOptions::where('Id', $optionid)->first();
				if($cartdata[$key]['qty'] != $itemqty) {									
					// $cartdata[$key]['total'] = $itemqty * $cartdata[$key]['price'];
					$cartdata[$key]['qty'] = $itemqty;
					// $cartdata[$key]['weight'] = $itemqty * $options->Weight;
				}
			} else {									
				if($cartdata[$key]['qty'] != $itemqty) {									
					// $cartdata[$key]['total'] = $itemqty * $cartdata[$key]['price'];
					$cartdata[$key]['qty'] = $itemqty;
					// $cartdata[$key]['weight'] = $itemqty * $product->Weight;
				}
			}
			session()->put('cartdata', $cartdata);
		}

		$cartItems = $this->cartServices->cartItems();

		$actualItem = array_values(array_filter($cartItems['cartItems'], fn($r) => (
			($r['row_key'] == $rowid) && ($r['productId'] == $prodid)
		)));

		$itemtotal = !empty($actualItem) ? number_format(($qty * $actualItem[0]['price']), 2) : 0;

		$subtotal = $cartItems['subTotal'];
		$grandtotal = $cartItems['grandTotal'];
		$gst = $cartItems['taxDetails']['taxTotal'];
		$discount = $cartItems['discountDetails']['discountTotal'];

		// $cart = new Cart();
		// $subtotal = $cart->getSubTotal();
		// $taxes = $cart->getGST($subtotal, $country);
		// $gst = $taxes;
		// if($country != '') {
		// 	$taxvals = @explode("|", $taxes);
		// 	$gst = $taxvals[1];
		// }

		$discounttype = $disamount = 0;
		if(session()->has('couponcode')) {
			$discounttype = session()->get('discounttype');
			$disamount = session()->get('discount');
		}
		// $discount = $cart->getDiscount($subtotal, $gst, 0, 0, $discounttype, $disamount);			
		// $grandtotal = $cart->getGrandTotal($subtotal, $gst, 0, 0, $discount);

		return response()->json([
			'status' => true,
			'message' => null,
			'data' => [
				'values' => $itemtotal.'|'.$subtotal.'|'.$gst.'|'.$grandtotal.'|'.$discount
			]
		]);
	}

    public function updatecartqty_OLD(Request $request)
    {

        $qtyfield = $itemqty = '';
        $product = [];
        $prodid = $request->prodid;
        $qty = $request->qty;
        $optionid = $request->optionid;
        $itemtotal = 0;
        $sesid = Session::get('_token');
        if (Session::has('cartdata')) {
            $cartdata = Session::get('cartdata');
            $cartcount = count($cartdata) + 1;
            $ci = 0;
            if (!empty($cartdata)) {
                foreach ($cartdata as $key => $val) {
                    if (is_array($val)) {
                        foreach ($val as $datakey => $dataval) {
                            if ($dataval['productId'] == $prodid) {
                                $product = Product::where('Id', '=', $prodid)->select('Weight')->first();
                                $itemqty = $qty;
                                if ($optionid > 0) {
                                    if ($dataval['option_id'] == $optionid) {
                                        $options = ProductOptions::where('Id', '=', $optionid)->first();
                                        if ($cartdata[$key][$datakey]['qty'] != $itemqty) {
                                            $cartdata[$key][$datakey]['total'] = $itemqty * $cartdata[$key][$datakey]['price'];
                                            $itemtotal = number_format(($itemqty * $cartdata[$key][$datakey]['price']), 2);
                                            $cartdata[$key][$datakey]['qty'] = $itemqty;
                                            $cartdata[$key][$datakey]['weight'] = $itemqty * $options->Weight;
                                        } else {
                                            $itemtotal = number_format(($itemqty * $cartdata[$key][$datakey]['price']), 2);
                                        }
                                        if (auth()->check()) {
                                            DB::table('cart_details')->where('user_id', '=', auth()->id())->where('prod_id', '=', $prodid)->where('prod_option_id', $optionid)->update(array('prod_quantity' => $itemqty));
                                        } else {
                                            DB::table('cart_details')->where('user_token', '=', $sesid)->where('prod_id', '=', $prodid)->where('prod_option_id', $optionid)->update(array('prod_quantity' => $itemqty));
                                        }
                                    }
                                } else {
                                    if ($cartdata[$key][$datakey]['qty'] != $itemqty) {
                                        $cartdata[$key][$datakey]['total'] = $itemqty * $cartdata[$key][$datakey]['price'];
                                        $itemtotal = number_format(($itemqty * $cartdata[$key][$datakey]['price']), 2);
                                        $cartdata[$key][$datakey]['qty'] = $itemqty;
                                        $cartdata[$key][$datakey]['weight'] = $itemqty * $product->Weight;
                                    } else {
                                        $itemtotal = number_format(($itemqty * $cartdata[$key][$datakey]['price']), 2);
                                    }

                                    if (auth()->check()) {
                                        DB::table('cart_details')->where('user_id', '=', auth()->id())->where('prod_id', '=', $prodid)->update(array('prod_quantity' => $itemqty));
                                    } else {
                                        DB::table('cart_details')->where('user_token', '=', $sesid)->where('prod_id', '=', $prodid)->update(array('prod_quantity' => $itemqty));
                                    }
                                }
                            }
                            ++$ci;
                        }
                    }
                }
            }
        }
        Session::put('cartdata', $cartdata);
        $cart = new Cart();
        $subtotal = $cart->getSubTotal();

        $countryid = 0;
        $country = '';
        if (auth()->check()) {
            $userid = auth()->id();
            $customer = Customer::where('cust_id', '=', $userid)->first();
            $countryid = $customer->cust_country;
            $countrydata = Country::where('countryid', '=', $countryid)->select('countrycode')->first();
            if ($countrydata) {
                $country = $countrydata->countrycode;
            }
        }
        $taxes = $cart->getGST($subtotal, $country);

        if ($country != '') {
            $taxvals = @explode("|", $taxes);
            $taxtitle = $taxvals[0];
            $gst = $taxvals[1];
        } else {
            $gst = $taxes;
        }
        $discounttype = $disamount = 0;
        if (Session::has('couponcode')) {
            $discounttype = Session::get('discounttype');
            $disamount = Session::get('discount');
        }

        if (session()->has('punchout')) $gst = 0;

        $discount = $cart->getDiscount($subtotal, $gst, 0, 0, $discounttype, $disamount);
        $grandtotal = $cart->getGrandTotal($subtotal, $gst, 0, 0, $discount);

        if (session()->has('punchout')) {
            $countryTax = Country::select('taxpercentage')->where('countrycode', 'SG')->first();
            $taxPercentage = $countryTax->taxpercentage ?? 0;
            $itemtotal = CartServices::excludeItemPriceGst($itemtotal, $taxPercentage);
            $subtotal = CartServices::excludeItemPriceGst($subtotal, $taxPercentage);
            $discount = CartServices::excludeItemPriceGst($discount, $taxPercentage);
            $grandtotal = CartServices::excludeItemPriceGst($grandtotal, $taxPercentage);
        }

        echo $itemtotal . '|' . $subtotal . '|' . $gst . '|' . $grandtotal . '|' . $discount;
    }

    public function checkout()
    {
        $user = auth()->user();
        if ($user)
        {
            if(!$user->cartDetails()->exists()) return redirect('cart');
        }else{
            session()->put('returnurl', 'checkout');
            return redirect('login');
        }

        // Details saved by an earlier visit (storeCheckout). Delivery methods follow the saved shipping country.
        $saved = Session::get('billinginfo', []);

        $cartItems = $this->cartServices->cartItems(($saved['ship_country'] ?? null) ?: null);
        $cartdata = $cartItems['cartItems'];
        $subtotal = $cartItems['subTotal'];
        $grandtotal = $cartItems['grandTotal'];
        $gst = $cartItems['taxDetails']['taxTotal'];
        $taxtitle = $cartItems['taxDetails']['taxLabel'];
        $taxLabelOnly = $cartItems['taxDetails']['taxLabelOnly'];
        $country = $countryCode = $cartItems['countryCode'];
        $countryid = $cartItems['countryId'];
        $discount = $cartItems['discountDetails']['discountTotal'];
        $discounttext = $cartItems['discountDetails']['title'];
        $freeshippingamount = $remaining = 0;
        $showfreedeliverymsg = $localfreedeliverymsg = $internationalfreedeliverymsg = '';

        $paysettings = PaymentSettings::select('free_shipping_amount', 'local_free_shipping_msg', 'international_free_shipping_msg')->first();

        if ($paysettings) {
            $freeshippingamount = $paysettings->free_shipping_amount;
            $localfreedeliverymsg = $paysettings->local_free_shipping_msg;
            $internationalfreedeliverymsg = $paysettings->international_free_shipping_msg;
        }

        if ($country != 'SG' && $country != '') {
            $zone = \App\Services\ShippingZones::forCountryId($countryid);
            if ($zone) $freeshippingamount = $zone->FreeShippingCost;
            if ($freeshippingamount > str_replace(',', '', $subtotal)) $remaining = ($freeshippingamount - str_replace(',', '', $subtotal));

            $deliverymethods = ShippingMethods::select('Id','EnName')->where('Status', '=', '1')->where('shipping_type', '=', '1')->orderBy('DisplayOrder', 'asc')->get();

            if ($remaining > 0) $showfreedeliverymsg = str_replace('{amount}', number_format($remaining, 2), $internationalfreedeliverymsg);

        } else {
            if ($freeshippingamount > str_replace(',', '', $subtotal)) $remaining = ($freeshippingamount - str_replace(',', '', $subtotal));

            $deliverymethods = ShippingMethods::select('Id','EnName')->where(['Status' => 1, 'shipping_type' => 0])
                ->where('EnName', 'NOT LIKE', ($remaining <= 0 ? '%Ninja Van Delivery%' : '%Free%'))->orderBy('DisplayOrder')->get();

            if ($remaining > 0) $showfreedeliverymsg = str_replace('{amount}', number_format($remaining, 2), $localfreedeliverymsg);
        }

        $countries = Country::select('countrycode','countryname')->where('country_status', 1)->orderBy('countryname')->get();

        [$form, $sameAddress] = $this->checkoutFormValues($user, $saved, (string) $countryCode);

        return view('frontend.cart.checkout', compact('user', 'cartdata', 'countryCode', 'subtotal', 'gst', 'grandtotal', 'deliverymethods', 'countries', 'taxLabelOnly', 'taxtitle', 'country', 'discounttext', 'discount', 'showfreedeliverymsg', 'form', 'sameAddress'));
    }

    /**
     * Starting values for the checkout form: the details saved in session('billinginfo') by an earlier
     * submit, else the customer's profile for billing (shipping starts empty).
     * "Ship To Same Address" stays ticked unless the saved shipping address differs from billing.
     *
     * @return array{0: array<string, string>, 1: bool}
     */
    private function checkoutFormValues(Customer $user, array $saved, string $defaultCountry): array
    {
        $profile = [
            'fname' => $user->cust_firstname,
            'lname' => $user->cust_lastname,
            'email' => $user->cust_email,
            'mobile' => preg_replace('/\D/', '', (string) $user->cust_phone),
            'ads1' => $user->cust_address1,
            'ads2' => $user->cust_address2,
            'city' => $user->cust_city,
            'state' => $user->cust_state,
            'zip' => $user->cust_zip,
            'country' => $defaultCountry,
        ];

        $form = ['bill_compname' => (string) ($saved['bill_compname'] ?? '')];
        $sameAddress = true;

        foreach ($profile as $field => $profileValue) {
            $form["bill_$field"] = (string) ($saved ? ($saved["bill_$field"] ?? '') : $profileValue);
            $form["ship_$field"] = (string) ($saved["ship_$field"] ?? '');

            if ($saved && $form["ship_$field"] !== $form["bill_$field"]) $sameAddress = false;
        }

        return [$form, $sameAddress];
    }

    /**
     * POST /placeorder: the checkout form. Saves the details, then redirects to GET /placeorder
     * (Post/Redirect/Get), so refreshing or going back to the payment page never re-posts the form.
     */
    public function storeCheckout(Request $request)
    {
        if (! auth()->user()->cartDetails()->exists()) return redirect('cart');

        $this->saveCheckoutDetails($request); // on failure, back to checkout with the errors

        return redirect('placeorder');
    }

    /** GET /placeorder: payment options for the details saved by storeCheckout(). */
    public function placeorder()
    {
        $user = auth()->user();
        if (! $user->cartDetails()->exists()) return redirect('cart');

        if (! Session::has('billinginfo') || ! Session::has('deliverymethod')) return redirect('checkout');

        $billinginfo = Session::get('billinginfo');
        $country = $billinginfo['ship_country'] ?: 'SG';

        // Reads deliverymethod/billinginfo from the session, so it runs after they are saved.
        $cartItems = $this->cartServices->cartItems($country);
        $tax = $cartItems['taxDetails'];

        $cartdata = $cartItems['cartItems'];
        $subtotal = $cartItems['subTotal'];
        $fuelcharges = $cartItems['fuelcharges'];
        $handlingfee = $cartItems['handlingfee'];
        $gst = $tax['taxTotal'];
        $taxtitle = $tax['taxLabel'];
        $taxLabelOnly = $tax['taxLabelOnly'];
        $deliverytype = $cartItems['deliveryDetails']['title'];
        $deliverycost = $cartItems['deliveryDetails']['deliveryTotal'];
        $packingfee = $cartItems['packingFees'];
        $discount = $cartItems['discountDetails']['discountTotal'];
        $discounttext = $cartItems['discountDetails']['title'];
        $grandtotal = $this->orderServices->roundDecimal($cartItems['grandTotal']);

        $fuelchargePercentage = $country != 'SG'
            ? (PaymentSettings::where('Id', 1)->value('fuelcharge_percentage') ?? 0)
            : 0;

        // Snapshot read by PaymentController / OrderServices when the order is created.
        SessionCart::firstOrNew(['cust_id' => $user->cust_id])->forceFill([
            'billinginfo' => json_encode($billinginfo),
            'deliverymethod' => Session::get('deliverymethod'),
            'if_unavailable' => Session::get('if_unavailable', ''),
            'delivery_instructions' => Session::get('delivery_instructions', ''),
            'fuelcharge_percentage' => $fuelchargePercentage,
            'fuelcharges' => $fuelcharges,
            'handlingfee' => $handlingfee,
            'gst' => $gst,
            'taxPercentage' => $tax['taxPercentage'],
            'taxtitle' => $taxtitle,
            'taxLabelOnly' => $taxLabelOnly,
            'deliverytype' => $deliverytype,
            'packingfee' => $packingfee,
            'deliverycost' => $deliverycost,
            'discount' => $discount,
            'discounttext' => $discounttext,
        ])->save();

        $paymentmethods = PaymentMethods::available()->select('Id', 'payment_name', 'payment_logo')->where(['type' => 1, 'status' => 1])->get();

        $oldOrderId = (int) Session::get('old_order_id', 0);
        $ordertype = ($oldOrderId > 0 ? OrderMaster::where('order_id', $oldOrderId)->value('order_type') : null) ?? 1;

        $sesid = $user->cust_id;

        return view('frontend.cart.placeorder', compact('cartdata', 'sesid', 'subtotal', 'gst', 'grandtotal', 'paymentmethods', 'taxtitle', 'deliverycost', 'deliverytype', 'packingfee', 'discounttext', 'discount', 'ordertype', 'taxLabelOnly', 'fuelcharges', 'handlingfee', 'fuelchargePercentage'));
    }

    /**
     * Validate the checkout form and store billing/shipping, delivery method and notes in the session.
     * With "Ship To Same Address" ticked, the shipping fields are copied from billing.
     */
    private function saveCheckoutDetails(Request $request): void
    {
        $sameAddress = $request->boolean('shipaddress');
        $shipRule = $sameAddress ? 'nullable' : 'required';

        $data = $request->validate([
            'deliverymethod' => 'required|integer|exists:shipping_methods,Id',
            'if_items_unavailabel' => 'required|in:1,2,3',
            'delivery_instructions' => 'nullable|string|max:2000',
            'bill_fname' => 'required|string|max:100',
            'bill_lname' => 'required|string|max:100',
            'bill_email' => 'required|email|max:150',
            'bill_mobile' => 'required|regex:/^[0-9]{6,15}$/',
            'bill_compname' => 'nullable|required_if:bill_company,1|string|max:150',
            'bill_ads1' => 'required|string|max:255',
            'bill_ads2' => 'nullable|string|max:255',
            'bill_city' => 'required|string|max:100',
            'bill_state' => 'required|string|max:100',
            'bill_zip' => ['required', $request->input('bill_country') === 'SG' ? 'regex:/^[0-9]{6}$/' : 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]{1,8}[A-Za-z0-9]$/'],
            'bill_country' => 'required|string|exists:country,countrycode',
            'ship_fname' => "$shipRule|string|max:100",
            'ship_lname' => "$shipRule|string|max:100",
            'ship_email' => "$shipRule|email|max:150",
            'ship_mobile' => "$shipRule|regex:/^[0-9]{6,15}$/",
            'ship_ads1' => "$shipRule|string|max:255",
            'ship_ads2' => 'nullable|string|max:255',
            'ship_city' => "$shipRule|string|max:100",
            'ship_state' => "$shipRule|string|max:100",
            'ship_zip' => [$shipRule, $request->input('ship_country') === 'SG' ? 'regex:/^[0-9]{6}$/' : 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]{1,8}[A-Za-z0-9]$/'],
            'ship_country' => "$shipRule|string|exists:country,countrycode",
        ]);

        $fields = ['fname', 'lname', 'email', 'mobile', 'ads1', 'ads2', 'city', 'state', 'zip', 'country'];
        $billinginfo = ['bill_compname' => trim($data['bill_compname'] ?? '')];

        foreach ($fields as $field) {
            $billinginfo["bill_$field"] = $data["bill_$field"] ?? null;
            $billinginfo["ship_$field"] = $data[($sameAddress ? 'bill_' : 'ship_') . $field] ?? null;
        }

        Session::put([
            'deliverymethod' => (int) $data['deliverymethod'],
            'billinginfo' => $billinginfo,
            'if_unavailable' => $data['if_items_unavailabel'],
            'delivery_instructions' => $data['delivery_instructions'] ?? '',
        ]);
    }

    /** Countries Atome accepts (billing country). */
    private const ATOME_COUNTRIES = ['SG', 'MY', 'HK', 'ID', 'TH', 'TW', 'VN', 'PH', 'JP', 'KR'];

    /**
     * POST /paymentform: the payment choice from the place-order page. Always redirects (to the
     * gateway, or back to GET /placeorder with an error), so there is no page to re-post.
     */
    public function paymentform(Request $request)
    {
        // The cart lives in cart_details for signed-in customers, not in session('cartdata').
        if (! $request->user()->cartDetails()->exists()) return redirect('cart');

        $billinginfo = Session::get('billinginfo');
        if (! $billinginfo || ! Session::has('deliverymethod')) return redirect('checkout');

        // available() already leaves out Hoolah (gateway removed in Phase 4).
        $paymethod = $request->filled('paymentmethod')
            ? PaymentMethods::available()->where('status', 1)->find((int) $request->paymentmethod)
            : null;

        if (! $paymethod) {
            return redirect('placeorder')->with('error', 'This payment method is not available. Please choose another.');
        }

        Session::put('paymentmethod', $paymethod->Id);

        $name = $paymethod->payment_name;
        $is = fn (string $needle, int $id) => $paymethod->Id == $id || stripos($name, $needle) !== false;

        if ($is('Debit / Credit Card', 3)) return redirect('stripe');
        if ($is('Paypal', 6)) return redirect('paypal');
        if ($is('grap', 5)) return redirect('grabpay');

        if ($is('Atome', 7)) {
            $atomeOk = in_array($billinginfo['bill_country'] ?? '', self::ATOME_COUNTRIES, true)
                && strlen($billinginfo['bill_mobile'] ?? '') >= 8;

            return $atomeOk
                ? redirect('atome')
                : redirect('placeorder')->with('error', 'Invalid Country / Phone Number');
        }

        // No gateway is wired up for this method.
        return redirect('placeorder')->with('error', 'This payment method is not available. Please choose another.');
    }



    public function submitpayment(Request $request)
    {
        $paymethodname = 'Cash On Delivery';
        $cartdata = [];
        $paymentmethod = $request->paymentmethod;
        $paymethod = PaymentMethods::where('id', '=', $paymentmethod)->first();
        if ($paymethod) {
            $paymethodname = $paymethod->payment_name;
        }

        $sesid = Session::get('_token');
        if (Session::has('cartdata')) {
            $cartdata = Session::get('cartdata');
        }

        if ($cartdata) {

            $billinginfo = Session::get('billinginfo');
            $cart = new Cart();
            $subtotal = $cart->getSubTotal();
            $gst = $cart->getGST($subtotal);
            $grandtotal = $cart->getGrandTotal($subtotal, $gst);

            $userid = auth()->id();

            $ordermaster = new OrderMaster;
            $ordermaster['user_id'] = $userid;
            $ordermaster['ship_method'] = Session::get('deliverymethod');
            $ordermaster['pay_method'] = $paymethodname;
            $ordermaster['tax_label'] = isset($cartItems['taxDetails']['taxLabel']) ? $cartItems['taxDetails']['taxLabel'] : '';
            $ordermaster['tax_percentage'] = isset($cartItems['taxDetails']['taxPercentage']) ? $cartItems['taxDetails']['taxPercentage'] : '';
            $ordermaster['tax_collected'] = $gst;
            $ordermaster['payable_amount'] = $grandtotal;
            $ordermaster['order_status'] = '1';
            $ordermaster['if_items_unavailabel'] = Session::get('if_unavailable');
            $ordermaster['delivery_instructions'] = Session::get('delivery_instructions');
            $ordermaster['bill_fname'] = $billinginfo['bill_fname'];
            $ordermaster['bill_lname'] = $billinginfo['bill_lname'];
            $ordermaster['bill_email'] = $billinginfo['bill_email'];
            $ordermaster['bill_mobile'] = $billinginfo['bill_mobile'];
            $ordermaster['bill_compname'] = $billinginfo['bill_compname'];
            $ordermaster['bill_ads1'] = $billinginfo['bill_ads1'];
            $ordermaster['bill_ads2'] = $billinginfo['bill_ads2'];
            $ordermaster['bill_city'] = $billinginfo['bill_city'];
            $ordermaster['bill_state'] = $billinginfo['bill_state'];
            $ordermaster['bill_zip'] = $billinginfo['bill_zip'];
            $ordermaster['bill_country'] = $billinginfo['bill_country'];
            $ordermaster['ship_fname'] = $billinginfo['ship_fname'];
            $ordermaster['ship_lname'] = $billinginfo['ship_lname'];
            $ordermaster['ship_email'] = $billinginfo['ship_email'];
            $ordermaster['ship_mobile'] = $billinginfo['ship_mobile'];
            $ordermaster['ship_ads1'] = $billinginfo['ship_ads1'];
            $ordermaster['ship_ads2'] = $billinginfo['ship_ads2'];
            $ordermaster['ship_country'] = $billinginfo['ship_country'];
            $ordermaster['ship_city'] = $billinginfo['ship_city'];
            $ordermaster['ship_state'] = $billinginfo['ship_state'];
            $ordermaster['ship_zip'] = $billinginfo['ship_zip'];
            $ordermaster->save();

            $orderid = $ordermaster->orderid;

            foreach ($cartdata[$sesid] as $cart) {
                $orderdetails = new OrderDetails;
                $orderdetails['order_id'] = $orderid;
                $orderdetails['prod_id'] = $cart['productId'];
                $orderdetails['prod_name'] = $cart['productName'];
                $orderdetails['prod_quantity'] = $cart['qty'];
                $orderdetails['prod_unit_price'] = $cart['price'];
                $orderdetails['prod_option'] = $cart['productoption'];
                $orderdetails['Weight'] = $cart['weight'];
                $orderdetails['prod_code'] = $cart['productcode'];
                $orderdetails->save();
            }

            Customer::where('cust_id', '=', $userid)->update(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_address1' => $billinginfo['bill_ads1'], 'cust_address2' => $billinginfo['bill_ads2'], 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $billinginfo['bill_country'], 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile']));

            Session::forget('cartdata');

            if (stripos($paymethodname, 'paypal') !== false) {
            } elseif (stripos($paymethodname, 'stripe') !== false) {
            } else {
                return redirect('/success');
            }
        } else {
            return redirect('/');
        }
    }

    public function getdeliverymethods(Request $request)
    {
        $deliverymethods = '';
        $deliverytypes = $deliverymethodarr = [];
        $countrycode = $request->country;
        $subtotal = $request->subtotal;
        $countryid = 0;
        $freeshippingamount = $remaining = 0;
        $showfreedeliverymsg = $localfreedeliverymsg = $internationalfreedeliverymsg = '';

        $paysettings = PaymentSettings::select('free_shipping_amount', 'local_free_shipping_msg', 'international_free_shipping_msg')->first();

        if ($paysettings) {
            $freeshippingamount = $paysettings->free_shipping_amount;
            $localfreedeliverymsg = $paysettings->local_free_shipping_msg;
            $internationalfreedeliverymsg = $paysettings->international_free_shipping_msg;
        }

        $countrydata = Country::where('countrycode', '=', $countrycode)->select('countryid')->first();
        if ($countrydata) {
            $countryid = $countrydata->countryid;
        }

        if ($countrycode != 'SG' && $countrycode != '') {
            $zone = \App\Services\ShippingZones::forCountryId($countryid);
            if ($zone) {
                $freeshippingamount = $zone->FreeShippingCost;
            }
            if ($freeshippingamount > str_replace(',', '', $subtotal)) {
                $remaining = ($freeshippingamount - str_replace(',', '', $subtotal));
            }

            $deliverytypes = ShippingMethods::where('shipping_type', '=', '1')->where('Status', '=', '1')->orderBy('DisplayOrder', 'asc')->get();

            if ($remaining > 0) {
                $showfreedeliverymsg = str_replace('{amount}', $remaining, $internationalfreedeliverymsg);
            }
        } else {
            if ($freeshippingamount > str_replace(',', '', $subtotal)) {
                $remaining = ($freeshippingamount - str_replace(',', '', $subtotal));
            }
            if ($remaining <= 0) {
                $deliverytypes = ShippingMethods::where('shipping_type', '=', '0')->where('Status', '=', '1')->where('EnName', 'NOT LIKE', '%Ninja Van Delivery%')->orderBy('DisplayOrder', 'asc')->get();
            } else {
                $deliverytypes = ShippingMethods::where('Status', '=', '1')->where('shipping_type', '=', '0')->where('EnName', 'NOT LIKE', '%Free%')->orderBy('DisplayOrder', 'asc')->get();
                $showfreedeliverymsg = str_replace('{amount}', $remaining, $localfreedeliverymsg);
            }
        }


        /*if($countrycode == 'SG') {
			$deliverytypes = ShippingMethods::where('shipping_type', '=', '0')->where('Status', '=', '1')->orderBy('EnName', 'desc')->get();
		} else {
			$deliverytypes = ShippingMethods::where('shipping_type', '=', '1')->where('Status', '=', '1')->get();
		}*/
        if ($deliverytypes) {
            foreach ($deliverytypes as $deliverytype) {
                $deliverymethodarr[] = $deliverytype->Id . '||' . $deliverytype->EnName;
            }
        }
        if (!empty($deliverymethodarr)) {
            $deliverymethods = @implode('|#|', $deliverymethodarr);
        }
        echo $deliverymethods . '|-|' . $showfreedeliverymsg;
    }

    public function makepayment($orderid)
    {
        $orders = OrderMaster::where('order_id', '=', $orderid)->first();
        $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();
        $paymentmethods = PaymentMethods::available()->where('status', '=', '1')->get();

        $cart = $cartdata = [];
        $cartcount = 1;
        $optionprice = 0;
        $prodoption = '';
        $sesid = Session::get('_token');

        Session::put('old_order_id', $orderid);

        if ($orders) {
            Session::put('deliverymethod', $orders->ship_method);
            Session::put('if_unavailable', $orders->if_items_unavailabel);
            Session::put('delivery_instructions', $orders->delivery_instructions);
        }

        if ($orderdetails) {
            foreach ($orderdetails as $orderdetail) {
                $product = Product::where('Id', '=', $orderdetail->prod_id)->first();

                if ($product->Quantity > 0) {
                    $ses_productid = $orderdetail->prod_id;
                    $productid = $orderdetail->prod_id;
                    $ses_productname = $product->EnName;
                    $ses_qty = $orderdetail->prod_quantity;
                    $prodoption = $orderdetail->prod_option;
                    //$optionid = $orderdetail->prod_option;
                    $optionid = '';
                    //$price = new \App\Models\Price();
                    //$productprice = $price->getPrice($orderdetail->prod_id);

                    $options = ProductOptions::where('Prod', '=', $productid)->where('Title', '=', $prodoption)->first();
                    if ($options) {
                        $optionid = $options->Id;
                    }
                    $productprice = $orderdetail->prod_unit_price;
                    //echo $orders->order_type;
                    //exit;
                    /*if($orders->order_type == 1) {
					
						$price = new \App\Models\Price();					
						$productprice =  $price->getDiscountPrice($productid);
						if($optionid > 0) {
							$options = ProductOptions::where('Id', '=', $optionid)->first();
							$optionprice = $options->Price;
							$optionprice = $price->getOptionPrice($productid, $optionid);
							$prodoption = $options->Title;
						}
						
						$productprice = $productprice + $optionprice;
						
					} else {
						$productprice = $orderdetail->prod_unit_price;
					}*/

                    /*if($optionid > 0) {
						$options = ProductOptions::where('Id', '=', $optionid)->first();
						$optionprice = $options->Price;
						$prodoption = $options->Title;
					}*/

                    //$productprice = $productprice + $optionprice;

                    $ses_productprice = $productprice;
                    $ses_total = $ses_qty * $productprice;
                    $cart['productId'] = $ses_productid;
                    $cart['productName'] = $ses_productname;
                    $cart['qty'] = $ses_qty;
                    $cart['price'] = $ses_productprice;
                    $cart['total'] = $ses_total;
                    $cart['image'] = $product->Image;
                    $cart['productoption'] = $prodoption;
                    $cart['option_id'] = $optionid;
                    $cart['weight'] = $product->Weight;
                    $cart['productWeight'] = $product->Weight;
                    $cart['productcode'] = $product->Code;
                    $cart['color'] = $product->Color;
                    $cart['size'] = $product->Size;
                    $cart['shippingbox'] = $product->ShippingBox;
                    $cartdata[$sesid][$cartcount] = $cart;
                    ++$cartcount;
                }
            }
            Session::put('cartdata', $cartdata);
        }

        return redirect('/cart');
    }

    /**
     * POST /quotation ("Convert to Quotation" on the place-order page): saves the cart as a
     * quotation (order_type 2), emails it to the customer, empties the cart and shows the invoice.
     */
    public function quotation(Request $request)
    {
        $user = $request->user();
        if (! $user->cartDetails()->exists()) return redirect('cart');

        $billinginfo = Session::get('billinginfo');
        if (! $billinginfo || ! Session::has('deliverymethod')) return redirect('checkout');

        // Only a fresh cart can become a quotation, not the re-payment of an existing order.
        $oldOrderId = (int) Session::get('old_order_id', 0);
        if ($oldOrderId > 0 && OrderMaster::where('order_id', $oldOrderId)->value('order_type') != 1) {
            return redirect('placeorder');
        }

        $shipCountry = $billinginfo['ship_country'] ?: 'SG';
        $cartItems = $this->cartServices->cartItems($shipCountry);
        $cartdata = $cartItems['cartItems'];
        if (empty($cartdata)) return redirect('cart'); // every item became unavailable

        $tax = $cartItems['taxDetails'];
        $totals = [
            'subtotal' => $cartItems['subTotal'],
            'taxtitle' => $tax['taxLabel'],
            'gst' => $tax['taxTotal'],
            'deliverytype' => $cartItems['deliveryDetails']['title'],
            'deliverycost' => $cartItems['deliveryDetails']['deliveryTotal'],
            'packingfee' => $cartItems['packingFees'],
            'fuelcharges' => $cartItems['fuelcharges'] ?? 0,
            'handlingfee' => $cartItems['handlingfee'] ?? 0,
            'discount' => $cartItems['discountDetails']['discountTotal'],
            'discounttext' => $cartItems['discountDetails']['title'],
            // Same rounded total the place-order page showed.
            'grandtotal' => $this->orderServices->roundDecimal($cartItems['grandTotal']),
        ];

        $couponid = Session::has('couponcode')
            ? (int) Couponcode::where(['coupon_code' => Session::get('couponcode'), 'status' => 1])->value('id')
            : 0;

        $addressFields = ['fname', 'lname', 'email', 'mobile', 'ads1', 'ads2', 'city', 'state', 'zip', 'country'];
        $address = ['bill_compname' => $billinginfo['bill_compname'] ?? ''];
        foreach ($addressFields as $field) {
            $address["bill_$field"] = $billinginfo["bill_$field"] ?? null;
            $address["ship_$field"] = $billinginfo["ship_$field"] ?? null;
        }

        // Everything is saved together, or nothing is (no half-saved quotation with a full cart).
        $quotationId = DB::transaction(function () use ($user, $cartdata, $totals, $couponid, $address, $shipCountry, $tax) {
            $order = OrderMaster::create($address + [
                'user_id' => $user->cust_id,
                'order_type' => 2,
                'order_status' => 0,
                'date_entered' => now(),
                'ship_method' => Session::get('deliverymethod'),
                'pay_method' => '',
                'shipping_cost' => $totals['deliverycost'],
                'packaging_fee' => $totals['packingfee'],
                'fuelcharge_percentage' => $shipCountry != 'SG' ? (PaymentSettings::where('Id', 1)->value('fuelcharge_percentage') ?? 0) : 0,
                'fuelcharges' => $totals['fuelcharges'],
                'handlingfee' => $totals['handlingfee'],
                'tax_label' => $tax['taxLabel'],
                'tax_percentage' => $tax['taxPercentage'],
                'tax_collected' => $totals['gst'],
                'payable_amount' => $totals['grandtotal'],
                'discount_amount' => $totals['discount'],
                'discount_id' => $couponid,
                'if_items_unavailabel' => Session::get('if_unavailable', ''),
                'delivery_instructions' => Session::get('delivery_instructions', ''),
            ]);

            OrderDetails::insert(array_map(fn (array $cart) => [
                'order_id' => $order->id,
                'prod_id' => $cart['productId'],
                'prod_name' => $cart['productName'],
                'prod_quantity' => $cart['qty'],
                'prod_unit_price' => $cart['price'],
                'prod_option' => $cart['productoption'],
                'Weight' => $cart['weight'],
                'prod_code' => $cart['productcode'],
                'created_at' => now(),
                'updated_at' => now(),
            ], array_values($cartdata)));

            if ($couponid && $totals['discount'] != 0) {
                CouponCodeUsage::insert(['coupon_id' => $couponid, 'customer_id' => $user->cust_id, 'order_id' => $order->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            // Keep the customer's profile in step with the billing details (as before).
            Customer::where('cust_id', $user->cust_id)->update([
                'cust_firstname' => $address['bill_fname'],
                'cust_lastname' => $address['bill_lname'],
                'cust_address1' => $address['bill_ads1'],
                'cust_address2' => $address['bill_ads2'],
                'cust_city' => $address['bill_city'],
                'cust_state' => $address['bill_state'],
                'cust_country' => $address['bill_country'],
                'cust_zip' => $address['bill_zip'],
                'cust_phone' => $address['bill_mobile'],
            ]);

            HWCModel\CartDetail::forCustomer($user->cust_id)->delete();

            return $order->id;
        });

        Session::forget(['cartdata', 'deliverymethod', 'if_unavailable', 'delivery_instructions', 'billinginfo',
            'paymentmethod', 'discount', 'discounttext', 'couponcode', 'discounttype']);

        // The quotation is saved; a mail problem must not turn that into an error page (or a retry duplicate).
        try {
            $this->sendQuotationEmail($quotationId, $address, $cartdata, $totals);
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect('invoice/' . $quotationId)->with('success', 'Quotation Successfully Created!');
    }

    /** Email template 10 (quotation) to the billing email. Customer-entered text is HTML-escaped. */
    private function sendQuotationEmail(int $quotationId, array $address, array $cartdata, array $totals): void
    {
        $template = EmailTemplate::where(['template_type' => 10, 'status' => 1])->first();
        $setting = Settings::where('id', 1)->first();
        if (! $template || ! $setting) return;

        $money = fn ($amount) => '$' . number_format((float) str_replace(',', '', $amount), 2);
        $row = fn (string $label, string $value) => '<tr><td colspan="2"></td><td>' . $label . '</td><td style="text-align:right;">' . $value . '</td></tr>';

        $items = '<table style="width:100%; background:#f1f1f142; padding:10px;">'
            . '<tr><th width="40%">Item</th><th width="15%" style="text-align:center;">Quantity</th><th width="25%" style="text-align:right">Price</th><th width="20%" style="text-align:right">Total</th></tr>'
            . '<tr><td colspan="4"><hr></td></tr>';
        foreach ($cartdata as $cart) {
            $name = e($cart['productName']) . ($cart['productoption'] ? ' (' . e($cart['productoption']) . ')' : '');
            $items .= '<tr><td>' . $name . '</td><td style="text-align:center;">' . (int) $cart['qty'] . '</td>'
                . '<td style="text-align:right">' . $money($cart['price']) . '</td><td style="text-align:right">' . $money($cart['total']) . '</td></tr>';
        }
        $items .= '<tr><td colspan="4"><hr></td></tr>'
            . $row('Sub Total', $money($totals['subtotal']))
            . $row(e($totals['taxtitle']), $money($totals['gst']))
            . $row('Shipping (' . e($totals['deliverytype']) . ')', $money($totals['deliverycost']))
            . $row('Packing Fee', $money($totals['packingfee']))
            . ($totals['fuelcharges'] > 0 ? $row('Fuel Surcharge', $money($totals['fuelcharges'])) : '')
            . ($totals['handlingfee'] > 0 ? $row('Handling Fee', $money($totals['handlingfee'])) : '')
            . ($totals['discount'] != 0 && $totals['discounttext'] !== '' ? $row('Discount (' . e($totals['discounttext']) . ')', $money($totals['discount'])) : '')
            . $row('<b>Grand Total</b>', '<b>' . $money($totals['grandtotal']) . '</b>')
            . '</table>';

        $addressHtml = fn (string $p) => collect([
            trim($address["{$p}_fname"] . ' ' . $address["{$p}_lname"]),
            $address["{$p}_ads1"],
            $address["{$p}_ads2"],
            $address["{$p}_city"],
            $address["{$p}_state"] . ' - ' . $address["{$p}_zip"],
            $address["{$p}_country"],
        ])->map(fn ($line) => '<p style="margin:0;">' . e($line) . '</p>')->implode('');

        $quotationNo = 'Q' . date('Ymd') . str_pad((string) $quotationId, 4, '0', STR_PAD_LEFT);
        $date = date('d-M-Y');

        $subject = strtr((string) $template->subject, ['{companyname}' => (string) $setting->company_name, '{date}' => $date]);
        $body = strtr((string) $template->content, [
            '{companyname}' => (string) $setting->company_name,
            '{companyaddress}' => nl2br(e($setting->company_address)),
            '{companyfax}' => (string) $setting->company_fax,
            '{companygstno}' => (string) $setting->GST_res_no,
            '{logo}' => '<img src="' . url('front/img/logo.png') . '">',
            '{email}' => (string) $setting->admin_email,
            '{invoiceno}' => $quotationNo,
            '{date}' => $date,
            '{orderstatus}' => 'Payment Pending',
            '{billinginfo}' => $addressHtml('bill'),
            '{shippinginfo}' => $addressHtml('ship'),
            '{deliverymethod}' => e($totals['deliverytype']),
            '{orderdetails}' => $items,
        ]);

        Mail::to($address['bill_email'])->send(new \App\Mail\TemplateMail($subject, $body));
    }

    public function old_quotation(Request $request)
    {

        $cartdata = [];
        $orderid = $deliverycost = $packingfee = $quotationid = 0;
        $taxtitle = '';
        $sesid = Session::get('_token');
        if (Session::has('cartdata')) {
            $cartdata = Session::get('cartdata');
        }

        if ($cartdata) {

            $deliverymethod = Session::get('deliverymethod');

            $billinginfo = Session::get('billinginfo');
            $cart = new Cart();
            $subtotal = $cart->getSubTotal();
            $deliverytype = $cart->getDeliveryMethod($deliverymethod);

            $country = $billinginfo['ship_country'];


            $totalweight = 0;

            $taxes = $cart->getGST($subtotal, $country);

            if ($country != '') {
                $taxvals = @explode("|", $taxes);
                $taxtitle = $taxvals[0];
                $gst = $taxvals[1];
            } else {
                $gst = $taxes;
            }

            $settings = PaymentSettings::where('Id', '=', '1')->select('min_package_fee')->first();
            if ($country != 'SG') {
                $packingfee = $settings->min_package_fee;
            }
            $boxfees = 0;

            /*foreach($cartdata as $key => $val) {						
				if(is_array($val)) {
					$x = 0;
					foreach($val as $datakey => $dataval) {
						$totalweight = $totalweight + $dataval['weight'];
						$shippingbox = $dataval['shippingbox'];	
						$quantity = $dataval['qty'];
						$deliverycost += $cart->shippingCost($country, $deliverymethod, $shippingbox, $quantity, $subtotal, $gst);
						$boxfees = $cart->getPackagingFee($country, $totalweight, $subtotal, $gst, $deliverymethod, $shippingbox, $quantity);
					}
				}
			}*/
            foreach ($cartdata as $key => $val) {
                if (is_array($val)) {
                    $x = 0;
                    $totalweight = 0;
                    foreach ($val as $datakey => $dataval) {
                        $product_weight = $dataval['weight'] * $dataval['qty'];
                        $totalweight += $dataval['weight'];
                        $shippingbox = $dataval['shippingbox'];
                        $quantity = $dataval['qty'];
                        $boxfees = $cart->getPackagingFee($country, $totalweight, $subtotal, $gst, $deliverymethod, $shippingbox, $quantity);
                    }
                    $deliverycost = $cart->shippingCost($country, $deliverymethod, $shippingbox, $quantity, $subtotal, $gst, $totalweight);
                }
            }

            $packingfee = number_format(($packingfee + $boxfees), 2);
            //Packing Cost

            $discounttype = $disamount = 0;
            $discounttext = '';
            if (Session::has('couponcode')) {
                $discounttype = Session::get('discounttype');
                $disamount = Session::get('discount');
                $discounttext = Session::get('discounttext');
            }

            $discount = $cart->getDiscount($subtotal, $gst, $deliverycost, $packingfee, $discounttype, $disamount);

            $grandtotal = $cart->getGrandTotal($subtotal, $gst, $deliverycost, $packingfee, $discount);

            $subtotal = str_replace(',', '', $subtotal);
            $deliverycost = str_replace(',', '', $deliverycost);
            $packingfee = str_replace(',', '', $packingfee);
            $gst = str_replace(',', '', $gst);
            $grandtotal = str_replace(',', '', $grandtotal);
            $discount = str_replace(',', '', $discount);

            $userid = auth()->id();

            $couponid = 0;

            if (Session::has('couponcode')) {
                $couponcode = Session::get('couponcode');
                $coupondata = Couponcode::where('coupon_code', '=', $couponcode)->where('status', '=', '1')->first();
                if ($coupondata) {
                    $couponid = $coupondata->id;
                }
            }

            $ordermaster = new OrderMaster;
            $ordermaster['user_id'] = $userid;
            $ordermaster['ship_method'] = Session::get('deliverymethod');
            $ordermaster['pay_method'] = '';
            $ordermaster['shipping_cost'] = $deliverycost;
            $ordermaster['packaging_fee'] = $packingfee;
            $ordermaster['tax_label'] = isset($cartItems['taxDetails']['taxLabel']) ? $cartItems['taxDetails']['taxLabel'] : '';
            $ordermaster['tax_percentage'] = isset($cartItems['taxDetails']['taxPercentage']) ? $cartItems['taxDetails']['taxPercentage'] : '';

            $ordermaster['tax_collected'] = $gst;
            $ordermaster['payable_amount'] = $grandtotal;
            $ordermaster['discount_amount'] = $discount;
            $ordermaster['discount_id'] = $couponid;
            $ordermaster['order_status'] = '0';
            $ordermaster['if_items_unavailabel'] = Session::get('if_unavailable');
            $ordermaster['delivery_instructions'] = Session::get('delivery_instructions');

            $ordermaster['bill_fname'] = $billinginfo['bill_fname'];
            $ordermaster['bill_lname'] = $billinginfo['bill_lname'];
            $ordermaster['bill_email'] = $billinginfo['bill_email'];
            $ordermaster['bill_mobile'] = $billinginfo['bill_mobile'];
            $ordermaster['bill_compname'] = $billinginfo['bill_compname'];
            $ordermaster['bill_ads1'] = $billinginfo['bill_ads1'];
            $ordermaster['bill_ads2'] = $billinginfo['bill_ads2'];
            $ordermaster['bill_city'] = $billinginfo['bill_city'];
            $ordermaster['bill_state'] = $billinginfo['bill_state'];
            $ordermaster['bill_zip'] = $billinginfo['bill_zip'];
            $ordermaster['bill_country'] = $billinginfo['bill_country'];
            $ordermaster['ship_fname'] = $billinginfo['ship_fname'];
            $ordermaster['ship_lname'] = $billinginfo['ship_lname'];
            $ordermaster['ship_email'] = $billinginfo['ship_email'];
            $ordermaster['ship_mobile'] = $billinginfo['ship_mobile'];
            $ordermaster['ship_ads1'] = $billinginfo['ship_ads1'];
            $ordermaster['ship_ads2'] = $billinginfo['ship_ads2'];
            $ordermaster['ship_country'] = $billinginfo['ship_country'];
            $ordermaster['ship_city'] = $billinginfo['ship_city'];
            $ordermaster['ship_state'] = $billinginfo['ship_state'];
            $ordermaster['ship_zip'] = $billinginfo['ship_zip'];
            $ordermaster['order_type'] = '2';
            $ordermaster->save();

            // The new order's id from the insert ($primaryKey is "id"), not the racy "highest order_id"
            $order = (object) ['order_id' => $ordermaster->id];
            if ($order) {
                $orderid = $order->order_id;
                $quotationid = $orderid;
            }

            $itemdetails = '<table style="width:100%; background:#f1f1f142; padding:10px;">';
            $itemdetails .= '<tr><th width="40%">Item</th><th width="15%" style="text-align:center;">Quantity</th><th width="25%" style="text-align:right">Price</th><th width="20%" style="text-align:right">Total</th></tr>';
            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            foreach ($cartdata[$sesid] as $cart) {
                $orderdetails = new OrderDetails;
                $orderdetails['order_id'] = $orderid;
                $orderdetails['prod_id'] = $cart['productId'];
                $orderdetails['prod_name'] = $cart['productName'];
                $orderdetails['prod_quantity'] = $cart['qty'];
                $orderdetails['prod_unit_price'] = $cart['price'];
                $orderdetails['prod_option'] = $cart['productoption'];
                $orderdetails['Weight'] = $cart['weight'];
                $orderdetails['prod_code'] = $cart['productcode'];
                $orderdetails->save();

                $itemdetails .= '<tr><td>' . $cart['productName'] . '</td><td style="text-align:center;">' . $cart['qty'] . '</td><td style="text-align:right">$' . number_format($cart['price'], 2) . '</td><td style="text-align:right">$' . number_format($cart['total'], 2) . '</td></tr>';
                //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            }

            $itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Sub Total</td><td style="text-align:right;">$' . number_format($subtotal, 2) . '</td></tr>';
            //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>' . $taxtitle . '</td><td style="text-align:right;">$' . number_format($gst, 2) . '</td></tr>';
            //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Shipping (' . $deliverytype . ')</td><td style="text-align:right;">$' . number_format($deliverycost, 2) . '</td></tr>';
            //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            $itemdetails .= '<tr><td colspan="2"></td><td>Packing Fee</td><td style="text-align:right;">$' . number_format($packingfee, 2) . '</td></tr>';
            //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            if ($discounttext != '' && $discount != 0) {
                $itemdetails .= '<tr><td colspan="2"></td><td>Discount(' . $discounttext . ')</td><td style="text-align:right;">$' . number_format($discount, 2) . '</td></tr>';
                //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';
            }
            $itemdetails .= '<tr><td colspan="2"></td><td><b>Grand Total</b></td><td style="text-align:right;"><b>$' . number_format($grandtotal, 2) . '</b></td></tr>';
            //$itemdetails .= '<tr><td colspan="4"><hr></td></tr>';

            $itemdetails .= '</table>';


            Customer::where('cust_id', '=', $userid)->update(array('cust_firstname' => $billinginfo['bill_fname'], 'cust_lastname' => $billinginfo['bill_lname'], 'cust_address1' => $billinginfo['bill_ads1'], 'cust_address2' => $billinginfo['bill_ads2'], 'cust_city' => $billinginfo['bill_city'], 'cust_state' => $billinginfo['bill_state'], 'cust_country' => $billinginfo['bill_country'], 'cust_zip' => $billinginfo['bill_zip'], 'cust_phone' => $billinginfo['bill_mobile']));



            $setting = Settings::where('id', '=', '1')->first();
            if ($setting) {
                $companyname = $setting->company_name;
                $adminemail = $setting->admin_email;
                $ccemail = $setting->cc_email;
            }


            $billing = '';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_fname'] . ' ' . $billinginfo['bill_lname'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_ads1'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_ads2'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_city'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_state'] . ' - ' . $billinginfo['bill_zip'] . '</p>';
            $billing .= '<p style="margin:0;">' . $billinginfo['bill_country'] . '</p>';

            $shipping = '';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_fname'] . ' ' . $billinginfo['ship_lname'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_ads1'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_ads2'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_city'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_state'] . ' - ' . $billinginfo['ship_zip'] . '</p>';
            $shipping .= '<p style="margin:0;">' . $billinginfo['ship_country'] . '</p>';

            $emailtemplate = EmailTemplate::where('template_type', '=', '10')->where('status', '=', '1')->first();
            if ($emailtemplate) {


                if (strlen($orderid) == 3) {
                    $orderid = '0' . $orderid;
                } elseif (strlen($orderid) == 2) {
                    $orderid = '00' . $orderid;
                } elseif (strlen($orderid) == 1) {
                    $orderid = '000' . $orderid;
                }
                $orderid = 'Q' . date('Ymd') . $orderid;

                $emailsubject = $emailtemplate->subject;
                $emailcontent = $emailtemplate->content;
                $logo = url('/') . '/front/img/logo.png';
                $logo = '<img src="' . $logo . '">';
                $emailsubject = str_replace('{companyname}', $setting->company_name, $emailsubject);
                $emailsubject = str_replace('{date}', date("d-M-Y"), $emailsubject);
                $emailcontent = str_replace('{companyname}', $setting->company_name, $emailcontent);
                $emailcontent = str_replace('{companyaddress}', nl2br($setting->company_address), $emailcontent);
                $emailcontent = str_replace('{companyfax}', $setting->company_fax, $emailcontent);
                $emailcontent = str_replace('{companygstno}', $setting->GST_res_no, $emailcontent);
                $emailcontent = str_replace('{logo}', $logo, $emailcontent);
                $emailcontent = str_replace('{email}', $adminemail, $emailcontent);
                $emailcontent = str_replace('{invoiceno}', $orderid, $emailcontent);
                $emailcontent = str_replace('{date}', date("d-M-Y"), $emailcontent);
                $emailcontent = str_replace('{orderstatus}', 'Payment Pending', $emailcontent);
                $emailcontent = str_replace('{billinginfo}', $billing, $emailcontent);
                $emailcontent = str_replace('{shippinginfo}', $shipping, $emailcontent);
                $emailcontent = str_replace('{deliverymethod}', $deliverytype, $emailcontent);
                $emailcontent = str_replace('{orderdetails}', $itemdetails, $emailcontent);

                $custemail = $billinginfo['bill_email'];

                $headers = 'From: ' . $setting->company_name . ' ' . $setting->admin_email . '' . "\r\n";
                $headers .= 'Reply-To: ' . $setting->admin_email . "\r\n";
                $headers .= 'X-Mailer: PHP/' . phpversion();
                $headers .= "MIME-Version: 1.0\r\n";
                $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";

                #@mail($custemail, $emailsubject, $emailcontent, $headers);
                Mail::to($custemail)->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));

                //@mail($setting->admin_email, $emailsubject, $emailcontent, $headers);
            }

            if ($discounttext != '' && $discount != 0) {
                CouponCodeUsage::insert(array('coupon_id' => $couponid, 'customer_id' => $userid, 'order_id' => $quotationid));
            }

            DB::table('cart_details')->where('user_id', '=', $userid)->delete();

            Session::forget('cartdata');
            Session::forget('deliverymethod');
            Session::forget('if_unavailable');
            Session::forget('delivery_instructions');

            Session::forget('billinginfo');
            Session::forget('paymentmethod');
            Session::forget('discount');
            Session::forget('discounttext');
            Session::forget('couponcode');
            Session::forget('discounttype');

            return redirect('/invoice/' . $quotationid)->with('success', 'Quotation Successfully Created!');
        } else {
            return redirect('/');
        }
    }

    /** GET /invoice/{orderid}: an order or quotation of the signed-in customer. */
    public function invoice($orderid)
    {
        // Only the customer's own orders; a missing or someone else's order is a 404 (not a 500).
        $orders = OrderMaster::where('order_id', (int) $orderid)->where('user_id', auth()->id())->first();

        if (! $orders) {
            $staticpage = PageContent::where('UniqueKey', 'page-not-found')->first();
            $bannerads = Bannerads::where(['ban_status' => 1, 'PageId' => 'page-not-found'])->orderBy('display_order')->get();
            return response()->view('frontend.staticpages', compact('staticpage', 'bannerads'), 404);
        }

        $orderdetails = OrderDetails::where('order_id', $orders->order_id)->get();
        $settings = Settings::where('Id', 1)->first();
        $bannerads = Bannerads::where(['PageId' => 'invoice', 'ban_status' => 1])->orderBy('display_order')->get();

        $countryNames = Country::whereIn('countrycode', array_filter([$orders->ship_country, $orders->bill_country]))
            ->pluck('countryname', 'countrycode');
        $shipCountryName = $countryNames[$orders->ship_country] ?? $orders->ship_country;
        $billCountryName = $countryNames[$orders->bill_country] ?? $orders->bill_country;

        $deliveryMethod = (string) ShippingMethods::where('Id', $orders->ship_method)->value('EnName');

        // Same number as the emails: Ymd of the order date + id padded to 4; quotations start with "Q".
        $isQuotation = $orders->order_type == 2;
        $orderNumber = ($isQuotation ? 'Q' : '') . $this->orderServices->manipulateOrderNumber($orders->order_id, $orders->created_at);

        return view('frontend.cart.invoice', compact('orders', 'orderdetails', 'settings', 'bannerads',
            'shipCountryName', 'billCountryName', 'deliveryMethod', 'isQuotation', 'orderNumber'));
    }

    public function applycouponcode(Request $request)
    {
        $customer = $request->customer;
        $couponcode = $request->couponcode;
        $cartitemsarr = [];
        $usage = 0;
        $countryid = $allowapply = 0;
        $chkcategory = $chkbrand = 1;
        $country = $response = '';
        $cartitems = $request->cartitems;
        if ($cartitems) {
            $cartitemsarr = @explode('|', $cartitems);
        }

        $cust = Customer::where('cust_id', '=', $customer)->first();

        $coupondata = Couponcode::where('coupon_code', '=', $couponcode)->where('status', '=', '1')->first();
        if (!empty($coupondata)) {
            $date = date('Y-m-d');

            if (strtotime($coupondata->validity) >= strtotime($date)) {

                if ($cartitemsarr) {
                    if ($coupondata->category_id > 0) {
                        foreach ($cartitemsarr as $cartitem) {
                            $chkproduct = Product::where('Id', '=', $cartitem)->where('Types', '=', $coupondata->category_id)->where('ProdStatus', '=', '1')->first();
                            if (!$chkproduct) {
                                $chkcategory = 0;
                                break;
                            }
                        }
                    }
                    if ($coupondata->brand_id > 0) {
                        foreach ($cartitemsarr as $cartitem) {
                            $chkproduct = Product::where('Id', '=', $cartitem)->where('Brand', '=', $coupondata->brand_id)->where('ProdStatus', '=', '1')->first();
                            if (!$chkproduct) {
                                $chkbrand = 0;
                                break;
                            }
                        }
                    }

                    if ($coupondata->customer_id > 0) {
                        if ($customer == $coupondata->customer_id) {
                            if ($coupondata->customer_type == 1) {
                                $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customer)->count();
                            } elseif ($coupondata->customer_type == 2) {
                                $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
                            }
                            if ($coupondata->nooftimes > $usage) {
                                $allowapply = 1;
                            } else {
                                $response = 'Coupon Code Usage Limit Exceeded!';
                            }
                        } else {
                            $allowapply = 0;
                            $response = 'Invalid Coupon Code!';
                        }
                    } else {
                        if ($coupondata->customer_type == 3) {
                            if ($cust->group_admin == 1) {
                                $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customer)->count();
                                if ($coupondata->nooftimes > $usage) {
                                    $allowapply = 1;
                                } else {
                                    $response = 'Coupon Code Usage Limit Exceeded!';
                                }
                            } else {
                                $allowapply = 0;
                            }
                        } else {
                            if ($coupondata->customer_type == 1) {
                                $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customer)->count();
                            } elseif ($coupondata->customer_type == 2) {
                                $usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
                            }
                            if ($coupondata->nooftimes > $usage) {
                                $allowapply = 1;
                            } else {
                                $response = 'Coupon Code Usage Limit Exceeded!';
                            }
                        }
                    }
                }

                /*if($coupondata->customer_type == 1) {
					$usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->where('customer_id', '=', $customer)->count();
				} elseif($coupondata->customer_type == 2) {
					$usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
				} elseif($coupondata->customer_type == 3) {
					if($cust->group_admin == 1) {
						$usage = CouponCodeUsage::where('coupon_id', '=', $coupondata->id)->count();
					}
				}
				
				if($coupondata->customer_id > 0 && $customer == $coupondata->customer_id) {					
					if($coupondata->nooftimes > $usage) {
						$allowapply = 1;
					} else {
						if($coupondata->customer_type == 3 && $coupondata->nooftimes > $usage) {
							$allowapply = 1;
						} else {					
							$response = 'Coupon Code Usage Limit Exceeded!';
						}
					}
				} elseif($coupondata->customer_id == 0) {
					if($coupondata->nooftimes > $usage) {
						$allowapply = 1;
					} else {
						$response = 'Invalid Coupon Code!';
					}
				}*/
            } else {
                $response = 'Coupon Code Expired!';
            }
        } else {
            $response = 'Invalid Coupon Code!';
        }

        if ($allowapply == 1 && $chkbrand == 1 && $chkcategory == 1) {
            $cart = new Cart();
            $subtotal = $cart->getSubTotal();

            $countryid = $cust->cust_country;
            $countrydata = Country::where('countryid', '=', $countryid)->select('countrycode')->first();
            if ($countrydata) {
                $country = $countrydata->countrycode;
            }
            if (Session::has('billinginfo')) {
                $billinginfo = Session::get('billinginfo');
                $country = $billinginfo['ship_country'] ?? 'SG';
            }

            $discounttext = '';
            if ($coupondata->discount_type == 1) {
                $discounttext = $coupondata->discount . '%';
            } else {
                $discounttext = '$' . $coupondata->discount;
            }

            Session::put('discounttext', $discounttext);
            Session::put('discount', $coupondata->discount);
            Session::put('couponcode', $couponcode);
            Session::put('discounttype', $coupondata->discount_type);

            $cartItems = $this->cartServices->cartItems($country);
            $taxes = $cart->getGST($subtotal, $country);

            if ($country != '') {
                $taxvals = @explode("|", $taxes);
                $taxtitle = $taxvals[0];
                $gst = $taxvals[1];
            } else {
                $gst = $taxes;
            }


            $discount = $cart->getDiscount($subtotal, 0, 0, 0, $coupondata->discount_type, $coupondata->discount);


            $subtotal = $cartItems['subTotal'];
            $grandtotal = $cartItems['grandTotal'];
            $gst = $cartItems['taxDetails']['taxTotal'];

            $grandtotal = $cart->getGrandTotal($subtotal, $gst, 0, 0, $discount);



            $response = $discount . '|' . $subtotal . '|' . $gst . '|' . $grandtotal . '|' . $discounttext;
        } else {
            Session::forget('discount');
            Session::forget('discounttext');
            Session::forget('couponcode');
            Session::forget('discounttype');
        }

        echo $response;
    }

    public function cancelcoupon()
    {
        Session::forget('discount');
        Session::forget('discounttext');
        Session::forget('couponcode');
        Session::forget('discounttype');
        return redirect('/cart');
    }
}
