{{--
	Category cards of /types, /categories/{key} and their "Load More" (ProductController::gettypeslist).
	$types: the categories; $typeCounts: TypeId => active products in it and its sub categories;
	$typeParents: TypeId => true for a category with sub categories (it opens the sub category list).
--}}
@foreach($types as $type)
	@php
		$typeUrl = url((isset($typeParents[$type->TypeId]) ? 'categories/' : 'category/') . $type->UniqueKey);
		$typeImage = \App\Support\Media::url('category', $type->Image);
	@endphp
	<div class="col-lg-3 col-md-6">
		<div class="tab-item">
			<div class="tab-img">
				<a href="{{ $typeUrl }}">
				@if($typeImage)
					<img class="main-img img-fluid" src="{{ $typeImage }}" alt="{{ $type->EnName }}" title="{{ $type->EnName }}">
					<img class="sec-img img-fluid" src="{{ $typeImage }}" alt="{{ $type->EnName }}" title="{{ $type->EnName }}">
				@else
					<img class="main-img img-fluid" src="{{ \App\Support\Media::noImage() }}" alt="{{ $type->EnName }}" title="{{ $type->EnName }}">
				@endif
				</a>
			</div>
			<div class="caption">
				<a href="{{ $typeUrl }}"><h4 class="pt-3 pb-1">{{ $type->EnName }}</h4></a>
				<p>{{ $typeCounts[$type->TypeId] ?? 0 }} Products</p>
			</div>
		</div>
	</div>
@endforeach
