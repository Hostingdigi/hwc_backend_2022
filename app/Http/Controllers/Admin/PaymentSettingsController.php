<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\PaymentSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Validator;

/**
 * Admin > Payment Configuration (module 26): the single paymentsettings row (see PaymentSettings).
 * AuthorizeAdminModule checks access to the module; saving needs the Edit right.
 *
 * Only the settings the site reads are on the form; the unused PayPal / shipping cost columns are
 * left as they are. A change is logged with the old and new values (these drive prices and charges).
 */
class PaymentSettingsController extends Controller
{
    private const MODULE = 26;

    private const URL = '/admin/payment_settings';

    public function index()
    {
        $paysettings = PaymentSettings::findOrFail(PaymentSettings::ROW_ID);

        $admin = $this->currentAdmin();
        $canEdit = !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_Edit', $admin->moduleRights(), true);

        return view('admin.paymentsettings.index', compact('paysettings', 'canEdit'));
    }

    /** $id from the URL is ignored: there is one settings row. */
    public function update(Request $request, $id = null)
    {
        $this->authorizeAction('Edit');

        $settings = PaymentSettings::findOrFail(PaymentSettings::ROW_ID);
        $data = $this->validated($request);

        $before = $settings->only(array_keys($data));
        $settings->forceFill($data)->save();

        $changes = [];
        foreach ($data as $field => $value) {
            $same = is_numeric($value) && is_numeric($before[$field])
                ? (float) $before[$field] === (float) $value
                : (string) $before[$field] === (string) $value;
            if (!$same) {
                $changes[$field] = ['from' => $before[$field], 'to' => $value];
            }
        }
        Log::info('Payment settings updated', ['changes' => $changes, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::URL)->with('success', 'Payment Settings Successfully Updated!');
    }

    private function validated(Request $request): array
    {
        $text = ['currency_type', 'local_free_shipping_msg', 'international_free_shipping_msg', 'self_collection_note'];
        $request->merge(array_combine($text, array_map(fn ($field) => trim((string) $request->input($field)), $text)));
        $request->merge(['currency_type' => strtoupper($request->input('currency_type'))]);

        $money = ['required', 'numeric', 'min:0', 'max:9999999'];
        $rules = [
            'currency_type' => ['required', 'regex:/^[A-Z]{3}$/'],
            'quotation_expiry_day' => ['required', 'integer', 'min:1', 'max:365'],
            'free_shipping_amount' => $money,
            'local_free_shipping_msg' => ['required', 'string', 'max:255'],
            'international_free_shipping_msg' => ['required', 'string', 'max:255'],
            'self_collection_note' => ['nullable', 'string', 'max:2000'],
            'fuelcharge_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'discount_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'promo_discount_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'min_package_fee' => $money,
        ];
        foreach (PaymentSettings::BOX_FEES as $column) {
            $rules[$column] = $money;
        }

        $validator = validator($request->all(), $rules, [
            'currency_type.regex' => 'The currency is a 3-letter code, e.g. SGD.',
        ], [
            'currency_type' => 'currency type', 'quotation_expiry_day' => 'quotation expiry (days)',
            'free_shipping_amount' => 'free shipping amount', 'local_free_shipping_msg' => 'local free shipping message',
            'international_free_shipping_msg' => 'international free shipping message', 'self_collection_note' => 'self collection note',
            'fuelcharge_percentage' => 'fuel charge %', 'discount_percentage' => 'global discount %',
            'promo_discount_percentage' => 'promotion discount %', 'min_package_fee' => 'minimum packaging fee',
        ] + array_combine(PaymentSettings::BOX_FEES, array_map(fn ($size) => "packaging fee ({$size})", array_keys(PaymentSettings::BOX_FEES))));

        $validator->after(function (Validator $v) use ($request) {
            foreach (['local_free_shipping_msg', 'international_free_shipping_msg'] as $field) {
                if (!$v->errors()->has($field) && !str_contains((string) $request->input($field), PaymentSettings::AMOUNT_PLACEHOLDER)) {
                    $v->errors()->add($field, 'The message must contain ' . PaymentSettings::AMOUNT_PLACEHOLDER . ': checkout puts the amount still needed there.');
                }
            }
        });

        $data = $validator->validate();

        foreach ($data as $field => $value) {
            if (!in_array($field, $text, true)) {
                $data[$field] = in_array($field, ['quotation_expiry_day', 'discount_percentage', 'promo_discount_percentage'], true) ? (int) $value : (float) $value;
            }
        }
        $data['self_collection_note'] = $data['self_collection_note'] ?? '';

        return $data;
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
