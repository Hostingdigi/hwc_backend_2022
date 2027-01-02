<!-- Footer section -->
<section class="footer-section mt-5">
	<div class="container addBg">
		<div class="row " style="margin:0;">
			<div class="col-md-8" style="margin:0; padding:0;">
			<div class="emailbox"><span class="emailadj"><img src="{{ url('img/mail.png') }}" {!! \App\Support\ImageSize::attributes(url('img/mail.png')) !!} alt=""> {{ $topBar['settings']['admin_email'] }}</span><img src="{{ url('img/banner/bg-content.png') }}" {!! \App\Support\ImageSize::attributes(url('img/banner/bg-content.png')) !!} alt="" class="imagehide"></div>
			</div>
			<div class="col-md-4" style="margin:0; padding:0;">
				<div class="phonebox"><span class="phoneadj"><img src="{{ url('img/phone.png') }}" {!! \App\Support\ImageSize::attributes(url('img/phone.png')) !!} alt=""><a href="{{ $topBar['settings']['phone_link'] }}" style="color:inherit;">{{ $topBar['settings']['company_phone'] }}</a></span></div>
			</div>
		</div>
	</div>
	<div class="container mb-5">
		<div class="row mt-5">				
			<div class="col-md-7">					
				<div class="row">
					@foreach($footerBar['menus'] as $footermenu)
					<div class="col-lg-4 col-sm-6">
						<div class="footer-widget about-widget">									
							@if(count($footermenu['sub_menus']) > 0) 
								<h2>{{ $footermenu['title'] }}:</h2>
								<hr style="width:50px; float:left; border-bottom:4px solid #000;"></hr>
								<p style="clear:both;">
									@foreach($footermenu['sub_menus'] as $footersubmenu)
									<div><a href="{{ url((auth()->check() && $footersubmenu['url'] == 'login') ? 'personalinfo' : $footersubmenu['url']) }}">
										{{ (auth()->check() && $footersubmenu['url'] == 'login' ? 'My Account' : $footersubmenu['title']) }}</a></div>
									@endforeach
								</p>										
							@endif	
						</div>
					</div>
					@endforeach	
				</div>
			</div>
				
			<div class="col-md-5">
				<div class="row">
					<div class="col-lg-4 col-sm-6">
				<div class="footer-widget about-widget">
				<h2 class="find22">FIND US ON :</h2>
				<hr style="width:50px; float:left; border-bottom:4px solid #000;"></hr>
				<p style="clear:both;">
					@foreach($footerBar['socialMedia'] as $sociallink)
						@php
							$icon = \App\Models\Socialmedia::ICONS[$sociallink->id] ?? null;
						@endphp
						@if($icon)
							<div class="socialicons"><a href="{{ $sociallink->sociallink }}" target="_blank" rel="noopener" title="{{ $sociallink->name }}">@if(isset($icon['image']))<img src="{{ url('/images/'.$icon['image']) }}" {!! \App\Support\ImageSize::attributes(url('/images/'.$icon['image'])) !!} alt="{{ $sociallink->name }}">@else<i class="{{ $icon['class'] }}"></i>@endif</a></div>
						@endif
					@endforeach	
						
					<!--div><img src="{{ url('img/ari.jpg') }}" alt="Ariba Network" class="findus"></div-->
				</p>
				</div>
			</div>

			<div class="col-lg-8 col-sm-6">
				<div class="footer-widget about-widget">
					<h2>JOIN OUR MAILING LIST</h2>
					<hr style="width:50px; float:left; border-bottom:4px solid #000;"></hr>
					<p style="clear:both;">
						<div>Get our exclusive offers and promotions delivered to your inbox.</div>
						<div id="subscribemsg" style="display:none;"></div>
						<div class="input-group mt-3">
							<input type="email" name="subscribe_email" id="subscribe_email" class="form-control" placeholder="Enter your email id" aria-label="Text input with dropdown button">
							<div class="input-group-append">
							<button class="btn btn-outline-secondary textcolorbut bg-dark" id="subscribe" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">Submit</button>
							</div>
						</div>
						<div class="mt-3">We accept Payment by :</div>	
							<div class="cardpayment mt-3"><img src="{{ url('img/payments.webp') }}" width="160" height="36" data-sized alt=""></div>
					</p>
				</div>
			</div>
		</div>
	</div>
</div>
	</div>
	<div class="social-links-warp bg-dark">
		<div class="container">
			<p class="text-white text-center mt-3">&copy;<script>document.write(new Date().getFullYear());</script> HardwareCity Singapore. All rights reserved.</p>
		<div class="mx-auto text-center text-white footerText mb-3">
			@foreach($footerBar['bottomMenus'] as $bottommenu)
				<span><a href="{{ url('/'.$bottommenu->UniqueKey) }}" class="siteLink">{{ $bottommenu->EnTitle }}</a></span> |
			@endforeach
			<span><a href="https://blogs.hardwarecity.com.sg/" class="siteLink" target="_blank" rel="noopener">Blog</a></span>
		</div>
		</div>
	</div>
</section>
@include('sidenav')