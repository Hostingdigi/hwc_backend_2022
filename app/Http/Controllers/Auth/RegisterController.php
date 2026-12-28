<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Models as HWCModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

/**
 * Bootstrap registration screen (resources/views/auth/register.blade.php).
 * Creates a customer_master row and signs it in on the "web" guard.
 */
class RegisterController extends Controller
{
    use RegistersUsers;

    /**
     * Where to redirect customers after registration.
     *
     * @var string
     */
    protected $redirectTo = '/orders';

    public function __construct()
    {
        $this->middleware('guest');
    }

    public function showRegistrationForm()
    {
        $countries = HWCModel\Country::active()->orderBy('countrycode')->get(['countrycode', 'phonecode']);
        return view('auth.register', compact('countries'));
    }

    public function register(Request $request)
    {
        // Postal code: digits only, spaces and dashes dropped ("520 237" => "520237"), same as the admin form
        $request->merge(['cust_zip' => preg_replace('/[\s\-]/u', '', (string) $request->input('cust_zip'))]);

        $request->validate([
            'cust_firstname'    => ['required', 'string', 'max:100', 'regex:/^[\pL\s.\'-]+$/u'],
            'cust_lastname'     => ['required', 'string', 'max:100', 'regex:/^[\pL\s.\'-]+$/u'],
            'cust_company'      => ['nullable', 'string', 'max:150'],
            'cust_countrycode'  => ['required', 'numeric'],
            'cust_phone'        => ['required', 'regex:/^[0-9]{6,15}$/'],
            'cust_fax'          => ['nullable', 'regex:/^[0-9]{6,15}$/'],
            'cust_address1'     => ['required', 'string', 'max:255'],
            'cust_address2'     => ['nullable', 'string', 'max:255'],
            'cust_zip'          => ['required', 'regex:/^[0-9]{3,10}$/'],
            'howyouknow'        => ['required', 'in:'.implode(',',listHowDoYouKnows())],
            'cust_email'        => ['required', 'email', 'max:100', 'unique:customer_master,cust_email'],
            'cust_password'     => ['required', 'string', new StrongPassword],
            'cust_cpassword'    => ['required', 'same:cust_password'],
            'cust_terms_agreed' => ['accepted'],
            'cust_newsletter'   => ['nullable', 'in:1'],
        ], [
            'cust_email.unique'          => 'This email address is already registered. Please use a different email.',
            'cust_cpassword.same'        => 'Password and Confirm Password do not match.',
            'cust_phone.regex'           => 'Please enter a valid phone number (6 to 15 digits).',
            'cust_fax.regex'             => 'Please enter a valid fax number (6 to 15 digits).',
            'cust_zip.regex'             => 'Please enter a valid postal code (3 to 10 digits).',
            'cust_terms_agreed.accepted' => 'You must agree to the terms and conditions.',
            'cust_firstname.regex'       => 'First name may only contain letters, spaces, periods, apostrophes and hyphens.',
            'cust_lastname.regex'        => 'Last name may only contain letters, spaces, periods, apostrophes and hyphens.',
        ], [
            'cust_firstname'   => 'first name',
            'cust_lastname'    => 'last name',
            'cust_company'     => 'company name',
            'cust_countrycode' => 'country code',
            'cust_phone'       => 'phone number',
            'cust_fax'         => 'fax number',
            'cust_address1'    => 'address line 1',
            'cust_address2'    => 'address line 2',
            'cust_zip'         => 'postal code',
            'howyouknow'       => 'how you got to know us',
            'cust_email'       => 'email address',
            'cust_password'    => 'password',
            'cust_cpassword'   => 'confirm password',
        ]);

        $customer = new Customer;
        $customer->cust_firstname = $request->cust_firstname;
        $customer->cust_lastname = $request->cust_lastname;
        $customer->cust_email = $request->cust_email;
        $customer->cust_username = $request->cust_username;
        $customer->cust_password = Hash::make($request->cust_password);
        $customer->cust_address1 = $request->cust_address1;
        $customer->cust_address2 = $request->cust_address2;
        $customer->cust_zip = $request->cust_zip;
        $customer->cust_phone = $request->cust_countrycode . $request->cust_phone;
        $customer->cust_newsletter = $request->cust_newsletter;
        $customer->howyouknow = $request->howyouknow;
        $customer->cust_terms_agreed = $request->cust_terms_agreed;
        $customer->cust_fax = $request->cust_fax;
        $customer->cust_countrycode = $request->cust_countrycode;
        $customer->cust_status = 1;
        $customer->cust_company = $request->cust_company;
        $customer->cust_type = 1;
        $customer->save();
        // The new customer's id from the insert (it used to re-query "the highest
        // cust_id", which can be someone else's when two people register at once)

        // Auth::login($customer);
        // HWCModel\UserLoggedDevices::firstOrCreate([
        //     'user_id' => $customer->cust_id,
        //     'session_id' => $request->session()->getId(),
        // ]);

        $settings = HWCModel\Settings::where('id', 1)->first();
        $adminemail = $settings->admin_email;
        $companyname = $settings->company_name;

        $replyto = $adminemail;
        $subject = "Forgot Password | " . $companyname;

        $logo = url('img/logo.png');
        $logo = '<img src="' . $logo . '">';

        $myaccounturl = url('personalinfo');
        $faqurl = url('faq');

        $emailsubject = $emailcontent = '';
        $emailtemplate = HWCModel\EmailTemplate::where(['template_type' => 1, 'status' => 1])->first();

        if ($emailtemplate)
        {
            $emailsubject = $emailtemplate->subject;
            $emailcontent = $emailtemplate->content;

            $emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
            $emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
            $emailcontent = str_replace('{logo}', $logo, $emailcontent);
            $emailcontent = str_replace('{customername}', $request->cust_firstname . ' ' . $request->cust_lastname, $emailcontent);
            $emailcontent = str_replace('{email}', $request->cust_email, $emailcontent);
            $emailcontent = str_replace('{myaccounturl}', $myaccounturl, $emailcontent);
            $emailcontent = str_replace('{faqurl}', $faqurl, $emailcontent);
            $custemail = $request->cust_email;
            try
            {
                Mail::to($custemail)->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
            }catch(\Throwable $e){
                Log::info('Welcome email is failed.');
                Log::info('Error :: ');
                Log::error($e->getMessage());
            }
        }

        return redirect('login')->with('success', __('messages.register_success'));
    }

    /**
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'cust_firstname' => ['required', 'string', 'max:50'],
            'cust_lastname' => ['required', 'string', 'max:50'],
            'cust_username' => ['required', 'string', 'max:100', 'unique:customer_master,cust_username'],
            'cust_email' => ['required', 'string', 'email', 'max:100', 'unique:customer_master,cust_email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [], [
            'cust_firstname' => 'first name',
            'cust_lastname' => 'last name',
            'cust_username' => 'username',
            'cust_email' => 'email address',
        ]);
    }

    protected function create(array $data): Customer
    {
        $customer = new Customer;
        $customer->cust_firstname = $data['cust_firstname'];
        $customer->cust_lastname = $data['cust_lastname'];
        $customer->cust_username = $data['cust_username'];
        $customer->cust_email = $data['cust_email'];
        $customer->cust_password = Hash::make($data['password']);
        $customer->cust_status = 1;
        $customer->cust_type = 1;
        $customer->save();

        return $customer;
    }

    /**
     * Runs after the new customer is signed in.
     */
    protected function registered(Request $request, $customer)
    {
        // The storefront header reads the name from the session
        $request->session()->put('customer_name', $customer->full_name);
    }
}
