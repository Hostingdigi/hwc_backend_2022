<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use App\Models\Bannerads;
use App\Models\Country;
use App\Models\EmailTemplate;
use App\Models\PageContent;
use App\Models\Product;
use App\Models\ProductOptions;
use App\Models\Settings;
use App\Models\Subscriber;
use App\Models as HWCModel;
use App\Services\SiteLayout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;
use App\Mail\DynamicEmail;
use Illuminate\Support\Facades\Log;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    /*public function __construct()
    {
    $this->middleware('auth');
    }*/

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        $favproducts = getFavProductsIds();
        $bannerads = HWCModel\Bannerads::select('Video','ban_link','EnBanimage','ban_name')->onPage('home')->get();
		$promoitems = HWCModel\Product::select('Id','EnName','Image','Price','Quantity','UniqueKey','enquiryProduct','onlineExclusive')->where(['IsPromotion' => 1,'ProdStatus' => 1])->ofActiveBrand()
            ->visibleToPunchout()
            ->where('Quantity', '>', '0')->orderByRaw('RAND()')->take(12)->get();
	    $homecategories = HWCModel\Category::selectRaw('TypeId, Image, LOWER(UniqueKey) as UniqueKey, EnName')
            ->where(['TypeStatus' => 1,'offerCategory' => 1,'ParentLevel' => 0])
            // Sub categories and their sub categories, loaded up front; their product counts are added below
            ->with(['children' => function ($query) {
                    $query->select('TypeId', 'ParentLevel')
                        ->where('TypeStatus', 1)
                        ->orderBy('EnName')
                        ->with(['children' => fn ($sub) => $sub->select('TypeId', 'ParentLevel')
                            ->where('TypeStatus', 1)]);
            }])
            ->orderBy('DisplayOrder')->skip(0)->take(8)->get();
	    $this->addProductCounts($homecategories);
	    $homebrands = HWCModel\Brand::selectRaw('Image, LOWER(UniqueKey) as UniqueKey, EnName')->where(['BrandStatus' => '1','ParentLevel' => '0','PopularBrand' => '1'])->visibleToPunchout()->orderBy('DisplayOrder')->skip(0)->take(18)->get();
	    // The first two active banners (one query): one above the brands, one below
	    $homebanners = HWCModel\MastheadImage::select('ban_link','EnBanimage','ban_name')->shown()->take(2)->get();
	    [$homeban1, $homeban2] = [$homebanners->get(0), $homebanners->get(1)];
	    // The slider at the top (banner.blade.php): all active promotion banners
	    $promotions = HWCModel\Promotions::select('ban_id', 'ban_name', 'ban_link', 'EnBanimage', 'ban_caption')->shown()->get();
		$welcomecontent = HWCModel\PageContent::select('banner_image', 'ChContent')->where(['page_link' => 'about-hardwarecity','display_status' => '1'])->first();

        return view('frontend.index', compact('favproducts', 'bannerads', 'promoitems', 'homecategories', 'homebrands', 'homeban1', 'homeban2', 'promotions', 'welcomecontent'));
    }

    /**
     * products_count of each category and sub category: the products shown in it. One query for all of
     * them (one per category took seconds on the products table), kept for 10 minutes.
     */
    private function addProductCounts($categories): void
    {
        $counts = Cache::remember('home:category-counts', 600, fn () => HWCModel\Product::where('ProdStatus', 1)->ofActiveBrand()
            ->selectRaw('Types, count(*) as total')->groupBy('Types')->pluck('total', 'Types')->all());

        $add = function ($list) use (&$add, $counts) {
            foreach ($list as $category) {
                $category->setAttribute('products_count', (int) ($counts[$category->TypeId] ?? 0));
                if ($category->relationLoaded('children')) {
                    $add($category->children);
                }
            }
        };
        $add($categories);
    }

    public function staticpages($urlkey)
	{
		$staticpage = PageContent::where('UniqueKey', $urlkey)->where('display_status', PageContent::ACTIVE)->first(); // an in-active or deleted page shows "page not found"

		if($staticpage && strtolower($staticpage->UniqueKey) !== 'page-not-found')
		{
			if(in_array($urlkey,['contact-us', 'contact']))
			{
				$bannerads = Bannerads::onPage('contact-us')->get();
				$bladeFile = 'frontend.contact-us';
				$compactData = compact('bannerads');
			} elseif($urlkey == 'feedback') {
				$bannerads = Bannerads::onPage('feedback')->get();
				$bladeFile = 'frontend.feedback';
				$compactData = compact('bannerads');
			} elseif(strtolower($urlkey) == 'site-map') {
				return $this->sitemap($staticpage);
			} else {
				$bannerads = Bannerads::onPage($urlkey)->get();
				$bladeFile = 'frontend.staticpages';
				$compactData = compact('staticpage', 'bannerads');
			}

			return view($bladeFile, $compactData);
		}

		return $this->pageNotFound();
	}

    /** The Site Map page (/site-map): links to every page in a menu, category and brand. */
    private function sitemap(PageContent $staticpage)
    {
        // The footer menus are the groups; menu pages that are in none of them go under "More"
        $groups = SiteLayout::footerMenus()
            ->map(fn ($menu) => ['title' => $menu['title'], 'pages' => array_column($menu['sub_menus'], 'title', 'url')])
            ->filter(fn ($group) => $group['pages']);

        $listed = $groups->flatMap(fn ($group) => array_keys($group['pages']))->push($staticpage->UniqueKey)->all();
        $more = SiteLayout::header()['main_menus']->concat(SiteLayout::bottomMenus())
            ->pluck('EnTitle', 'UniqueKey')->except($listed)->all();

        return view('frontend.sitemap', [
            'staticpage' => $staticpage,
            'pageGroups' => $more ? $groups->push(['title' => 'MORE', 'pages' => $more]) : $groups,
            'categories' => SiteLayout::categories(),
            // A category with sub categories opens their list, any other its products
            'categoryUrl' => fn ($category) => url((collect($category['subcategories'] ?? [])->isNotEmpty() ? 'categories/' : 'category/') . rawurlencode($category['unique_key'])),
            'brands' => HWCModel\Brand::select('EnName', 'UniqueKey')->where('BrandStatus', HWCModel\Brand::ACTIVE)
                ->where('UniqueKey', '!=', '')->visibleToPunchout()->orderBy('EnName')->get(),
        ]);
    }

    public function newslettersubscribe(Request $request)
    {
		if(!$request->filled('email')) return response()
			->json(['status' => false, 'message' => __('messages.email_required'), 'data' => null]);

		$email = $request->email;
		
		$chkexist = Subscriber::where(['email' => $email, 'status' => 1])->first();
			
		if($chkexist) return response()->json(['status' => false, 'message' => 'Email address is already subscribed.', 'data' => null]);
            				
		Subscriber::create(['email' => $email]);
		$settings = Settings::where('id', 1)->first();

		$adminemail = $settings->admin_email;
		$companyname = $settings->company_name;
		
		$logo = '<img src="'.url('img/logo.png').'">';		
		$unsubscribeurl = '<a href="'.url('unsubscribe/'.base64_encode($email)).'">Unsubscribe</a>';
		
		$emailsubject = $emailcontent = '';
		$emailtemplate = EmailTemplate::where(['template_type' => 8, 'status' => 1])->first();
		
		if($emailtemplate)
		{
			$emailsubject = $emailtemplate->subject;
			$emailcontent = $emailtemplate->content;
			
			$emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
			$emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
			$emailcontent = str_replace('{logo}', $logo, $emailcontent);					
			$emailcontent = str_replace('{unsubscribeurl}', $unsubscribeurl, $emailcontent);

			try {
				Mail::to($email)->send(new DynamicEmail($emailsubject,$emailcontent));
			} catch (\Throwable $e) {
				Log::error('Newsletter Subscription Email Error: ' . $e->getMessage());
			}
		}
		
		return response()->json(['status' => true, 'message' => 'Thanks for your subscription!.', 'data' => null]);
	}

    public function unsubscribe($email)
    {
	    if($email) Subscriber::where('email', base64_decode($email))->update(['status' => '0']);
	    return redirect('/')->with('success', 'Successfully Unsubscribed!');
	}

    public function contactus(Request $request)
    {
		// Google reCaptcha secret key
        if (app()->environment(['production','staging']) && !empty(config('app.google_captcha_secret'))) {
            if (empty($request->captcha_response)) return redirect('contact-us')->with('message', 'Captcha verification failed, please try again.');
            $verifyResponse = file_get_contents('https://www.google.com/recaptcha/api/siteverify?secret=' . config('app.google_captcha_secret') . '&response=' . $request->captcha_response);
            $responseData = json_decode($verifyResponse);
            if (empty($responseData->success)) return redirect('contact-us')->with('message', 'Captcha verification failed, please try again.');
        }
		
		$email = $request->email;
		$name = $request->name;
		$phone = $request->phone;
		$salutation = $request->salutation;
		$enquiry_type = $request->enquiry_type;
		$message = $request->message;

		if($request->filled('email'))
        {
			$settings = HWCModel\Settings::select('admin_email','company_name','cc_email')->where('id',1)->first();
			$adminemail = $settings?->admin_email;
			$companyname = $settings?->company_name;
			$ccemail = $settings?->cc_email;
						
			$logo = url('frontend/images/logo.png');
			$logo = '<img src="'.$logo.'">';
						
			$emailsubject = $emailcontent = '';
			$emailtemplate = HWCModel\EmailTemplate::select('subject','content')->where(['template_type' => 9, 'status' => 1])->first();
			
            if($emailtemplate)
            {
				$emailsubject = $emailtemplate->subject;
				$emailcontent = $emailtemplate->content;
				
				$emailsubject = str_replace('{companyname}', $companyname, $emailsubject);
				$emailsubject = str_replace('{enquiry_type}', $enquiry_type, $emailsubject);
				$emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
				$emailcontent = str_replace('{logo}', $logo, $emailcontent);					
				$emailcontent = str_replace('{name}', $name, $emailcontent);
				$emailcontent = str_replace('{email}', $email, $emailcontent);
				$emailcontent = str_replace('{phone}', $phone, $emailcontent);
				$emailcontent = str_replace('{salutation}', $salutation, $emailcontent);
				$emailcontent = str_replace('{enquiry_type}', $enquiry_type, $emailcontent);
				$emailcontent = str_replace('{message}', $message, $emailcontent);
				
                try{
                    Mail::send([],[], function($message) use ($adminemail, $emailsubject, $emailcontent) {
                        $message->to($adminemail)
                                ->subject($emailsubject)
                                ->from(config('mail.mailers.smtp.username'), config('app.name'))
                                ->html($emailcontent);
                    });
                }catch(Throwable $e){
                    Log::info('Contact US email failed to admin.');
                    Log::error($e->getMessage());
                    Log::info('User data:');
                    Log::info($request->all());
                }
                
                try{
                    if($ccemail != '') Mail::send([],[], function($message) use ($ccemail, $emailsubject, $emailcontent) {
                        $message->to($ccemail)
                                ->subject($emailsubject)
                                ->from(config('mail.mailers.smtp.username'), config('app.name'))
                                ->html($emailcontent);
                    });
                }catch(Throwable $e){
                    Log::info('Contact US email failed to ccemail.');
                    Log::error($e->getMessage());
                    Log::info('User data:');
                    Log::info($request->all());
                }
			}
			return redirect('contact-us')->with('success', 'Thank you for contacting us.');
		}
		return redirect('contact-us')->with('message', 'Please try again. Something went wrong.');
	}

    public function submitfeedback(Request $request)
    {
		// Google reCaptcha secret key
        if (app()->environment(['production','staging']) && !empty(config('app.google_captcha_secret'))) {
            if (empty($request->captcha_response)) return redirect('feedback')->with('message', 'Captcha verification failed, please try again.');
            $verifyResponse = file_get_contents('https://www.google.com/recaptcha/api/siteverify?secret=' . config('app.google_captcha_secret') . '&response=' . $request->captcha_response);
            $responseData = json_decode($verifyResponse);
            if (empty($responseData->success)) return redirect('feedback')->with('message', 'Captcha verification failed, please try again.');
        }

		$email = $request->email;
		$name = $request->name;
		$phone = $request->phone;		
		$message = $request->message;

		if($request->filled('email'))
        {
			$settings = HWCModel\Settings::select('admin_email','company_name','cc_email')->where('id', 1)->first();
			$adminemail = $settings?->admin_email;
			$companyname = $settings?->company_name;
			$ccemail = $settings?->cc_email;
						
			$logo = url('frontend/images/logo.png');
			$logo = '<img src="'.$logo.'">';
						
			$emailsubject = $emailcontent = '';
			$emailtemplate = HWCModel\EmailTemplate::select('subject','content')->where('template_type', '=', '11')->where('status', '=', '1')->first();
			if($emailtemplate)
            {
				$emailsubject = $emailtemplate?->subject;
				$emailcontent = $emailtemplate?->content;
				
				$emailsubject = str_replace('{companyname}', $companyname, $emailsubject);				
				$emailcontent = str_replace('{companyname}', $companyname, $emailcontent);
				$emailcontent = str_replace('{logo}', $logo, $emailcontent);					
				$emailcontent = str_replace('{name}', $name, $emailcontent);
				$emailcontent = str_replace('{email}', $email, $emailcontent);
				$emailcontent = str_replace('{phone}', $phone, $emailcontent);				
				$emailcontent = str_replace('{message}', $message, $emailcontent);
								
                try
                {
                    Mail::send([],[], function($message) use ($adminemail, $emailsubject, $emailcontent) {
                        $message->to($adminemail)
                                ->subject($emailsubject)
                                ->from(config('mail.mailers.smtp.username'), config('app.name'))
                                ->html($emailcontent);
                    });
                }catch(Throwable $e){
                    Log::info('Feedback email failed to admin.');
                    Log::error($e->getMessage());
                    Log::info('User data:');
                    Log::info($request->all());
                }
				
                try{
                    Mail::send([],[], function($message) use ($ccemail, $emailsubject, $emailcontent) {
                        $message->to($ccemail)
                                ->subject($emailsubject)
                                ->from(config('mail.mailers.smtp.username'), config('app.name'))
                                ->html($emailcontent);
                    });
                }catch(Throwable $e){
                    Log::info('Feedback email failed to ccemail.');
                    Log::error($e->getMessage());
                    Log::info('User data:');
                    Log::info($request->all());
                }
			}
		}
		return redirect('feedback')->with('success', 'Thank you for your feedback!');
	}

    public function prodPriceUpdate(Request $request)
    {
        $percent = Country::where('countryid', 189)->first()->taxpercentage;
        $percent = ($percent + 100) / 100;

        $allProducts = Product::where([['is_inclusive_tax', '=', 0], ['Price', '!=', 0]])->count();

        if ($allProducts == 0) {

            echo 'Done!';
            die();
        }

        $rang = range(1, ($allProducts + 1000), 1000);

        foreach ($rang as $rk => $r) {
            if (!empty($rang[$rk + 1])) {
                $products = Product::where('is_inclusive_tax', 0)->take($rang[$rk + 1])->get();

                foreach ($products as $prod) {
                    Product::where('Id', $prod->Id)->update([
                        'is_inclusive_tax' => 1,
                        'Price' => number_format(($prod->oldPrice * $percent), 2, '.', ''),
                    ]);
                }
            }
        }

        if (Product::where([['is_inclusive_tax', '=', 0], ['Price', '!=', 0]])->count() == 0) {
            echo 'Done!';
        } else {
            echo 'Not Completed. Try again';
        }
    }

    public function prodOptionPriceUpdate(Request $request)
    {
        $percent = Country::where('countryid', 189)->first()->taxpercentage;
        $percent = ($percent + 100) / 100;

        $allProducts = ProductOptions::where([['is_inclusive_tax', '=', 0], ['Price', '!=', 0]])->count();

        if ($allProducts == 0) {
            echo 'Done!';
            die();
        }

        $rang = range(1, ($allProducts + 1000), 1000);

        foreach ($rang as $rk => $r) {
            if (!empty($rang[$rk + 1])) {
                $products = ProductOptions::where('is_inclusive_tax', 0)->take($rang[$rk + 1])->get();

                foreach ($products as $prod) {
                    ProductOptions::where('Id', $prod->Id)->update([
                        'is_inclusive_tax' => 1,
                        'Price' => number_format(($prod->oldPrice * $percent), 2, '.', ''),
                    ]);
                }
            }
        }

        if (ProductOptions::where([['is_inclusive_tax', '=', 0], ['Price', '!=', 0]])->count() == 0) {
            echo 'Done!';
        } else {
            echo 'Not Completed. Try again';
        }
    }
}
