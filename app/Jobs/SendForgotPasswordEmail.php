<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Settings;
use App\Services\PasswordResets;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails a customer their password reset link (web: CustomerController::sendforgotemail), using email
 * template type 6.
 *
 * The link is made here, not before queueing: only the customer id is stored in the jobs table (and in
 * failed_jobs), never a working reset link, and the link's lifetime starts when the email is sent.
 */
class SendForgotPasswordEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = 60;

    /** The customer was deleted in the meantime: nothing to send */
    public $deleteWhenMissingModels = true;

    /** @param string $baseUrl address of the site the customer is on (the queue worker only knows APP_URL) */
    public function __construct(public Customer $customer, public string $baseUrl)
    {
    }

    public function handle(): void
    {
        $template = EmailTemplate::where(['template_type' => 6, 'status' => 1])->first();
        if (!$template || trim((string) $this->customer->cust_email) === '') {
            Log::warning('Forgot password email not sent: ' . ($template ? 'the customer has no email address' : 'no active email template (type 6)'), ['cust_id' => $this->customer->cust_id]);

            return;
        }

        $companyname = Settings::where('id', 1)->value('company_name') ?: config('app.name');

        $subject = str_replace('{companyname}', $companyname, $template->subject);
        $content = strtr($template->content, [
            '{companyname}' => $companyname,
            '{logo}' => '<img src="' . e($this->baseUrl . '/img/logo.png') . '">',
            '{customername}' => e($this->customer->full_name),
            '{resetpasswordlink}' => PasswordResets::linkHtml($this->customer, $this->baseUrl),
        ]);

        // sendNow: this job is already the queued step (TemplateMail would queue itself again).
        Mail::to($this->customer->cust_email)->sendNow(new TemplateMail($subject, $content));
    }
}
