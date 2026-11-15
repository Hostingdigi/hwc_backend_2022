@extends('layouts.app')
@section('content')
<div class="container">
	@if($bannerads->isNotEmpty())
	<div class="row">
		<div class="col-md-3 col-sm-12">
			@includeIf('includes.banner',['banners' => $bannerads])
		</div>
		<div class="col-md-9 col-sm-12">
	@endif
		<div class="row">
			<div class="col-12 section-title mt-5 mb-3">
				<h2>{{ $staticpage->EnTitle }}</h2>
			</div>
		</div>
		<div class="row justify-content-center">		
			<div class="col-md-12">
			{!! $staticpage->ChContent !!}
			</div>
		</div>
	@if($bannerads->isNotEmpty())
		</div>
	</div>
	@endif
</div>
@endsection