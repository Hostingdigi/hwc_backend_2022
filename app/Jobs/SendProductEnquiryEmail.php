<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\EmailTemplate;
use App\Models\ProductEnquiry;
use App\Models\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the admin about a product Q&A enquiry (web: ProductController::submitqa,
 * app: ProductMobileController::sendqa), using email template type 15.
 *
 * Runs on the database queue, so the customer doesn't wait on SMTP. The enquiry
 * is already saved in product_enquiries, so a failed send loses nothing: the
 * job is retried and then lands in failed_jobs.
 */
class SendProductEnquiryEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = 60;

    public function __construct(
        public ProductEnquiry $enquiry,
        public string $productName,
        public string $productCode,
        public bool $ccAdmin = true,
    ) {
    }

    public function handle(): void
    {
        $template = EmailTemplate::where(['template_type' => 15, 'status' => 1])->first();
        $settings = Settings::find(1);

        if (!$template || !$settings || $settings->admin_email == '') {
            return; // nothing to send with / to; the enquiry is still in the DB
        }

        $companyname = $settings->company_name;

        $subject = str_replace('{companyname}', $companyname, $template->subject);
        $content = strtr($template->content, [
            '{companyname}' => $companyname,
            '{logo}' => '<img src="' . url('frontend/images/logo.png') . '">',
            '{name}' => $this->enquiry->name,
            '{email}' => $this->enquiry->email,
            '{question}' => $this->enquiry->notes,
            '{productname}' => $this->productName,
            '{productcode}' => $this->productCode,
        ]);

        $mail = Mail::to($settings->admin_email);
        if ($this->ccAdmin && $settings->cc_email != '') {
            $mail->cc($settings->cc_email);
        }

        // sendNow: this job is already the queued step (TemplateMail would queue itself again).
        $mail->sendNow(new TemplateMail($subject, $content));
    }
}
