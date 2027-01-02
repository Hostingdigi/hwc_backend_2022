{{-- $promotions: the active slider banners, from HomeController --}}
@if(isset($promotions) && count($promotions) > 0)
	@php
		$slide = fn ($promotion) => str_replace(' ', '%20', (string) \App\Support\WebpImages::url('promotionsbanner', $promotion->EnBanimage,
			config('shop.img_url').'/uploads/promotionsbanner/'.$promotion->EnBanimage));
	@endphp
	{{-- the first slide is the largest picture of the page: fetch it before the styles ask for it --}}
	@push('preload')
	<link rel="preload" as="image" href="{{ $slide($promotions->first()) }}" fetchpriority="high">
	@endpush
	<section id="hero">
		<div id="heroCarousel" class="carousel slide carousel-fade" data-ride="carousel">
			<ol class="carousel-indicators" id="hero-carousel-indicators"></ol>
				<div class="carousel-inner">
					@php
						$x = 1;
					@endphp
					@foreach($promotions as $promotion)
						<!-- Slide 1 -->
						@php
							if($promotion->ban_link !='' && $promotion->ban_link !='#'){
								$link = $promotion->ban_link;
								$target = "_blank";
								}
							else{
								$link = "#";
								$target = "";
								}
						@endphp
						
						<div class="carousel-item @if($x == 1) active @endif" style="background-image: url({{ $slide($promotion) }})">
							<a href="{{$link}}" target="{{$target}}" aria-label="{{ trim((string) $promotion->ban_name) ?: 'Promotion' }}">
								<div class="carousel-container">
									<!--<div class="container">
										<div class="animate__animated animate__fadeInDown text-center banner1"><img src="{{ url('img/banner/24hr.png') }}" alt="" class="" style=" margin-top:-100px;"></div>
										<h2 class="animate__animated animate__fadeInUp text-center mx-auto">{{ $promotion->ban_name }}</h2>
										@if($promotion->ban_caption)									
											<h4 class="animate__animated animate__fadeInUp text-center mx-auto text-white">{!! $promotion->ban_caption !!}</h4>									
										@endif
										<a href="{{ $promotion->ban_link }}" class="btn-get-started animate__animated animate__fadeInUp scrollto mx-auto text-center bannerButton{{ $x }}">SHOP NOW</a>
									</div> -->
								</div>
							</a>
						</div>
						
						@php
							++$x;
						@endphp
					@endforeach
				</div>
				<a class="carousel-control-prev" aria-label="Previous slide" href="#heroCarousel" role="button" data-slide="prev">
				<span ><img src="{{ url('img/back.svg') }}" width="40" height="40" data-sized alt=""></span></a>
				<a class="carousel-control-next" aria-label="Next slide" href="#heroCarousel" role="button" data-slide="next">
				<span ><img src="{{ url('img/next.svg') }}" width="40" height="40" data-sized alt=""></span></a>
		</div>
	</section>
	<!-- End Hero -->
@endif