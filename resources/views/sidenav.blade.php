<div class="sidenav" id="by_category">
	<div class="m-menu">Main Menu</div>
		<button type="button" class="closebtn" id="close_category_menu" aria-label="Close menu">&times;</button>
		<div id="category_menu">
			@if($topBar['categories']->isNotEmpty())
				<ul class="sub-menu" >
				@foreach($topBar['categories'] as $category)
					@if($category['subcategories']->isNotEmpty())
						<li><a href="javascript:(0);">{{ $category['name'] }}<i class="fa fa-caret-right" aria-hidden="true" style="color:#ffff00"></i></a>
							<ul>
								@foreach($category['subcategories'] as $subcategory)
									@if($subcategory['subcategories']->isNotEmpty())
										<li><a href="javascript:(0);">{{ $subcategory['name'] }}<i class="fa fa-caret-right" aria-hidden="true" style="color:#ffff00"></i></a>
											<ul>
											@foreach($subcategory['subcategories'] as $subsubcategory)
												<li><a href="{{ url('category/'.$subsubcategory['unique_key']) }}">{{ $subsubcategory['name'] }}</a></li>
											@endforeach
											</ul>
										</li>
									@else
										<li><a href="{{ url('category/'.$subcategory['unique_key']) }}">{{ $subcategory['name'] }}</a></a></li>@endif
									</li>
								@endforeach
							</ul>
						</li>
						@else
							<li><a href="{{ url('category/'.$category['unique_key']) }}">{{ $category['name'] }}</a></li>
						@endif
					@endforeach
					</ul>
				@endif
				</div>
				</div>
				<div class="sidenav" id="by_brand">	<button type="button" class="closebtn" id="close_brand_menu" aria-label="Close menu">&times;</button>	<div id="brand_menu">	
				@if($topBar['brands']->isNotEmpty())
					<div class="container">
						<div class="row"><div class="col-md-12"><h1>Featured Brands</h1></div></div>
						<div class="row">
						@foreach($topBar['brands'] as $brand)
							<div class="col-md-4">
								<a href="{{ url('brand/'.$brand->UniqueKey) }}">
								<img data-src="{{ \App\Support\WebpImages::url('brands', $brand->Image, \App\Support\Media::url('brands', $brand->Image, \App\Support\Media::noImage())) }}" {!! \App\Support\ImageSize::attributes(\App\Support\WebpImages::url('brands', $brand->Image, \App\Support\Media::url('brands', $brand->Image, \App\Support\Media::noImage()))) !!} class="img-fluid" alt="{{ $brand->EnName }}"></a>
							</div>
						@endforeach
						</div>
						<div class="row"><div class="col-md-12"><a href="{{ url('brands') }}" class="site-btn2 btn-lg bg-dark mx-auto textyellow largebutton">VIEW ALL BRANDS</a></div></div>
					</div>
				@endif
			</div>
		</div>
<script>
// The brand menu pictures are downloaded when the menu is first opened (main.js widens the panel),
// not with every page. loading="lazy" does not do this: the closed menu counts as on screen.
(function () {
	var panel = document.getElementById('by_brand');
	function load() {
		panel.querySelectorAll('img[data-src]').forEach(function (img) {
			img.src = img.getAttribute('data-src');
			img.removeAttribute('data-src');
		});
	}
	if (!window.ResizeObserver) {
		return load(); // old browser: load them with the page, as before
	}
	var observer = new ResizeObserver(function () {
		if (panel.offsetWidth > 0) {
			observer.disconnect();
			load();
		}
	});
	observer.observe(panel);
})();
</script>
