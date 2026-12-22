<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Country;
use App\Models\Customer;
use App\Models\PaymentSettings;
use App\Models\ShippingMethods;
use App\Models\LocalShipping;
use App\Models as HWCModel;
use Illuminate\Support\Facades\Auth;
use App\Models\CartDetail;
use App\Models\Product;

class CartServices
{
    public function cartItems($countryCode = null)
    {
        $allowCust = 0;
        if (Auth::check()) if(empty($countryCode)) $allowCust = 1;

		$billinginfo = session()->get('billinginfo',[]);
        $countryCode = $countryCode ?? 'SG';
        $countryCode = $billinginfo['ship_country'] ?? $countryCode;
        $countryId = 189;
        $authUser = auth()->user();

        if(auth()->check()) {
            if(!empty($authUser->cust_country))
            {
                $countryId = $authUser->cust_country;
                $countryCode = Country::where('countryid', $countryId)->value('countrycode') ?? $countryCode;
            }
        }

        $taxvals = [];
        $cartData = [
            'countryCode' => $countryCode,
            'countryId' => $countryId,
            'cartItems' => [],
            'subTotal' => 0,
            'taxDetails' => [],
            'discountDetails' => [],
            'deliveryDetails' => [],
            'grandTotal' => 0
        ];

        $cart = new Cart();
        $price = new \App\Models\Price();					

        $minimumPackageFee = PaymentSettings::where('Id', 1)->select('min_package_fee')->value('min_package_fee');
        $packingFee = $cartData['countryCode'] != 'SG' ? ($minimumPackageFee ?? 0) : 0;

        // For country code assign
        if (Auth::check() && $allowCust)
        {
            if (!empty($authUser->cust_country)) {
                
                $countryCodeCheck = (int) $authUser->cust_country;
                $countryCodeConditions = $countryCodeCheck ? ['countryid' => $authUser->cust_country] :
                    ['countrycode' => $authUser->cust_country];
                $countrydata = Country::select(['countrycode','countryid'])->where($countryCodeConditions)->first();
                if ($countrydata) {
                    $cartData['countryCode'] = $countrydata->countrycode;
                    $cartData['countryId'] = $countrydata->countryid;
                }
            }
        }

        $cartData['deliveryDetails'] = $this->deliveryDetails();
        $deliveryTotal = $boxFees = $totalWeight = 0;

        if(Auth::check())
        {
            $cartItems = CartDetail::where('user_id', $authUser->cust_id)->get()
                ->map(fn($item) => [
                    'row_key' => $item->detail_id,
                    'productId' => $item->prod_id,
                    'productName' => null,
                    'qty' => $item->prod_quantity,
                    'price' => 0,
                    'total' => 0,
                    'image' => null,
                    'productoption' => null,
                    'option_id' => $item->prod_option_id,
                    'weight' => 0,
                    'productWeight' => 0,
                    'productcode' => null,
                    'color' => null,
                    'size' => null,
                    'shippingbox' => null
                ])->toArray();
            
            // foreach($cartdetails as $cartItem)
            // {
            //     $product = $cartItem->product()->where('ProdStatus',1)->first();
                
            //     if(!$product || empty($product->Quantity)){
            //         CartDetail::where('detail_id', $cartItem->detail_id)->delete();
            //         continue;
            //     }

            //     $productId = $cartItem->prod_id;
            //     $productQty = $cartItem->prod_quantity;
            //     $variantName = null;
            //     $productPrice =  $price->getDiscountPrice($productId);
            //     $shippingBox = $product->ShippingBox;
            //     $productWeight = $product->Weight;
            //     $optionId = $cartItem->prod_option_id;
            //     $optionPrice = 0;

            //     if(!empty($optionId)) {
            //         $options = $product->variants()->where('Id', $optionId)->first();
            //         $optionPrice = $price->getOptionPrice($productId, $optionId);
            //         $variantName = $options->Title;
            //         $shippingBox = $options->ShippingBox;
            //         $productWeight = $options->Weight;
            //     }
                
            //     $productPrice = $productPrice + $optionPrice;
                
            //     $totalPrice = $productQty * $productPrice;
            //     $cartItems[] = [
            //         'row_key' => $cartItem->detail_id,
            //         'productId' => $productId,
            //         'productName' => $product->EnName,
            //         'qty' => $productQty,
            //         'price' => $productPrice,
            //         'total' => $totalPrice,
            //         'image' => $product->Image,
            //         'productoption' => $variantName,
            //         'option_id' => $optionId,
            //         'weight' => $productWeight,
            //         'productWeight' => $productWeight,
            //         'productcode' => $product->Code,
            //         'color' => $product->Color,
            //         'size' => $product->Size,
            //         'shippingbox' => $shippingBox
            //     ];
            // }

        }else{
            $cartItems = $cartData['cartItems'] = session()->get('cartdata',[]);
        }

        // Products with an Active option: a line without an option (added while every option
        // was switched off) is taken out of the cart, the customer picks an option instead.
        $withOptions = Product::idsWithActiveOptions(array_column($cartItems, 'productId'));

        // update cart items with latest product details and price
        foreach($cartItems as $ik => $item)
        {
            $productId = $item['productId'];
            $product = Product::where(['ProdStatus' => 1, 'Id' => $productId])->ofActiveBrand()->first();

            if(!$product || empty($product->Quantity)){
                unset($cartItems[$ik]);
                if($authUser) CartDetail::where('detail_id', $item['row_key'])->delete();
                continue;
            }

            $productQty = $item['qty'];
            $variantName = null;
            $productPrice =  $price->getDiscountPrice($productId);
            $shippingBox = $product->ShippingBox;
            $productWeight = $product->Weight ?? 0;
            $optionId = $item['option_id'];
            $optionPrice = 0;

            if(empty($optionId) && isset($withOptions[(int) $productId]))
            {
                unset($cartItems[$ik]);
                if($authUser) CartDetail::where('detail_id', $item['row_key'])->delete();
                continue;
            }

            if(!empty($optionId))
            {
                // An option switched off (Status 0) or deleted is taken out of the cart, like an inactive product.
                $options = $product->variants()->where('Id', $optionId)->where('Status', 1)->first();
                if(!$options)
                {
                    unset($cartItems[$ik]);
                    if($authUser) CartDetail::where('detail_id', $item['row_key'])->delete();
                    continue;
                }

                $optionPrice = $price->getOptionPrice($productId, $optionId);
                $variantName = $options->Title;
                $productWeight = $options->Weight ?? 0;
                $shippingBox = $options->ShippingBox;
            }
            
            // $productprice = $roundObj->roundDecimal($productprice + $optionprice);
            $productPrice = ($productPrice + $optionPrice);

            $cartItems[$ik] = array_merge($item, [
                'productName' => $product->EnName,
                'price' => $productPrice,
                'total' => $productPrice * $productQty,
                'image' => $product->Image,
                'productoption' => $variantName,
                'weight' => $productWeight,
                'productWeight' => $productWeight,
                'productcode' => $product->Code,
                'color' => $product->Color,
                'size' => $product->Size,
                'shippingbox' => $shippingBox
            ]);
        }

        $cartItemsUpdatedKeys = array_values($cartItems);

        if(!$authUser){
            if(empty($cartItemsUpdatedKeys)){
                session()->forget('cartdata');
            }else{
                session()->put('cartdata',$cartItemsUpdatedKeys);
            }
        }else{
            session()->forget('cartdata');
        }

        $cartData['cartItems'] = $cartItemsUpdatedKeys;

        $subTotal = array_sum(array_column($cartData['cartItems'], 'total'));

        //Exclude default tax amount
        if($taxPercentage = Country::where('countrycode', $cartData['countryCode'])->value('taxpercentage'))
        {
            $taxAmount = round(($subTotal * $taxPercentage) / (100 + $taxPercentage), 2);
            $subTotal = round($subTotal - $taxAmount, 2);
        }

        $cartData['subTotal'] = $subTotal;
        $cartData['taxDetails'] = $this->getTax($subTotal, $cartData['countryCode']);
        $shippingbox = '';
        $quantity= 0 ;
        foreach ($cartData['cartItems'] as $val) {

            $totalWeight += $val['weight'];
            $quantity = $val['qty'];
            $shippingbox = $val['shippingbox'];
            $boxFees = $cart->getPackagingFee($cartData['countryCode'], $totalWeight, $subTotal, $cartData['taxDetails']['taxTotal'],
                (!empty($cartData['deliveryDetails']['deliverymethod']) ? $cartData['deliveryDetails']['deliverymethod'] : 0), $shippingbox, $quantity);
        }

        if (!empty($cartData['deliveryDetails']['deliverymethod'])) $deliveryTotal = $this->getShippingCost($cartData['countryCode'], $cartData['deliveryDetails']['deliverymethod'], 
            $shippingbox, $quantity, $subTotal, $cartData['taxDetails']['taxTotal'], $totalWeight);

        $packingFee += $boxFees;
        $packingFee = round($packingFee, 2);

        $cartData['deliveryDetails']['deliveryTotal'] = $deliveryTotal;
        $cartData['fuelcharges'] = $cartData['countryCode'] == 'SG' ? 0 : $this->getFuelCharges($deliveryTotal);
        $cartData['handlingfee'] = $this->getHandlingFee($totalWeight, $cartData['countryCode']);
        $cartData['packingFees'] = $packingFee;
        $cartData['discountDetails'] = $this->getDiscount(array_sum([$subTotal, $cartData['taxDetails']['taxTotal'], $deliveryTotal, $packingFee]));
        $cartData['grandTotal'] = $this->getGrandTotal($subTotal, $cartData['taxDetails']['taxTotal'], $deliveryTotal, $packingFee, $cartData['discountDetails']['discountTotal'], $cartData['fuelcharges'],$cartData['handlingfee']);

        return $cartData;
    }

    public function deliveryDetails()
    {
        $deliveryTotal = $deliverymethod = 0;
        $deliverytype = '';

        if (session()->has('deliverymethod')) {
            $deliveryMothodName = ShippingMethods::where('Id', session()->get('deliverymethod'))->value('EnName');
            $deliverytype = $deliveryMothodName ?? '';
            $deliverymethod = session()->get('deliverymethod');
        }

        return [
            'deliverymethod' => $deliverymethod,
            'title' => $deliverytype,
            'deliveryTotal' => $deliveryTotal,
        ];
    }

    public function getDiscount($amount)
    {
        $discountType = (int) session()->get('discounttype', 0);
        $discountAmount = (float) session()->get('discount', 0);

        if ($discountType == 1) $discountAmount = ($amount * $discountAmount) / 100;
        if (! in_array($discountType, [1, 2], true)) $discountAmount = 0; // no coupon applied

        // A fixed coupon larger than the order must not make the total negative.
        $discountAmount = max(0, min($discountAmount, (float) $amount));

        return [
            'title' => session()->get('discounttext', ''),
            'discountTotal' => round($discountAmount, 2),
        ];
    }

    public function getGrandTotal($subTotal = 0, $taxTotal = 0, $deliverycost = 0, $packingfee = 0, $discount = 0,$fuelcharges = 0,$handlingfee =0)
    {
        $grandtotal = $subTotal + $taxTotal + $deliverycost + $packingfee+ $fuelcharges + $handlingfee;
        $grandtotal = $grandtotal - $discount;

        return round($grandtotal, 2);
    }

    public function getTax($subTotal = 0, $countryCode = '')
    {
        $countryDetails = Country::where('countrycode', $countryCode)->first();
        $taxPercentage = $countryDetails->taxpercentage;
        $taxLabelOnly = !empty($countryDetails->taxtitle) ? $countryDetails->taxtitle : 'Tax';

        return [
            'taxLabelOnly' => $taxLabelOnly,
            'taxLabel' => $taxLabelOnly . ' (' . $taxPercentage . '%)',
            'taxPercentage' => $taxPercentage,
            'taxTotal' => round((($subTotal * $taxPercentage) / 100), 2),
        ];
    }

    // No fuel surcharge in Singapore. The web callers check SG themselves; the mobile
    // ones (createorder, MobileCheckoutQuote) rely on the country passed here.
    public function getFuelCharges($shipping_charges = 0, $countrycode = '')
    {
        if ($countrycode == 'SG') {
            return 0;
        }
        $subtotal_with_tax = $shipping_charges;
        $settings = PaymentSettings::where('Id', 1)->select('fuelcharge_percentage')->first();
        return ($subtotal_with_tax /100) * ($settings->fuelcharge_percentage ?? 0);
    }

    public function getHandlingFee($total_weight = 0, $countrycode = '')
    {
        return $countrycode == 'SG' ? 0 : $total_weight * env('HANDLING_PER', 0);
    }

    public function getShippingCost($countrycode = '', $deliverymethod = 0, $shippingbox = '', $quantity = 1, $subtotal = 0, $gst = 0, $totalweight = 0)
    {
        $shipamt = 0;
        $initial_amt = $first_comm = $second_comm = $calculated = $dhl_extra_amount = 0;
        $countrydata = Country::where('countrycode', $countrycode)->select('countryid')->first();
        $countryid = $countrydata ? $countrydata->countryid : 0;
        $freeshippingcost = $subtotal + $gst;

        if ($countrycode == 'SG')
        {
            $zones = LocalShipping::forCheckout();
            $shippingmethods = ShippingMethods::where('Id', $deliverymethod)->first();

            if (($freeshippingcost >= $zones->FreeShipCost || ($shippingmethods->shipping_type == 0 && strpos($shippingmethods->EnName, 'Ninja Van Delivery') === false))) {
            //if ($freeshippingcost >= $zones->FreeShipCost || ($shippingmethods->shipping_type == 0 && strpos($shippingmethods->EnName, 'Ninja Van Delivery') === false)) {
                $shipamt = 0;
            } else {

                if ($totalweight <= 5) {
                    $shipamt = $zones->PriceRange5;
                } elseif ($totalweight <= 15) {
                    $shipamt = $zones->PriceRange15;
                } elseif ($totalweight <= 30) {
                    $shipamt = $zones->PriceRange30;
                } elseif ($totalweight > 30) {
                    $shipamt = $zones->PriceRangeAbove30;
                }
            }
        } else {

            $weight = $totalweight;
            // Exact country id: the old LIKE '%,1%,' also matched 12, 150, ... (another zone's rates)
            $zones = \App\Services\ShippingZones::forCountryId($countryid);

            if ($zones) {
                $freeshipcost = $zones->FreeShippingCost;
                if ($freeshipcost != '0.00' && $freeshipcost > 0 && $subtotal >= $freeshipcost) {
                    $shipamt = 0;
                } else {
                    if ($weight > 300) {
                        $initial_amt = ($weight * $zones->PriceRange99999);
                    } elseif ($weight > 70) {
                        $initial_amt = ($weight * $zones->PriceRange300);
                    } elseif ($weight > 30) {
                        $initial_amt = ($weight * $zones->PriceRange70);
                    } else {
                        if ($zones->ShipCost != '') {
                            $shipcosts = @explode(",", $zones->ShipCost);
                            foreach ($shipcosts as $shipcost) {
                                $tmpshipcosts = @explode(':', $shipcost);
                                if (is_array($tmpshipcosts) && !empty($tmpshipcosts)) {
                                    if ($weight <= $tmpshipcosts[0]) {
                                        $initial_amt = $tmpshipcosts[1];
                                        break;
                                    }
                                }
                            }
                        }
                    }

                    $first_comm = (($initial_amt / 100) * 25);
                    $second_comm = ($first_comm / 100) * 8;
                    $shipamt = $first_comm + $second_comm;

                    /*DHL extra amount*/
                    if ($weight <= 2.5) {
                        $dhl_extra_amount = 0;
                    } else if ($weight <= 30) {
                        $dhl_extra_amount = 8.5;
                    } else if ($weight <= 70) {
                        $dhl_extra_amount = 27.5;
                    } else if ($weight <= 300) {
                        $dhl_extra_amount = 79.5;
                    } else if ($weight > 300) {
                        $dhl_extra_amount = 304.5;
                    }

                    $shipamt = $initial_amt + $shipamt + $dhl_extra_amount;
                }
            }
        }

        return $shipamt;
    }

    public static function excludeItemPriceGst($itemPrice, $gstPercent)
    {
        return round(($itemPrice - (($itemPrice * $gstPercent) / (100 + $gstPercent))), 2);
    }
}
