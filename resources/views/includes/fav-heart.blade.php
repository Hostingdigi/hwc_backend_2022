{{--
    Favourite heart for a product card (top-right of the image).
    Needs: $productId. Uses $favproducts (ids from getFavProductsIds()) when the page has it.
    Optional: 'inline' => true to place it in the flow (e.g. a table cell) instead of over the card image.
    Outline heart = not a favourite, solid heart = in the customer's favourite list.
    Clicking toggles it (.js-fav -> toggleFavourite() in layouts/app.blade.php), with a skeleton while saving.
    Styles: .fav-heart / .fav-heart-btn in public/frontend/css/custom.css.
--}}
@php($isFav = in_array($productId, $favproducts ?? []))
<div class="fav-heart{{ !empty($inline) ? ' fav-heart--inline' : '' }}">
    <a href="javascript:void(0);" role="button"
        class="fav-heart-btn js-fav{{ $isFav ? ' is-fav' : '' }}"
        data-product-id="{{ $productId }}"
        data-label-add="Add to favourite list"
        data-label-remove="Remove from favourite list"
        title="{{ $isFav ? 'Remove from favourite list' : 'Add to favourite list' }}"
        aria-pressed="{{ $isFav ? 'true' : 'false' }}">
        <i class="fa {{ $isFav ? 'fa-heart' : 'fa-heart-o' }}" aria-hidden="true"></i>
        <span class="sr-only fav-label">{{ $isFav ? 'Remove from favourite list' : 'Add to favourite list' }}</span>
    </a>
</div>
