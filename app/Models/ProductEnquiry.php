<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A question sent from the product page Q&A form (web: ProductController::submitqa,
 * app: ProductMobileController::sendqa).
 */
class ProductEnquiry extends Model
{
    public const STATUS_NEW = 1;
    public const STATUS_ATTENDED = 2;

    protected $table = 'product_enquiries';

    protected $fillable = ['product_id', 'user_id', 'name', 'email', 'notes', 'status'];

    protected $casts = [
        'product_id' => 'integer',
        'user_id' => 'integer',
        'status' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'Id');
    }

    /** The logged-in customer who asked; null for guests. */
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'user_id', 'cust_id');
    }

    /**
     * Product id for an enquiry that only carries the product's code and name
     * (the mobile app sends no id). ProdCode alone is not unique, so both must
     * match; an active product wins over an inactive one, then the newest.
     * Falls back to the name alone; null when nothing matches.
     */
    public static function findProductId($productCode, $productName)
    {
        $productCode = trim((string) $productCode);
        $productName = trim((string) $productName);

        if ($productName == '') {
            return null;
        }

        $pick = fn ($query) => $query->orderByDesc('ProdStatus')->orderByDesc('Id')->value('Id');

        if ($productCode != '') {
            $id = $pick(Product::where('ProdCode', '=', $productCode)->where('EnName', '=', $productName));
            if ($id) {
                return $id;
            }
        }

        return $pick(Product::where('EnName', '=', $productName));
    }
}
