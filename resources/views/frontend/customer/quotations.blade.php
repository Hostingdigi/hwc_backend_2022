@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'My Account', 'child_page' => 'Quotations'])
<!-- MyAccount -->
<section class="pt-7 pb-12">
	<div class="container">
		<div class="row">
			<div class="col-12 text-center">
				<h3 class="mb-10">Quotations</h3>
			</div>
		</div>
		<div class="row">
			@includeIf('frontend.customer.leftnav')

			<div class="col-12 col-md-9">
				@forelse($orders as $order)
					@php
						// Same number as the invoice page and the quotation email.
						$quotationNo = 'Q' . ltrim($order->displayNumber(), 'Q'); // quotations list: always "Q…"
						$expiresAt = $order->created_at ? $order->created_at->copy()->addDays($expiryDays) : null;

						if ($order->quotation_status == 1) {
							$status = 'Converted (Invoice)';
						} elseif ($expiresAt && $expiresAt->isPast()) {
							$status = 'Expired';
						} else {
							$status = 'New';
						}

						$details = $order->details;
						$detailsUrl = url('quotations/' . $order->order_id);
						$createdBy = $groupadmin == 1 && $order->user_id != auth()->id() && $order->customer
							? trim($order->customer->cust_firstname . ' ' . $order->customer->cust_lastname)
							: null;
					@endphp
					<div class="card card-lg mb-5 border">
						<div class="card-body pb-0">
							<div class="card card-sm">
								<div class="card-body bg-light">
									<div class="row">
										<div class="col-6 col-lg-3">
											<h6 class="heading-xxxs text-muted">Quotation No:</h6>
											<p class="mb-lg-0 font-size-sm font-weight-bold">
												{{ $quotationNo }}
												@if($createdBy)
													<br><span class="text-muted font-weight-normal">by {{ $createdBy }}</span>
												@endif
											</p>
										</div>
										<div class="col-6 col-lg-3">
											<h6 class="heading-xxxs text-muted">Status:</h6>
											<p class="mb-0 font-size-sm font-weight-bold">{{ $status }}</p>
										</div>
										<div class="col-6 col-lg-3">
											<h6 class="heading-xxxs text-muted">{{ $expiresAt && $expiresAt->isPast() ? 'Expired On:' : 'Valid Until:' }}</h6>
											<p class="mb-0 font-size-sm font-weight-bold">{{ $expiresAt ? $expiresAt->format('d M Y') : '-' }}</p>
										</div>
										<div class="col-6 col-lg-3">
											<h6 class="heading-xxxs text-muted">Quotation Amount:</h6>
											<p class="mb-0 font-size-sm font-weight-bold">S${{ number_format((float) $order->payable_amount, 2) }}</p>
										</div>
									</div>
								</div>
							</div>
						</div>
						<div class="card-footer">
							<div class="row align-items-center">
								<div class="col-12 col-lg-6">
									<div class="form-row mb-4 mb-lg-0">
										@foreach($details->take(3) as $detail)
											@php $image = optional($detail->product)->Image; @endphp
											<div class="col-3">
												<div class="embed-responsive embed-responsive-1by1 bg-cover orderimg"
													style="background-image: url('{{ $image ? url('uploads/product/' . rawurlencode($image)) : config('shop.fallback_img') }}');"></div>
											</div>
										@endforeach
										@if($details->count() > 3)
											<div class="col-3">
												<div class="embed-responsive embed-responsive-1by1 bg-light">
													<a class="embed-responsive-item embed-responsive-item-text text-reset" href="{{ $detailsUrl }}">
														<div class="font-size-xxs font-weight-bold">+{{ $details->count() - 3 }} <br> more</div>
													</a>
												</div>
											</div>
										@endif
									</div>
								</div>
								<div class="col-12 col-lg-6">
									<div class="form-row">
										<div class="col-6"></div>
										<div class="col-6">
											<a class="btn btn-lg btn-block btn-outline-dark" href="{{ $detailsUrl }}">Quotation Details</a>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				@empty
					<div class="row"><div class="col-md-12">No Quotations Found!</div></div>
				@endforelse

				@if($orders->hasPages())
				<div class="pagination-box" style="float:right;">
					<ul class="list-unstyled list-inline text-center">
						@if($orders->onFirstPage())
							<li class="disabled list-inline-item"><span>&laquo;</span></li>
						@else
							<li class="list-inline-item"><a href="{{ $orders->previousPageUrl() }}" rel="prev">&laquo;</a></li>
						@endif

						@if($orders->currentPage() > 3)
							<li class="hidden-xs list-inline-item"><a href="{{ $orders->url(1) }}">1</a></li>
						@endif
						@if($orders->currentPage() > 4)
							<li class="list-inline-item"><span>...</span></li>
						@endif
						@foreach(range(max(1, $orders->currentPage() - 2), min($orders->lastPage(), $orders->currentPage() + 2)) as $i)
							@if($i == $orders->currentPage())
								<li class="active list-inline-item"><span>{{ $i }}</span></li>
							@else
								<li class="list-inline-item"><a href="{{ $orders->url($i) }}">{{ $i }}</a></li>
							@endif
						@endforeach
						@if($orders->currentPage() < $orders->lastPage() - 3)
							<li class="list-inline-item"><span>...</span></li>
						@endif
						@if($orders->currentPage() < $orders->lastPage() - 2)
							<li class="hidden-xs list-inline-item"><a href="{{ $orders->url($orders->lastPage()) }}">{{ $orders->lastPage() }}</a></li>
						@endif

						@if($orders->hasMorePages())
							<li class="list-inline-item"><a href="{{ $orders->nextPageUrl() }}" rel="next">&raquo;</a></li>
						@else
							<li class="disabled list-inline-item"><span>&raquo;</span></li>
						@endif
					</ul>
				</div>
				@endif
			</div>
		</div>
	</div>
</section>
<!-- End MyAccount -->
@endsection
