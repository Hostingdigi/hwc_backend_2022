@extends('layouts.app')
@section('content')
{{-- /site-map: built from the active pages, categories and brands (HomeController::sitemap) --}}
<style>
	.site-map h3 { font-size:20px; font-weight:700; margin:30px 0 15px; padding-bottom:8px; border-bottom:2px solid #f5fb01; }
	.site-map h4 { font-size:15px; font-weight:700; margin:0 0 6px; }
	.site-map ul { list-style:none; margin:0; padding:0; }
	.site-map ul ul { padding-left:16px; }
	.site-map li { line-height:1.7; }
	.site-map a:hover { color:#000; text-decoration:underline; }
	.site-map-columns { column-width:240px; column-gap:30px; }
	.site-map-group { break-inside:avoid; margin-bottom:20px; }
	.site-map-columns.categories .site-map-group { break-inside:auto; }
	.site-map-columns h4 { break-after:avoid; }
</style>
<div class="container site-map">
	<div class="section-title mt-5 mb-3">
		<h2>{{ $staticpage->EnTitle }}</h2>
	</div>
	{!! $staticpage->ChContent !!}

	<h3>Pages</h3>
	<div class="site-map-columns">
		@foreach($pageGroups as $group)
		<div class="site-map-group">
			<h4>{{ $group['title'] }}</h4>
			<ul>
				@foreach($group['pages'] as $key => $title)
				<li><a href="{{ url($key) }}">{{ $title }}</a></li>
				@endforeach
			</ul>
		</div>
		@endforeach
	</div>

	@if($categories->isNotEmpty())
	<h3>Categories</h3>
	<div class="site-map-columns categories">
		@foreach($categories as $category)
		<div class="site-map-group">
			<h4><a href="{{ $categoryUrl($category) }}">{{ $category['name'] }}</a></h4>
			@if($category['subcategories']->isNotEmpty())
			<ul>
				@foreach($category['subcategories'] as $sub)
				<li><a href="{{ $categoryUrl($sub) }}">{{ $sub['name'] }}</a>
					@if($sub['subcategories']->isNotEmpty())
					<ul>
						@foreach($sub['subcategories'] as $child)
						<li><a href="{{ $categoryUrl($child) }}">{{ $child['name'] }}</a></li>
						@endforeach
					</ul>
					@endif
				</li>
				@endforeach
			</ul>
			@endif
		</div>
		@endforeach
	</div>
	@endif

	@if($brands->isNotEmpty())
	<h3>Brands</h3>
	<ul class="site-map-columns">
		@foreach($brands as $brand)
		<li><a href="{{ url('brand/'.rawurlencode($brand->UniqueKey)) }}">{{ $brand->EnName }}</a></li>
		@endforeach
	</ul>
	@endif
</div>
@endsection
