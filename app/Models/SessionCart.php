<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Checkout snapshot per customer (one row per cust_id), written on the place-order page
 * (CartController::placeorder) and read when the order is created (PaymentController, OrderServices).
 */
class SessionCart extends Model
{
    use HasFactory;
    public $table = 'session_cart';

    // cust_id must be fillable: placeorder() uses firstOrNew(['cust_id' => ...]), which mass-assigns it
    // (without this: "Add [cust_id] to fillable property" and the payment page fails for every customer).
    protected $fillable = [
        'cust_id', 'billinginfo', 'deliverymethod', 'if_unavailable', 'delivery_instructions',
        'gst', 'taxPercentage', 'taxtitle', 'taxLabelOnly', 'fuelcharge_percentage', 'fuelcharges',
        'handlingfee', 'deliverytype', 'packingfee', 'deliverycost', 'discount', 'discounttext',
    ];
}
