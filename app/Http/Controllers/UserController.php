<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models as HWCModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    public function myOrders(Request $request)
    {
        $user = $request->user();
        $orders = HWCModel\OrderMaster::where([['user_id', '=', $user->cust_id], ['order_status', '>', '0']])
            ->orderByDesc('order_id')->paginate(10);
        return view('frontend.customer.myorders', compact('orders'));
    }

    public function pendingOrders(Request $request)
    {
        $user = $request->user();
        $orders = HWCModel\OrderMaster::where(['user_id' => $user->cust_id, 'order_type' => 1, 'is_fulfilled' => 1, 'order_status' => 0])
            ->orderByDesc('order_id')->paginate(10);
        return view('frontend.customer.pendingorders', compact('orders'));
    }

    public function quotations(Request $request)
    {
        $user = $request->user();
        $groupcustomers[] = $user->cust_id;
        $groupadmin = $user->group_admin;
        $customertype = $user->cust_type;
        if ($groupadmin == 1) {
            $groupmembers = HWCModel\Customer::where('cust_type', '=', $customertype)->where('cust_id', '!=', $customerid)->where('cust_status', '=', '1')->select('cust_id')->get();
            if ($groupmembers) {
                foreach ($groupmembers as $groupmember) {
                    $groupcustomers[] = $groupmember->cust_id;
                }
            }
        }

        $orders = HWCModel\OrderMaster::whereIn('user_id', $groupcustomers)->where('order_type', 2)
            ->orderByDesc('order_id')->paginate(10);
        return view('frontend.customer.quotations', compact('orders', 'groupadmin'));
    }

    public function personalInfo(Request $request)
    {
        $customer = HWCModel\Customer::find(auth()->user()->cust_id);
        return view('frontend.customer.personalinfo', compact('customer'));
    }

    public function updatepersonalinfo(Request $request)
    {
        $user = $request->user();
        $dob = $request->input('accountDob', null);
        HWCModel\Customer::where('cust_id', $user->cust_id)
            ->update(['cust_firstname' => trim($request->cust_firstname), 'cust_lastname' => trim($request->cust_lastname), 'cust_dob' => !empty($dob) ? Carbon::parse($dob)->format('Y-m-d') : null]);
        return redirect()->back()->with('success', 'Your profile details have been updated successfully.');
    }

    public function address(Request $request)
    {
        $user = $request->user();
        $customer = HWCModel\Customer::where('cust_id', $user->cust_id)->first();
        $countries = HWCModel\Country::select('countryid as id', 'countryname as name', 'countrycode', 'phonecode')->where([['country_status', '=', 1], ['phonecode', '>', 0]])->orderBy('countryname')->get();
        return view('frontend.customer.address', compact('customer', 'countries'));
    }

    public function updateAddress(Request $request)
    {
        $user = $request->user();
        $phone = $request->cust_countrycode . $request->cust_phone;
        HWCModel\Customer::where('cust_id', $user->cust_id)->update(['cust_firstname' => $request->cust_firstname, 'cust_lastname' => $request->cust_lastname, 'cust_address1' => $request->cust_address1, 'cust_address2' => $request->cust_address2, 'cust_city' => $request->cust_city, 'cust_state' => $request->cust_state, 'cust_country' => $request->cust_country, 'cust_zip' => $request->cust_zip, 'cust_phone' => $phone, 'cust_company' => $request->cust_company, 'cust_countrycode' => $request->cust_countrycode]);
        return redirect()->back()->with('success', 'Your address have been updated successfully.');
    }

    public function changePassword(Request $request){
        return view('frontend.customer.changepassword');
    }

    public function updatePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'old_password' => ['required', 'string', 'current_password:web'],
            'new_password' => ['required', 'string', 'min:6', 'different:old_password'],
            'confirm_password' => ['required', 'same:new_password'],
        ], [
            'old_password.current_password' => 'Invalid Old Password!',
            'new_password.different' => 'The new password must be different from the old password.',
            'confirm_password.same' => 'The new password and confirm password do not match.',
        ]);

        // The change-password view shows session('failure'), not $errors
        if ($validator->fails()) {
            return redirect()->back()->with('failure', $validator->errors()->first());
        }

        /** @var HWCModel\Customer $user */
        $user = $request->user();

        // Not trimmed: login checks the password exactly as typed
        $user->forceFill(['cust_password' => Hash::make($request->new_password)])->save();

        // Sign out every other device: CheckStatus logs out sessions flagged is_log_off.
        // This session stays signed in.
        HWCModel\UserLoggedDevices::where([
            ['user_id', '=', $user->cust_id],
            ['session_id', '!=', $request->session()->getId()],
        ])->update(['is_log_off' => 1]);

        return redirect()->back()->with('success', 'Your password has been changed successfully. You have been logged out of all other devices.');
    }
}
