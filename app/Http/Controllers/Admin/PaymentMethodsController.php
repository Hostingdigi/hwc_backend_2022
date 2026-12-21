<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\PaymentMethods;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\GrabPayCheckout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Admin > Payment Methods (module 27): one row per gateway the site has code for (see
 * GatewayCredentials). Rows cannot be added or deleted here: a new row has no gateway behind it
 * (checkout would refuse it), and removing a row breaks its gateway. Hide a method with Status.
 *
 * Secrets are never sent back to the page: a secret field left empty keeps the saved value.
 * A save is logged with the changed field names (not the values).
 */
class PaymentMethodsController extends Controller
{
    private const MODULE = 27;

    private const URL = '/admin/paymentmethods';

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', '');

        $paymentmethods = PaymentMethods::query()
            ->when($search !== '', fn ($q) => $q->where('payment_name', 'like', '%' . addcslashes($search, '%_\\') . '%'))
            ->when(in_array($status, ['0', '1'], true), fn ($q) => $q->where('status', (int) $status))
            ->orderBy('Id')
            ->get();

        $rights = $this->rights();

        return view('admin.paymentmethods.index', compact('paymentmethods', 'search', 'status', 'rights'));
    }

    public function edit($id)
    {
        $this->authorizeAction('Edit');

        $paymentmethods = PaymentMethods::findOrFail((int) $id);
        $gatewaySections = $this->gatewaySections($paymentmethods);

        return view('admin.paymentmethods.form', compact('paymentmethods', 'gatewaySections'));
    }

    /** The row comes from the URL; the old hidden "id" field is ignored. */
    public function update(Request $request, $id)
    {
        $this->authorizeAction('Edit');

        $method = PaymentMethods::findOrFail((int) $id);
        $wallet = PaymentMethods::isAppWallet($method);
        $sections = $this->gatewaySections($method);

        $rules = [
            'payment_name' => 'required|string|max:50',
            'status' => 'required|in:0,1',
            'payment_logo' => 'nullable|file|image|mimes:jpg,jpeg,png,gif,webp|max:2048',
        ];
        if (!$wallet) {
            $rules['payment_mode'] = 'required|in:test,live';
        }
        $attributes = ['payment_logo' => 'logo'];
        foreach ($sections as $section) {
            foreach ($section['fields'] as $field) {
                $rules[$field['name']] = array_merge(['nullable', 'string', 'max:255'], $field['rules'] ?? []);
                $attributes[$field['name']] = $section['title'] . ' > ' . $field['label'];
            }
        }
        $request->validate($rules, [
            'regex' => 'The :attribute does not look like a key for this mode (check you did not paste a test key into live or the other way round).',
        ], $attributes);

        $data = [
            'payment_name' => trim($request->payment_name),
            'status' => (int) $request->status,
        ];
        if (!$wallet) {
            $data['payment_mode'] = $request->payment_mode;
        }
        foreach ($sections as $section) {
            foreach ($section['fields'] as $field) {
                if (!$request->exists($field['name'])) {
                    continue; // not on the submitted form: leave it alone
                }
                $value = trim((string) $request->input($field['name']));
                if ($field['secret'] && $value === '') {
                    continue; // left empty: keep the saved secret
                }
                $data[$field['name']] = $value;
            }
        }
        if ($request->hasFile('payment_logo')) {
            $image = $request->file('payment_logo');
            $data['payment_logo'] = $this->safeUploadName($image);
            $this->storeUpload($image, public_path('uploads/images'), $data['payment_logo']);
        }

        $changed = array_keys(array_filter($data, fn ($value, $field) => (string) $method->{$field} !== (string) $value, ARRAY_FILTER_USE_BOTH));
        if ($changed) {
            $method->forceFill($data)->save();
            Log::info('Payment method updated', [
                'id' => $method->Id, 'name' => $method->payment_name, 'fields' => $changed, 'by_admin_id' => Auth::guard('admin')->id(),
            ]);
        }

        return redirect(self::URL)->with('success', 'Payment Method Successfully Updated!');
    }

    /** Flips the stored status; the status in the URL (old links) is ignored. */
    public function updatestatus($id, $status = null)
    {
        $this->authorizeAction('Status');

        $method = PaymentMethods::findOrFail((int) $id);
        $new = (int) $method->status === 1 ? 0 : 1;
        $method->forceFill(['status' => $new])->save();
        Log::info('Payment method status changed', ['id' => $method->Id, 'name' => $method->payment_name, 'status' => $new, 'by_admin_id' => Auth::guard('admin')->id()]);

        return redirect(self::URL)->with('success', 'Payment Method Status Successfully Updated!');
    }

    /**
     * The key fields of each method, as a test section and a live section. Empty for the app
     * wallets (Apple Pay / Google Pay), which have no keys of their own.
     *
     * @return list<array{title: string, mode: string, fields: list<array{name: string, label: string, value: string, secret: bool, rules?: list<string>, hint?: string}>}>
     */
    private function gatewaySections(PaymentMethods $method): array
    {
        $value = fn (string ...$columns) => (string) collect($columns)->map(fn ($c) => trim((string) $method->{$c}))->first(fn ($v) => $v !== '', '');
        $id = (int) $method->Id;

        if (PaymentMethods::isAppWallet($method)) {
            return [];
        }

        if ($id === GatewayCredentials::STRIPE) {
            $section = fn (string $mode, string $pk, string $sk, string $wh) => [
                'title' => ucfirst($mode) . ' keys',
                'mode' => $mode,
                'fields' => [
                    ['name' => $pk, 'label' => 'Publishable key', 'value' => $value($pk), 'secret' => false, 'rules' => ["regex:/^pk_{$mode}_/"], 'hint' => "Starts with pk_{$mode}_"],
                    ['name' => $sk, 'label' => 'Secret key', 'value' => $value($sk), 'secret' => true, 'rules' => ["regex:/^(sk|rk)_{$mode}_/"], 'hint' => "Starts with sk_{$mode}_ (or a restricted rk_{$mode}_ key)"],
                    ['name' => $wh, 'label' => 'Webhook signing secret', 'value' => $value($wh), 'secret' => true, 'rules' => ['regex:/^whsec_/'], 'hint' => 'Stripe > Developers > Webhooks > the ' . $mode . ' endpoint for /api/webhooks/stripe'],
                ],
            ];

            return [
                $section('test', 'test_api_key', 'test_api_signature', 'test_webhook_secret'),
                $section('live', 'api_key', 'api_signature', 'webhook_secret'),
            ];
        }

        if ($id === GatewayCredentials::GRABPAY) {
            $labels = [
                'partner_id' => ['Partner ID', false],
                'partner_secret' => ['Partner secret', true],
                'client_id' => ['Client ID', false],
                'client_secret' => ['Client secret', true],
                'merchant_id' => ['Merchant ID', false],
            ];
            $section = function (bool $live) use ($labels, $value) {
                $fields = [];
                foreach (GrabPayCheckout::columns($live) as $key => $columns) {
                    [$label, $secret] = $labels[$key];
                    $fields[] = ['name' => $columns[0], 'label' => $label, 'value' => $value(...$columns), 'secret' => $secret];
                }

                return [
                    'title' => $live ? 'Live keys' : 'Test keys (Grab staging)',
                    'mode' => $live ? 'live' : 'test',
                    'fields' => $fields,
                ];
            };

            return [$section(false), $section(true)];
        }

        // PayPal, Atome and others: key, secret and (not PayPal, whose address is fixed) API URL per mode.
        $paypal = $id === GatewayCredentials::PAYPAL;
        $section = function (string $mode, string $url, string $key, string $secret) use ($value, $paypal) {
            $fields = [];
            if (!$paypal) {
                $fields[] = ['name' => $url, 'label' => 'API URL', 'value' => $value($url), 'secret' => false, 'rules' => ['url:http,https']];
            }
            $fields[] = ['name' => $key, 'label' => $paypal ? 'Client ID' : 'API key', 'value' => $value($key), 'secret' => false];
            $fields[] = ['name' => $secret, 'label' => $paypal ? 'Secret' : 'API secret', 'value' => $value($secret), 'secret' => true];

            return ['title' => ucfirst($mode) . ' keys', 'mode' => $mode, 'fields' => $fields];
        };

        return [
            $section('test', 'testing_url', 'test_api_key', 'test_api_signature'),
            $section('live', 'live_url', 'api_key', 'api_signature'),
        ];
    }

    /** @return array{edit: bool, status: bool} */
    private function rights(): array
    {
        $admin = $this->currentAdmin();
        $can = fn (string $action) => !$admin || $admin->isSuperAdmin() || in_array(self::MODULE . '_' . $action, $admin->moduleRights(), true);

        return ['edit' => $can('Edit'), 'status' => $can('Status')];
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
