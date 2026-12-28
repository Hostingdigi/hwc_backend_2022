<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\SendForgotPasswordEmail;
use App\Models as HWCModel;
use App\Models\Bannerads;
use App\Models\Country;
use App\Models\Customer;
use App\Models\FavouriteProducts;
use App\Models\Order;
use App\Models\OrderDeliveryDetails;
use App\Models\OrderDeliveryInfo;
use App\Models\OrderDetails;
use App\Models\OrderMaster;
use App\Models\Product;
use App\Models\UserLoggedDevices;
use App\Rules\StrongPassword;
use App\Services\PasswordResets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    private const RESET_LINK_INVALID = 'This password reset link has expired or was already used. Please enter your username or email to get a new link.';

    public function index()
    {
        $countries = Country::active()->orderBy('countryname')->get();
        return view('public/Customer.register', compact('countries'));
    }
    
    public function store(Request $request)
    {
        $request->validate(['cust_password' => ['required', 'string', new StrongPassword]]);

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
        $customerid = $customer->cust_id;

        Auth::guard('web')->login($customer);
        Session::put('customer_name', $request->cust_firstname . ' ' . $request->cust_lastname);

        $settings = HWCModel\Settings::where('id', '=', '1')->first();
        $adminemail = $settings->admin_email;
        $companyname = $settings->company_name;

        $replyto = $adminemail;
        $subject = "Forgot Password | " . $companyname;

        $logo = url('/') . '/img/logo.png';
        $logo = '<img src="' . $logo . '">';

        $myaccounturl = url('/') . '/customer/personalinfo';
        $faqurl = url('/') . '/faq';

        $emailsubject = $emailcontent = '';
        $emailtemplate = HWCModel\EmailTemplate::where('template_type', '=', '1')->where('status', '=', '1')->first();

        if ($emailtemplate) {
            $emailsubject = $emailtemplate->subject;
            $emailcontent = $emailtemplate->content;

            $emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
            $emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
            $emailcontent = str_replace('{logo}', $logo, $emailcontent);
            $emailcontent = str_replace('{customername}', $request->cust_firstname . ' ' . $request->cust_lastname, $emailcontent);
            $emailcontent = str_replace('{email}', $request->cust_email, $emailcontent);
            $emailcontent = str_replace('{myaccounturl}', $myaccounturl, $emailcontent);
            $emailcontent = str_replace('{faqurl}', $faqurl, $emailcontent);

            $headers = 'From: ' . $companyname . ' ' . $adminemail . '' . "\r\n";
            $headers .= 'Reply-To: ' . $adminemail . "\r\n";
            $headers .= 'X-Mailer: PHP/' . phpversion();
            $headers .= "MIME-Version: 1.0\r\n";
            $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";

            #@mail($request->cust_email, $emailsubject, $emailcontent, $headers);
            $custemail = $request->cust_email;
            Mail::to($custemail)->send(new \App\Mail\TemplateMail($emailsubject, $emailcontent));
        }

        /*$emailids = $custemail;

        $data = array( 'replytoemail' => $replyto, 'subject' => $subject, 'content' => $content);

        Mail::send('public/Emails.verify', $data, function ($m) use ($data, $emailids, $companyname, $custname)  {
        $m->from($data['replytoemail'], $companyname);
        $m->replyTo($data['replytoemail'], $companyname);
        //$m->bcc('balamurugan@webneo.in', '');
        $m->to($emailids, $custname);
        $m->subject($data['subject']);
        }); */

        return redirect('/customer/dashboard')->with('success', 'Account Successfully Created!');

    }
    public function chkcustomerexist(Request $request)
    {
        $email = $request->email;
        $exist = 0;
        $customer = Customer::where('cust_email', '=', $email)->get();
        if (count($customer) > 0) {
            $exist = 1;
        }
        echo $exist;
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $orders = [];
        $customerid = auth()->id();
        $groupadmin = $user->group_admin;
        $customertype = $user->cust_type;
        if ($customerid > 0) {
            if ($id == 'dashboard' || $id == 'personalinfo') {
                $customer = HWCModel\Customer::where('cust_id', '=', $customerid)->first();
                return view('public/Customer.dashboard', compact('customer', 'id'));
            } else if ($id == 'address') {
                $customer = HWCModel\Customer::where('cust_id', '=', $customerid)->first();
                $countries = HWCModel\Country::where('country_status', '=', '1')->where('phonecode', '>', '0')->orderBy('countryname', 'ASC')->get();
                return view('public/Customer.address', compact('customer', 'id', 'countries'));
            } else if ($id == 'myorders') {
                $orders = HWCModel\OrderMaster::where(['user_id' => $customerid, 'order_type' => 1, 'is_fulfilled' => 1])->where('order_status', '>', '0')->orderByDesc('order_id')->paginate(10);
                return view('public/Customer.myorders', compact('id', 'orders'));
            } else if ($id == 'pendingorders') {
                $orders = HWCModel\OrderMaster::where(['user_id' => $customerid, 'order_type' => 1, 'is_fulfilled' => 1, 'order_status' => 0])->orderByDesc('order_id')->paginate(10);
                return view('public/Customer.pendingorders', compact('id', 'orders'));
            } else if ($id == 'quotations') {
                $groupcustomers[] = $customerid;
                if ($groupadmin == 1) {
                    $groupmembers = HWCModel\Customer::where('cust_type', '=', $customertype)->where('cust_id', '!=', $customerid)->where('cust_status', '=', '1')->select('cust_id')->get();
                    if ($groupmembers) {
                        foreach ($groupmembers as $groupmember) {
                            $groupcustomers[] = $groupmember->cust_id;
                        }
                    }
                }

                $orders = HWCModel\OrderMaster::whereIn('user_id', $groupcustomers)->where('order_type', '=', '2')->orderBy('order_id', 'desc')->paginate(10);
                return view('public/Customer.quotations', compact('id', 'orders', 'groupadmin'));
            } else if ($id == 'changepassword') {
                return view('public/Customer.changepassword', compact('id'));
            } else if (in_array($id, ['favouriteproducts', 'favourite-products'], true)) {
                // Old URLs /customer/favouriteproducts (and the hyphenated form); the page is UserController::favouriteProducts()
                return redirect('favourite-products', 301);
            }
        } else {
            return redirect('/login');
        }
    }

    public function login()
    {
        return view('public/Customer.login');
    }

    
    public function forgotpassword()
    {
        return view('frontend.customer.forgotpassword');
    }

    /** Emails a password reset link (queued: App\Jobs\SendForgotPasswordEmail). At most 3 an hour for each customer. */
    public function sendforgotemail(Request $request)
    {
        // Without this an empty value would match the customers that have no username
        $request->validate(['cust_email' => 'required|string|max:255'], ['cust_email.required' => 'Please enter your username or email address.']);

        $login = $request->input('cust_email');
        $customer = Customer::where('cust_username', $login)->orWhere('cust_email', $login)->first();

        if (!$customer) {
            return redirect('/forgotpassword')->withInput($request->only('cust_email'))->with('message', 'Invalid Username / Email!');
        }

        if ($minutes = PasswordResets::minutesToWait($customer)) {
            return redirect('/forgotpassword')->with('message', 'We have already sent ' . PasswordResets::MAX_PER_HOUR . ' reset links to your registered email. Please check your inbox and spam folder, or try again in '
                . $minutes . ' ' . ($minutes === 1 ? 'minute' : 'minutes') . '. If you need help, contact our support team at it@hardwarecity.com.sg');
        }

        SendForgotPasswordEmail::dispatch($customer, url('/'));

        return redirect('/forgotpassword')->with('success', 'A password reset link has been sent to your registered email!');
    }

    public function resetpassword(Request $request, $token)
    {
        // Expired or used links are refused here, before a new password is typed. Checked again on submit
        $email = (string) $request->string('email');
        if (!PasswordResets::isValid($email, (string) $token)) {
            return redirect('/forgotpassword')->with('message', self::RESET_LINK_INVALID);
        }

        return view('frontend.customer.resetpassword', compact('token', 'email'));
    }

    public function updateresetpassword(Request $request)
    {
        // Used to change the password of whatever customer id the form posted,
        // with no token. Now the emailed single-use token must match.
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'new_password' => ['required', 'string', new StrongPassword, 'same:confirm_password'],
        ]);

        if (!PasswordResets::reset($request->email, $request->token, $request->new_password)) {
            return redirect('/forgotpassword')->with('message', self::RESET_LINK_INVALID);
        }

        $customer = Customer::where('cust_email', $request->email)->first();
        UserLoggedDevices::where('user_id', $customer->cust_id)->delete();
        return redirect('/login')->with('success', 'Password Successfully Changed! Please login and continue!');
    }

    public function trackorder($orderid, $trackingno)
    {
        $trackingnumber = $authkey = '';
        $id = 'myorders';
        $orderdate = '';

        if (isset($trackingno)) {
            $trackingnumber = $trackingno;

            $chktracking = OrderDeliveryInfo::where('ship_tracking_number', '=', $trackingnumber)->count();
            $ninja = new Order;
            if ($chktracking > 0) {
                if (Session::has('ninja_authkey')) {
                    $authkey = Session::get('ninja_authkey');
                } else {
                    $authkey = $ninja->getAuthKey();
                }

                if ($authkey) {
                    $ninja->TrackOrder($authkey, $trackingnumber);
                }
            } else {
                return redirect('trackorder/' . $orderid)->with('message', 'Invalid Tracking Number');
            }
        }

        $orders = OrderMaster::where('order_id', '=', $orderid)->select('created_at')->first();
        if ($orders) {
            $orderdate = $orders->created_at;
        }
        return view('public/Customer.trackorder', compact('orderid', 'id', 'orderdate'));
    }

    public function orderdeliveryinfo($orderid)
    {
        $orderdate = '';
        $orders = OrderMaster::where('order_id', '=', $orderid)->first();
        $orderdetails = OrderDetails::where('order_id', '=', $orderid)->get();
        $orderdeliverydetails = OrderDeliveryDetails::where('order_id', '=', $orderid)->get();
        if ($orders) {
            $orderdate = $orders->created_at;
        }
        $id = 'myorders';
        return view('public/Customer.orderdeliveryinfo', compact('orders', 'id', 'orderdetails', 'orderid', 'orderdeliverydetails', 'orderdate'));
    }
}
