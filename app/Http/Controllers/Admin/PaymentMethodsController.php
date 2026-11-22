<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethods;
use App\Services\Payments\GatewayCredentials;
use App\Services\Payments\GrabPayCheckout;
use Illuminate\Http\Request;
use Session;

class PaymentMethodsController extends Controller
{
    public function index()
    {
        $adminrole = 0;
        $moduleaccess = [];
        if (Session::has('accessrights')) {
            $moduleaccess = Session::get('accessrights');
        }

        if (Session::has('priority')) {
            $adminrole = Session::get('priority');
        }
        $paymentmethods = PaymentMethods::paginate(25);
        return view('admin.PaymentMethods.index', compact('paymentmethods', 'moduleaccess', 'adminrole'));
        /*echo "<pre>";
    print_r($paymentmethods);
    die;
    }
    public function PaymentMethods()
    {
    $paymentmethods = PaymentMethods::all();
    return view('admin/PaymentMethods/index', compact('paymentmethods'));
    /*echo "<pre>";
    print_r($paymentmethods);
    die;*/
    }
    public function create()
    {
        $paymentmethods = PaymentMethods::all();
        return view('admin.PaymentMethods.add', compact('paymentmethods'));
    }
    public function store(Request $request)
    {
        $paymentmethods = new PaymentMethods;
        $paymentmethods->payment_mode = $request->payment_mode;
        $paymentmethods->payment_name = $request->payment_name;
        $paymentmethods->testing_url = $request->testing_url;
        $paymentmethods->test_api_key = $request->test_api_key;
        $paymentmethods->test_api_signature = $request->test_api_signature;
        $paymentmethods->live_url = $request->live_url;
        $paymentmethods->api_key = $request->api_key;
        $paymentmethods->api_signature = $request->api_signature;
        $paymentmethods->email = $request->email;
        $paymentmethods->status = $request->status;
        $filename = '';
        if ($request->hasFile('payment_logo')) {
            $image = $request->file('payment_logo');
            //$image_name = time().'.'.$image->getClientOriginalExtension();
            $filename = $this->safeUploadName($image);
            $destinationPath = public_path('uploads/images');
            $this->storeUpload($image, $destinationPath, $filename);
        }
        $paymentmethods->payment_logo = $filename;
        $paymentmethods->save();
        return redirect('/admin/paymentmethods')->with('success', 'PaymentMethods Successfully Created!');
    }
    public function show($id)
    {
        //
    }
    public function edit($id)
    {
        $paymentmethods = PaymentMethods::find($id);
        if (! $paymentmethods) {
            return redirect('/admin/paymentmethods')->with('error', 'Payment method not found.');
        }

        $gatewaySections = $this->gatewaySections($paymentmethods);

        return view('admin.PaymentMethods.edit', compact('paymentmethods', 'gatewaySections'));
    }

    public function update(Request $request, PaymentMethods $paymentmethods)
    {
        $id = (int) $request->id;
        $method = PaymentMethods::find($id);
        if (! $method) {
            return redirect('/admin/paymentmethods')->with('error', 'Payment method not found.');
        }

        $request->validate([
            'payment_name' => 'required|string|max:255',
            'payment_mode' => 'required|in:test,live',
            'email' => 'nullable|email|max:255',
            'status' => 'required|in:0,1',
        ]);

        $filename = $request->ExistPaymentImage;
        if ($request->hasFile('payment_logo')) {
            $image = $request->file('payment_logo');
            $filename = $this->safeUploadName($image);
            $destinationPath = public_path('uploads/images');
            $this->storeUpload($image, $destinationPath, $filename);
        }

        $data = [
            'payment_mode' => $request->payment_mode,
            'payment_name' => $request->payment_name,
            'email' => $request->email,
            'status' => $request->status,
            'payment_logo' => $filename,
        ];

        $sections = $this->gatewaySections($method);
        if ($sections) {
            // Stripe / GrabPay: labelled fields. A secret left empty keeps the saved value.
            $rules = [];
            foreach ($sections as $section) {
                foreach ($section['fields'] as $field) {
                    $rules[$field['name']] = array_merge(['nullable', 'string', 'max:255'], $field['rules'] ?? []);
                }
            }
            $request->validate($rules, [
                'regex' => 'The :attribute does not look like a key for this mode (check you did not paste a test key into live or the other way round).',
            ]);

            foreach ($sections as $section) {
                foreach ($section['fields'] as $field) {
                    $value = trim((string) $request->input($field['name'], ''));
                    if ($field['secret'] && $value === '') {
                        continue; // unchanged
                    }
                    $data[$field['name']] = $value;
                }
            }
        } else {
            $data += [
                'testing_url' => $request->testing_url,
                'test_api_key' => $request->test_api_key,
                'test_api_signature' => $request->test_api_signature,
                'live_url' => $request->live_url,
                'api_key' => $request->api_key,
                'api_signature' => $request->api_signature,
            ];
        }

        PaymentMethods::where('Id', $id)->update($data);

        return redirect('/admin/paymentmethods')->with('success', 'PaymentMethods Successfully Updated!');
    }

    /**
     * Labelled key fields for gateways whose keys are stored in their own columns (Stripe, GrabPay).
     * Empty for the others, which keep the generic URL / API key / API signature fields.
     *
     * @return list<array{title: string, mode: string, fields: list<array{name: string, label: string, value: string, secret: bool, rules?: list<string>, hint?: string}>}>
     */
    private function gatewaySections(PaymentMethods $method): array
    {
        $value = fn (string ...$columns) => (string) collect($columns)->map(fn ($c) => trim((string) $method->{$c}))->first(fn ($v) => $v !== '', '');

        if ((int) $method->Id === GatewayCredentials::STRIPE) {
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

        if ((int) $method->Id === GatewayCredentials::GRABPAY) {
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

        return [];
    }

    public function destroy($id)
    {
        PaymentMethods::where('Id', '=', $id)->delete();
        return redirect('/admin/paymentmethods')->with('success', 'PaymentMethods Successfully Deleted!');
    }

    public function updatestatus($id, $status)
    {
        $statusval = 1;
        if ($status == 1) {
            $statusval = 0;
        }
        PaymentMethods::where('Id', '=', $id)->update(array('status' => $statusval));
        return redirect('/admin/paymentmethods')->with('success', 'PaymentMethods Status Successfully Updated!');
    }
}
