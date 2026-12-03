{{--
    Order cards on the Orders page (UserController::myOrders).
    Needs: $orders (a page of orders with details.product and deliveries_count loaded).
--}}
@php
    $statusLabels = [
        0 => 'Payment Pending', 1 => 'Paid, Shipping Pending', 2 => 'Shipped', 3 => 'Shipped', 4 => 'Delivered',
        5 => 'On the Way To You', 6 => 'Partially Delivered', 7 => 'Partially Refund', 8 => 'Fully Refund', 9 => 'Ready For Collection',
    ];
@endphp
@foreach($orders as $order)
    @php
        $details = $order->details;
        $hasDelivery = $order->deliveries_count > 0;
    @endphp
    <div class="card card-lg mb-5 border order-card">
      <div class="card-body pb-0">

        <!-- Info -->
        <div class="card card-sm">
          <div class="card-body bg-light">
            <div class="row">
              <div class="col-6 col-lg-4">
                <h6 class="heading-xxxs text-muted">Order No:</h6>
                {{-- Same number as the emails, the admin and the app --}}
                <p class="mb-lg-0 font-size-sm font-weight-bold">{{ $order->displayNumber() }}</p>
              </div>

              <div class="col-6 col-lg-4">
                <h6 class="heading-xxxs text-muted">Status:</h6>
                <p class="mb-0 font-size-sm font-weight-bold">{{ $statusLabels[(int) $order->order_status] ?? '' }}</p>
              </div>

              <div class="col-6 col-lg-4">
                <h6 class="heading-xxxs text-muted">Order Amount:</h6>
                <p class="mb-0 font-size-sm font-weight-bold">S${{ number_format($order->payable_amount, 2) }}</p>
              </div>
            </div>
          </div>
        </div>

      </div>
      <div class="card-footer">
        <div class="row align-items-center">
          <div class="col-12 col-lg-6">
            <div class="form-row mb-4 mb-lg-0">
                {{-- First 3 product images, then "+N more" --}}
                @foreach($details->take(3) as $detail)
                    @php $image = $detail->product?->Image; @endphp
                    <div class="col-3">
                        <div class="embed-responsive embed-responsive-1by1 bg-cover orderimg"
                            style="background-image: url({{ $image ? url('/uploads/product/'.str_replace(' ', '%20', $image)) : url('/images/noimage.png') }});"></div>
                    </div>
                @endforeach
                @if($details->count() > 3)
                    <div class="col-3">
                        <div class="embed-responsive embed-responsive-1by1 bg-light">
                          <a class="embed-responsive-item embed-responsive-item-text text-reset" href="{{ url('orders/info/'.$order->order_id) }}">
                            <div class="font-size-xxs font-weight-bold">
                              +{{ $details->count() - 3 }} <br> more
                            </div>
                          </a>
                        </div>
                    </div>
                @endif
            </div>
          </div>
          <div class="col-12 col-lg-6">
            <div class="form-row">
                @unless($hasDelivery)
                    <div class="col-6"></div>
                @endunless
                <div class="col-6">
                    <a class="btn btn-lg btn-block btn-outline-dark" href="{{ url('orders/info/'.$order->order_id) }}">
                      Order Details
                    </a>
                </div>
                @if($hasDelivery)
                <div class="col-6">
                    <a class="btn btn-lg btn-block btn-outline-dark" href="{{ url('/orderdeliveryinfo/'.$order->order_id) }}">
                      Track order
                    </a>
                </div>
                @endif
            </div>
          </div>
        </div>
      </div>
    </div>
@endforeach
