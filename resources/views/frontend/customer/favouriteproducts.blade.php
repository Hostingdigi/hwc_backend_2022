@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'Favorites'])
@includeIf('frontend.messages')
<!-- Wishlist -->
<section class="shopping-cart">
	<div class="container">
		<div class="row">
			<div class="col-md-12">

				<div class="cart-table wsh-list table-responsive mb-0">
					<table class="table">
						<thead>
							<tr>
								<th class="t-pro">Product</th>
								<th class="t-price">Price</th>
								<th class="t-qty">Stock</th>
								<th class="t-total">Add To Cart</th>
								<th class="t-rem">Favourite</th>
							</tr>
						</thead>
						<tbody id="favRows">
						@if($products->isNotEmpty())
							@include('frontend.customer.partials.favourite-rows')
						@else
							<tr>
								<td colspan="5" style="text-align:center;">No Items Found!</td>
							</tr>
						@endif
						</tbody>
					</table>
				</div>

				{{-- 20 per page, ?page=N in the address bar --}}
				@include('includes.pagination', ['paginator' => $products])
			</div>
		</div>
	</div>
</section>
<!-- End Wishlist -->
@endsection
@push('child-scripts')

<script type="text/javascript">
// Add to Cart: addtocart() and remove favourite: toggleFavourite() are both in layouts/app.blade.php,
// each with a loader while its request runs and the result shown at the top of the page.

// The list has more than one page (then emptying this page reloads it instead of showing "No Items Found!").
var favHasOtherPages = @json($products->lastPage() > 1);

// Once an item is removed from the favourite list, fade its row out and delete it.
// If that empties this page: with other pages, reload after the message has been seen (the server shows
// this page again, or the last page if this one no longer exists); otherwise show "No Items Found!".
$(document).on('favourite:changed', function (e, productId, isFav) {
	if (isFav) return;

	var $rows = $('#favRows');
	$rows.find('.fav-row').filter(function () {
		return $(this).find('.js-fav[data-product-id="' + productId + '"]').length > 0;
	}).fadeOut(300, function () {
		$(this).remove();
		if ($rows.find('.fav-row').length > 0) return;

		if (favHasOtherPages) {
			setTimeout(function () { window.location.reload(); }, 1500);
		} else {
			$rows.html('<tr><td colspan="5" style="text-align:center;">No Items Found!</td></tr>');
		}
	});
});
</script>
@endpush
