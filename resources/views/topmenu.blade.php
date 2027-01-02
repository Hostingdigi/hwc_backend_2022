<!-- Header section -->
<header class="header-section">
	<div class="header-top">
		<div class="container">
			<div class="row">
				<div class="col-lg-4 text-center text-lg-left logoAdj">
					<!-- logo -->
					<a href="{{ url('/') }}" class="site-logo">
						<img src="{{ asset('front/img/logo.png') }}" {!! \App\Support\ImageSize::attributes(asset('front/img/logo.png')) !!} alt="HardwareCity home" class="">
					</a>
				</div>
				<div class="col-xl-6 col-lg-5">
					<form class="header-search-form" action="{{ url('search') }}" method="get">
						<input type="text" placeholder="Search on HardwareCity ...." name="searchkey" required @if(isset($searchkey)) value="{{ $searchkey }}" @endif>
						<button type="submit"><i class="flaticon-search"></i><span  style="font-size: 14px; padding-left: 5px;  position: relative; top: -4px; padding-right: 4px;">SEARCH</span></button>
					</form>
				</div>
				<div class="col-xl-2 col-lg-5 pr-0 usAdj">
					<div class="user-panel">
						<div class="topicons">
							<span class="badge badge-pill black" id="cartcount">@if($topBar['cart_count'] > 0){{ $topBar['cart_count'] }}@endif</span>
							<a aria-label="Cart" href="{{ url('cart') }}"><i class="fa fa-shopping-cart shopppingcartIcon" aria-hidden="true" ></i></a>
						</div>
						<div class="topicons">
							<a aria-label="Favourites" href="{{ url(auth()->check() ? 'favourite-products' : 'login') }}">
								<i class="fa fa-heart-o heartIcontop" aria-hidden="true" ></i>
							</a>
						</div>
						<div class="topicons">
							<a aria-label="My account" href="{{ auth()->check() ? url(!session()->has('punchout') ? 'orders' : 'personalinfo') : url('login') }}" class="text-sm text-gray-700 underline">
								<i class="fa fa-user userIcontop" aria-hidden="true"></i>
							</a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<div class="container-fulid" style="background-color:#000;">
		<div class="row topSocial">
					<div class="col-xl-2 col-lg-5 pr-0 usAdj-hide">
					<div class="user-panel">
						<div class="topicons">
							<span class="badge badge-pill mobile black" id="mcartcount">@if($topBar['cart_count'] > 0){{ $topBar['cart_count'] }}@endif</span>
							<a aria-label="Cart" href="{{ url('/cart') }}"><i class="fa fa-shopping-cart shopppingcartIcon" aria-hidden="true" ></i></a>
						</div>
						<div class="topicons">
							@if(auth()->check())
								<a aria-label="Favourites" href="{{ url('favourite-products') }}">
							@else
								<a aria-label="Favourites" href="{{ url('login') }}">
							@endif
							<i class="fa fa-heart-o heartIcontop" aria-hidden="true" ></i></a>
						</div>
						<div class="topicons">
							@if(auth()->check())
								<a aria-label="My account" href="{{ url('orders') }}" class="text-sm text-gray-700 underline">
							@else
								<a aria-label="My account" href="{{ url('login') }}" class="text-sm text-gray-700 underline">
							@endif
							<i class="fa fa-user userIcontop" aria-hidden="true"></i></a>
						</div>
						@if($topBar['settings'])
						<div class="topicons hidedesk">								
							<a aria-label="Call us" href="{{ $topBar['settings']['phone_link'] }}" class="text-sm text-gray-700 underline">
							<i class="fa fa-phone-square userIcontop" aria-hidden="true"></i></a>
						</div>
						<div class="topicons hidedesk">								
							<a aria-label="Email us" href="mailto:{{ $topBar['settings']['admin_email'] }}" class="text-sm text-gray-700 underline">
							<i class="fa fa-envelope userIcontop" aria-hidden="true"></i></a>
						</div>
						@endif
					</div>
				</div>
				</div>			
		<div class="row hidemob">
			<div class="container">
				<div class="row">
					<div class="col-12">							
						<div class="usernewtext">							
						@auth
							Hi {{ auth()->user()->full_name }}!
						@else
							Hi Guest!
						@endauth
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<nav class="main-navbar" id="mainnavbar">
		<div class="container">
			<!-- menu -->
			<div class="row">
			<div class="col-12">
			<ul class="main-menu">	
				@php
					$topMenuType = [
						'types' => 'by_category_nav',
						'brands' => 'by_brand_nav'
					];
				@endphp
				@foreach($topBar['main_menus'] as $menu)
				<li>
					<a aria-label="Email us" href="{{ isset($topMenuType[$menu->UniqueKey]) ? 'javascript:(0);' : url($menu->UniqueKey) }}" id="{{$topMenuType[$menu->UniqueKey] ?? 'topMenu_'.($menu->UniqueKey)}}" 
						style="text-transform:uppercase;">{{ $menu->EnTitle }} 
						<i class="fa fa-caret-down {{ isset($topMenuType[$menu->UniqueKey]) ? '' : 'd-none'}}" aria-hidden="true" style="color:#ffff00"></i>
					</a>
				</li>
				@endforeach	
			</ul>
			</div>
			</div>
		</div>
	</nav>
</header>
<!-- Header section end -->
<div id="feedback-link" class="" role="button" tabindex="0" style="margin: auto 1px 1px auto; padding: 0px; border-style: solid; border-width: 0px; font-style: normal; font-weight: normal; font-variant: normal; list-style: outside none none; letter-spacing: normal; line-height: normal; text-decoration: none; vertical-align: baseline; white-space: normal; word-spacing: normal; background-repeat: repeat-x; background-position: left bottom; background-color: transparent; border-color: transparent; width: 1px; height: 228px; cursor: pointer; display: block; z-index: 107158; position: fixed; inset: 0px 0px auto auto;">
<a aria-label="Email us" href="{{ url('/feedback') }}"><img src="{{ url('img/feedback_icon_img.png') }}" {!! \App\Support\ImageSize::attributes(url('img/feedback_icon_img.png')) !!} id="feedback" alt="Feedback" class="LPMimage" style="margin: 0px; padding: 0px; border-style: none; border-width: 0px; font-style: normal; font-weight: normal; font-variant: normal; list-style: outside none none; letter-spacing: normal; line-height: normal; text-decoration: none; vertical-align: baseline; white-space: normal; word-spacing: normal; position: absolute; top: 228px; left: -26px; z-index: 600;"></a>
</div>