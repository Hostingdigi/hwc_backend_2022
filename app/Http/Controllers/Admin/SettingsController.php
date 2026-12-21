<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Settings;
use Illuminate\Http\Request;

/**
 * Admin > Settings > Site Configuration (module 25): the single settings row (id 1).
 *
 * The site reads only the company details (name, address, phone, fax, GST no.) and the admin and
 * CC emails. The other columns are left from the old site and nothing reads them; the page keeps
 * them in a "Not used by the site" section of the view, now commented out (saving keeps their values). The database_* columns are not shown or saved
 * any more: the real connection is in .env, and the page showed the password in plain text.
 * Saving clears the cached site layout (FlushSiteLayoutCache), so the footer updates at once.
 */
class SettingsController extends Controller
{
    private const ID = 1;

    public function index()
    {
        return view('admin.settings.index', ['settings' => Settings::findOrFail(self::ID)]);
    }

    /** The {id} in the URL is ignored: there is one settings row. */
    public function update(Request $request, $id = null)
    {
        $settings = Settings::findOrFail(self::ID);

        foreach (['admin_email', 'cc_email', 'enquiries_email', 'bcc_email'] as $field) {
            $request->merge([$field => trim((string) $request->input($field))]);
        }

        $data = $request->validate([
            // Used by the site (invoices, emails, footer)
            'company_name' => ['required', 'string', 'max:150'], // also saved as "name" (150)
            'company_address' => ['required', 'string', 'max:2000'],
            'company_phone' => ['required', 'string', 'max:20'],
            'company_fax' => ['nullable', 'string', 'max:20'],
            'GST_res_no' => ['required', 'string', 'max:30'],
            'admin_email' => ['required', 'email', 'max:50'],
            'cc_email' => ['nullable', 'email', 'max:50'],
            // Not used by the site; kept valid for their columns
            'enquiries_email' => ['nullable', 'email', 'max:50'],
            'bcc_email' => ['nullable', 'email', 'max:50'],
            'site_path' => ['nullable', 'string', 'max:255'],
            'download_path' => ['nullable', 'string', 'max:255'],
            'date_format' => ['nullable', 'string', 'max:10'],
            'site_title' => ['nullable', 'string', 'max:100'],
            'notify_min_prod_qty' => ['nullable', 'integer', 'min:0'],
            'img_files_allowed_ext' => ['nullable', 'string', 'max:50'],
            'files_allowed_ext' => ['nullable', 'string', 'max:50'],
            'files_allowed_size' => ['nullable', 'string', 'max:20'],
            'files_allowed_h' => ['nullable', 'integer', 'min:0'],
            'files_allowed_w' => ['nullable', 'integer', 'min:0'],
            'price1' => ['nullable', 'integer', 'min:0'],
            'price2' => ['nullable', 'integer', 'min:0'],
            'price3' => ['nullable', 'integer', 'min:0'],
            'price4' => ['nullable', 'integer', 'min:0'],
            'noofnews' => ['nullable', 'integer', 'min:0'],
            'prod_weight' => ['nullable', 'numeric', 'min:0'],
        ], [], [
            'company_name' => 'company name',
            'company_address' => 'company address',
            'company_phone' => 'company phone',
            'company_fax' => 'company fax',
            'GST_res_no' => 'GST registration no.',
            'admin_email' => 'admin email',
            'cc_email' => 'CC email',
            'enquiries_email' => 'enquiries email',
            'bcc_email' => 'BCC email',
        ]);

        // The columns are NOT NULL: an emptied field is saved as '' or 0
        foreach ($data as $field => $value) {
            if ($value === null) {
                $data[$field] = in_array($field, ['notify_min_prod_qty', 'files_allowed_h', 'files_allowed_w', 'price1', 'price2', 'price3', 'price4', 'noofnews', 'prod_weight'], true) ? 0 : '';
            }
        }
        $data['name'] = $data['company_name'];

        $settings->forceFill($data)->save();

        return redirect('/admin/subadmin_settings')->with('success', 'Settings Successfully Updated!');
    }
}
