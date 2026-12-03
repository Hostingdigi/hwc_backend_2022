{{--
    Rows of the favourites table (UserController::favouriteProducts).
    Needs: $products (a page of products), $favproducts (their ids).
--}}
@php
    $roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
    $price = new \App\Models\Price();
@endphp
@foreach($products as $product)
<tr class="fav-row">
    <td class="t-pro d-flex">
        <div class="t-img">
            <a href="{{ url('/prod/'.$product->UniqueKey) }}">
            @if($product->Image != '')
                <img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" src="{{ url('uploads/product/'.$product->Image) }}" width="100" alt="{{ $product->EnName }}">
            @else
                <img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" src="{{ url('images/noimage.png') }}" width="100" alt="{{ $product->EnName }}">
            @endif
            </a>
        </div>
        <div class="t-content">
            <p class="t-heading"><a href="{{ url('/prod/'.$product->UniqueKey) }}">{{ $product->EnName }}</a></p>
        </div>
    </td>
    <td class="t-price">
        {{-- Same price as the product cards (includes/products.blade.php): discount price with GST, group price struck out when higher --}}
        @if($product->enquiryProduct == 1)
            <div class="prod-price-col-red">CALL FOR ENQUIRY</div>
        @elseif($product->Price > 0)
            @php
                $actualprice = $roundObj->roundDecimal($price->getGSTPrice($price->getGroupPrice($product->Id), 'SG'));
                $displayprice = $roundObj->roundDecimal($price->getGSTPrice($price->getDiscountPrice($product->Id), 'SG'));
            @endphp
            <div class="fav-price">S${{ number_format($displayprice, 2) }}</div>
            @if($displayprice < $actualprice)
                {{-- Promotion: original price struck out, as on the product cards --}}
                <del class="fav-old-price" aria-label="Original price">S${{ number_format($actualprice, 2) }}</del>
            @endif
        @else
            <div class="prod-price-col-red">COMING SOON</div>
        @endif
    </td>
    <td class="t-stk">@if($product->Quantity > 0) In Stock @else Out of Stock @endif</td>
    <td class="t-add">
    @if($product->Quantity > 0)
        {{-- Like the product cards: options, enquiry-only or no price yet -> go to the product page --}}
        @if($product->enquiryProduct == 1 || $product->Price <= 0 || $product->has_variants)
            <button type="button" onclick="window.location='{{ url('prod/'.$product->UniqueKey) }}'" class="site-btn bg-dark mx-auto textyellow">View Details</button>
        @else
            {{-- addtocart() in layouts/app.blade.php: spinner on this button while it saves, message at the top --}}
            <button type="button" class="site-btn bg-dark mx-auto textyellow" onclick="addtocart('{{ $product->Id }}', this);">Add to Cart</button>
        @endif
    @else
        <button type="button" class="site-btn bg-dark mx-auto textyellow" disabled aria-disabled="true">Out of Stock</button>
    @endif
    </td>
    {{-- Same toggle + skeleton as the product cards: solid heart removes the item (its row is then deleted) --}}
    <td class="t-rem">@include('includes.fav-heart', ['productId' => $product->Id, 'inline' => true])</td>
</tr>
@endforeach
