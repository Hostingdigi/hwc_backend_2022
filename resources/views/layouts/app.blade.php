<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
    	<title>{{ $meta['title'] }}</title>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="{{ $meta['description'] ?? '' }}">
        <meta name="keywords" content="{{ $meta['keywords'] ?? '' }}">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
	    @if(app()->environment('production'))
        <meta name="google-site-verification" content="1FHXAhBf4KOaY7Dxw4WhWi5r3z8atGo7_QA-CDufOaQ" />
        @endif
        @if(!empty($productdetail) && Str::contains(request()->path(), 'prod/'))
        <meta property="og:title" content="{{ $productdetail->EnName }}" />
        <meta property="og:description" content="{{$productdetail->EnName}}" />
        <meta property="og:image" content="{{trim($productdetail->LargeImage)!='' ? url('uploads/product/'.$productdetail->LargeImage) : url('frontend/images/noimage.png')}}" />
        <meta property="og:url" content="{{ url()->current() }}" />
        <meta name="twitter:card" content="summary_large_image" />
        <meta property="og:type" content="website" />
        @endif

        <!-- Favicon -->
        <link href="{{ url('frontend/images/favicon.ico') }}" rel="shortcut icon"/>
        @if(!empty($meta['canonical_url']))
        <link href="{{ $meta['canonical_url'] }}" rel="canonical" />
        @endif
        {{-- the largest picture of a page (banner.blade.php), ahead of the styles --}}
        @stack('preload')
        <!-- Google Font -->
        {{-- loaded without holding back the page: text shows in a standard font until it arrives --}}
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
        <noscript><link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300&display=swap" rel="stylesheet"></noscript>

        <!-- Stylesheets -->
        <link rel="stylesheet" href="{{ asset('frontend/css/bootstrap.min.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/font-awesome.min.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/flaticon.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/slicknav.min.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/owl.carousel.min.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/animate.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/slinky.min.css') }}" />		
        <link rel="stylesheet" href="{{ asset('frontend/css/style.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/style_product.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/banner.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/normalize.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/responsive.css') }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/custom.css') }}?v={{ filemtime(public_path('frontend/css/custom.css')) }}" />
        <link rel="stylesheet" href="{{ asset('frontend/css/ticker-style.css') }}" />

	    @stack('child-css')

        @if(app()->environment('production'))
        <!--Start of Zendesk Chat Script-->
        <script type="text/javascript">
            // The chat is large, so it loads on the visitor's first move, scroll, touch or key press,
            // not with the page.
            (function () {
                var events = ['scroll', 'mousemove', 'touchstart', 'pointerdown', 'keydown'];

                function loadChat() {
                    events.forEach(function (name) { window.removeEventListener(name, loadChat); });
            window.$zopim||(function(d,s){var z=$zopim=function(c){
            z._.push(c)},$=z.s=
            d.createElement(s),e=d.getElementsByTagName(s)[0];z.set=function(o){z.set.
            _.push(o)};z._=[];z.set._=[];$.async=!0;$.setAttribute('charset','utf-8');
            $.src='https://v2.zopim.com/?6FIVDCXQheiWd7dUCPAWf1Dli5JgiPcD';z.t=+new Date;$.
            type='text/javascript';e.parentNode.insertBefore($,e)})(document,'script');
                }

                events.forEach(function (name) { window.addEventListener(name, loadChat, { passive: true }); });
            })();
        </script>

        <!-- Global site tag (gtag.js) - Google Analytics -->
        <script>
        window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
                gtag('js', new Date());
                gtag('config', 'G-03LMD50BHH');
        </script>
        @endif

        @php
            // Success page conversion data: only the signed-in customer's own, paid order
            // (the order id comes from the URL, so never show another customer's email or amount).
            $ordermastertbl = null;
            if ($meta['seo_url'] == 'success' && request()->filled('orderid') && auth()->check()) {
                $ordermastertbl = \App\Models\OrderMaster::where('order_id', (int) request('orderid'))
                    ->where('user_id', auth()->id())->where('order_status', '>', 0)
                    ->select('order_id', 'payable_amount', 'bill_email')->first();
            }
        @endphp
        @if($ordermastertbl)
        <script>
            var enhanced_conversion_data = {email : @json((string) $ordermastertbl->bill_email)};
        </script>
        @endif
        
        @if(app()->environment('production'))
        <!-- Global site tag (gtag.js) - Google Ads: 762150370 -->
        <script async src="https://www.googletagmanager.com/gtag/js?id=AW-762150370"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config','AW-762150370', {'allow_enhanced_conversions':true});
        </script>
        @endif

        @if($ordermastertbl && app()->environment('production'))
        <!-- Event snippet for Purchase conversion page (gtag is only loaded in production) -->
        <script>
        gtag('event', 'conversion', {
            'send_to': 'AW-762150370/kTlHCKKpqrADEOL7tesC',
            'value' : @json((float) $ordermastertbl->payable_amount),
            'currency': 'SGD',
            // The order id lets Google Ads drop a duplicate when the success page is refreshed.
            'transaction_id': @json((string) $ordermastertbl->order_id)
        });
        </script>
        @endif

        @if(app()->environment('production'))
        <!-- Google Tag Manager -->
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','GTM-P32L9TZQ');</script>
        <!-- End Google Tag Manager -->
        @endif
    </head>
    <body>
        @if(app()->environment('production'))
        <!-- Google Tag Manager (noscript) -->
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-P32L9TZQ" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
        <!-- End Google Tag Manager (noscript) -->
        @endif
        
        @include('includes.header')

        <main>
        @yield('content')
        </main>

        @include('includes.footer')

        {{-- Site-wide short message (see showToast() below) --}}
        <div id="siteToast" class="alert success" role="status" aria-live="polite"
            style="display:none; position:fixed; top:20px; left:50%; transform:translateX(-50%); z-index:10000; min-width:280px; max-width:90%; text-align:center; background:#fff; border:1px solid #ddd; box-shadow:0 2px 8px rgba(0,0,0,.2);"></div>

         <!-- Javascripts & Jquery -->
        <script src="{{ asset('frontend/js/jquery-3.2.1.min.js') }}"></script>
        <script src="{{ asset('frontend/js/bootstrap.min.js') }}"></script>
        <script src="{{ asset('frontend/js/jquery.slicknav.min.js') }}"></script>
        <script src="{{ asset('frontend/js/owl.carousel.min.js') }}"></script>
        <script src="{{ asset('frontend/js/jquery.nicescroll.min.js') }}"></script>
        <script src="{{ asset('frontend/js/jquery.zoom.min.js') }}"></script>
        <script src="{{ asset('frontend/js/slinky.min.js') }}"></script>
        <script src="{{ asset('frontend/js/main.js') }}?v={{ filemtime(public_path('frontend/js/main.js')) }}"></script>
        <script src="{{ asset('frontend/js/jquery.ticker.js') }}"></script>
        <script src="{{ asset('frontend/js/webApiService.js') }}"></script>
        <script src="{{ asset('frontend/js/listingFilters.js') }}"></script>
        <script type="text/javascript">
            $(document).ready(function(){  
                // the phone menu button (made by main.js) has only an icon: name it for screen readers
                $('.slicknav_btn').attr('aria-label', 'Menu');
                $('#js-news').ticker();
                @if(!Request::is('stripe'))
                // $('.alert').delay(10000).fadeOut('fast');
                @endif
                //$('.box-Added-product').delay(1000).fadeOut('fast');
                $('#subscribe_email').focus(function() {
                    $('#subscribe_email').css('border', '1px solid #ced4da');
                });
                $('#subscribe').click(function() {
                    var subscribeemail = $('#subscribe_email').val();
                    if(subscribeemail == '') {
                        $('#subscribe_email').css('border', '1px solid red');
                    } else {
                        if(!validateEmail(subscribeemail)) {
                            $('#subscribemsg').html('Invalid Email Format!');
                            $('#subscribemsg').css('color', 'red');
                            $('#subscribemsg').show();
                            $('#subscribemsg').delay(5000).fadeOut('fast');	
                        } else {
                        var token = "{!! csrf_token() !!}";
                            $.ajax({
                                type: "POST",
                                url: '{{ url("/") }}/newslettersubscribe',				
                                data: {'email': subscribeemail},
                                headers: {'X-CSRF-TOKEN': token},		
                                success: function(response) {
                                    console.log(response);
                                    if(response == 'Success') {	
                                        $('#subscribemsg').html('Thanks for your subscription!');
                                        $('#subscribemsg').css('color', 'green');
                                        $('#subscribemsg').show();
                                        $('#subscribemsg').delay(5000).fadeOut('fast');	
                                        $('#subscribe_email').val('');
                                    } else {
                                        $('#subscribemsg').html('Email Id already in subscribers list!');
                                        $('#subscribemsg').css('color', 'red');
                                        $('#subscribemsg').show();
                                        $('#subscribemsg').delay(5000).fadeOut('fast');	
                                        $('#subscribe_email').val('');
                                    }
                                },error: function(ts) {				
                                    console.log("Error:"+ts.responseText);  
                                }
                            });
                        }
                    }
                });
            });
            
            function validateEmail(email) {
                var emailReg = /^([\w-\.]+@([\w-]+\.)+[\w-]{2,4})?$/;
                return emailReg.test(email);
            }
            
            window.onscroll = function() {stickymenu()};

            // Get the navbar
            var navbar = document.getElementById("mainnavbar");

            // Get the offset position of the navbar
            var sticky = navbar.offsetTop;

            // Add the sticky class to the navbar when you reach its scroll position. Remove "sticky" when you leave the scroll position
            function stickymenu() {	
            if (window.pageYOffset >= sticky) {
                navbar.classList.add("sticky")
            } else {
                navbar.classList.remove("sticky");
            }
            }
            function addToCartProduct(productData) {
                return webApi.post('{{ url("addtocart") }}', productData).done(response => {
                    return response;
                }).fail(error => {
                    console.log("Error : " + JSON.stringify(error));
                    //window.location.reload();
                });
            }

            // Result of an add-to-cart request (CartController::addtocart): update the cart counters and
            // show the message at the top of the page, like the favourite messages.
            function showAddToCartResult(results) {
                if (results && results.status) {
                    $('#cartcount, #mcartcount').text(results.data.cart_items);
                    showToast(results.message);
                } else {
                    showToast((results && results.message) || 'Unable to add this item to the cart.', true);
                }
            }

            // Loader on a button while its request runs: same size, label hidden, spinner shown
            // (.btn-loading in custom.css), not clickable. Screen readers get aria-busy.
            function setButtonLoading(btn, loading) {
                var $btn = $(btn);
                $btn.toggleClass('btn-loading', loading).attr('aria-busy', loading ? 'true' : null);
                if ($btn.is('button')) $btn.prop('disabled', loading);
            }

            // Shared handler for simple (no-variant, qty 1) "Add to Cart" buttons:
            // onclick="addtocart('ID', this)"
            function addtocart(productId, btn) {
                var $btn = btn ? $(btn) : $('#addcart' + productId);
                if ($btn.hasClass('btn-loading')) return;
                setButtonLoading($btn, true);

                addToCartProduct({ productId: productId, qty: 1, variantId: null })
                    .done(function (results) {
                        showAddToCartResult(results);
                    })
                    .fail(function () {
                        showToast('Unable to add this item to the cart. Please try again.', true);
                    })
                    .always(function () {
                        setButtonLoading($btn, false);
                    });
            }

            // Short message at the top of the page; fades out by itself.
            function showToast(message, isError) {
                $('#siteToast').stop(true, true)
                    .toggleClass('success', !isError).toggleClass('dancer', !!isError)
                    .text(message).fadeIn('fast').delay(4000).fadeOut('fast');
            }

            /*
             * Favourite toggle for every .js-fav button (card hearts from includes/fav-heart.blade.php and the
             * product details button). Needs data-product-id; optional data-label-add / data-label-remove.
             * Outline heart -> add, solid heart -> remove. While the request runs the button shows a skeleton
             * (.is-loading in custom.css). Guests are sent to login; the product is added after sign-in (LoginController).
             */
            var favouriteBusy = {};

            function favouriteButtons(productId) {
                return $('.js-fav[data-product-id="' + productId + '"]');
            }

            // Show one product's favourite state on all its buttons on the page.
            function setFavouriteState(productId, isFav) {
                favouriteButtons(productId).each(function () {
                    var $btn = $(this);
                    var label = isFav ? $btn.data('label-remove') : $btn.data('label-add');
                    $btn.toggleClass('is-fav', isFav).attr('aria-pressed', isFav ? 'true' : 'false');
                    $btn.find('.fa').toggleClass('fa-heart', isFav).toggleClass('fa-heart-o', !isFav);
                    if (label) {
                        $btn.attr('title', label);
                        $btn.find('.fav-label').text(label);
                    }
                });
                $('.fav-view-link[data-product-id="' + productId + '"]').toggle(isFav);
            }

            function toggleFavourite(productId) {
                if (favouriteBusy[productId]) return;

                var $buttons = favouriteButtons(productId);
                var wasFav = $buttons.first().hasClass('is-fav');
                favouriteBusy[productId] = true;
                $buttons.addClass('is-loading').attr('aria-busy', 'true');

                var done = function () {
                    favouriteBusy[productId] = false;
                    $buttons.removeClass('is-loading').removeAttr('aria-busy');
                };

                webApi.post(wasFav ? '{{ url("removefromfavorite") }}' : '{{ url("addtofavorite") }}', { prodid: productId })
                    .done(function (res) {
                        done();
                        setFavouriteState(productId, !wasFav);
                        showToast(res.message); // added or removed: same message at the top of the page
                        // Pages can react, e.g. the favourites page removes the row: $(document).on('favourite:changed', fn(e, id, isFav))
                        $(document).trigger('favourite:changed', [productId, !wasFav]);
                    })
                    .fail(function (xhr) {
                        var res = xhr.responseJSON || {};
                        if (xhr.status === 401 && res.redirect) {
                            window.location = res.redirect; // keep the skeleton while the login page loads
                            return;
                        }
                        done();
                        showToast(res.message || 'Could not update your favourite list. Please try again.', true);
                    });
            }

            // Click-to-play videos (App\Support\VideoEmbed): put the YouTube player in place of the picture
            $(document).on('click', '.yt-facade:not(.yt-playing)', function () {
                var $box = $(this);
                var $player = $('<iframe>', {
                    src: $box.data('src'),
                    title: $box.data('title'),
                    allow: 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share',
                    referrerpolicy: 'strict-origin-when-cross-origin',
                    allowfullscreen: true
                });
                $box.addClass('yt-playing').empty().append($player);
            });

            $(document).on('click', '.js-fav', function (e) {
                e.preventDefault();
                toggleFavourite($(this).data('product-id'));
            });

            @if(session('favourite_added'))
            $(function () { showToast(@json(session('favourite_added'))); });
            @endif
            </script>
	    @stack('child-scripts')
	</body>
</html>