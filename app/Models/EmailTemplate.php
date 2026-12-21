<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Email texts (emailtemplate). The code picks a template by template_type (the active one) and replaces
 * its {placeholders} (e.g. {customername}, {orderid}) before sending. One template per type.
 * status: 0 in-active (that email is not sent), 1 active, 2 deleted (kept so a delete can be traced and undone).
 */
class EmailTemplate extends Model
{
    use HasFactory;

    public $table = 'emailtemplate';

    public const INACTIVE = 0;
    public const ACTIVE = 1;
    public const DELETED = 2;

    public const STATUSES = [self::ACTIVE => 'Active', self::INACTIVE => 'In-Active'];

    public const TYPES = [
        1 => 'Customer Registration',
        2 => 'New Order Confirmation',
        3 => 'Invoice',
        4 => 'Shipping',
        5 => 'Order Track',
        6 => 'Forgot Password',
        7 => 'Enquiry',
        8 => 'Newsletter',
        9 => 'Contact Us',
        10 => 'Quotation',
        11 => 'Feedback',
        12 => 'Order Collection Information',
        13 => 'Order Status Update',
        14 => 'Order Delivery Status Update',
        15 => 'Q&A Form',
        16 => 'Order Success',
        17 => 'Order Cancelled',
    ];

    /** Types no code sends (kept for the old templates) */
    public const UNUSED_TYPES = [3, 4, 5, 14];

    public function scopeNotDeleted(Builder $query): Builder
    {
        return $query->where('status', '!=', self::DELETED);
    }

    public function typeLabel(): string
    {
        return self::TYPES[(int) $this->template_type] ?? 'Unknown (' . $this->template_type . ')';
    }

    public function isSent(): bool
    {
        return !in_array((int) $this->template_type, self::UNUSED_TYPES, true);
    }

    /** The {placeholders} in a text, e.g. ['{customername}', '{orderid}'] */
    public static function placeholders(?string $text): array
    {
        preg_match_all('/\{[a-z_][a-z0-9_]*\}/i', (string) $text, $matches);

        return array_values(array_unique($matches[0]));
    }
}
