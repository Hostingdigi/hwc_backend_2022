@extends('layouts.app')
@section('content')
<section id="breadcrumbs" class="breadcrumbs">
	<div class="container">
		<ol>
			<li><a href="{{ url('/') }}">Home</a></li>
			@if($category)
			<li><a href="{{ $subcategory == '' ? url('category/'.$categoryurl) : url('type/'.$categoryurl) }}">{{ $category }}</a></li>
			@endif
			@if($subcategory)
			<li><a href="{{ $childcategory == '' ? url('category/'.$subcategoryurl) : url('type/'.$subcategoryurl) }}">{{ $subcategory }}</a></li>
			@endif
			@if($childcategory > 0)
			<li><a href="{{ url('category/'.$childcategoryurl) }}">{{ $childcategory }}</a></li>
			@endif
			<li><div class="pageheading">{{ $productdetail->EnName }}</div></li>
		</ol>
  	</div>
</section>
<section class="top-letest-product-section mt-4">
	<div class="container">
		<div class="card-deck sg-product">
			<div class="col-md-12">
				<!-- <div class="alert alert-success alert-dismissible fade show" role="alert" id="success{{ $productdetail->Id }}" style="display:none;">
					<p></p>
					<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
				</div> -->
				@includeIf('frontend.messages')
				<div class="alert success" align="center" id="success{{ $productdetail->Id }}" style="display:none;"></div>
				<div class="alert dancer" align="center" id="message{{ $productdetail->Id }}" style="display:none;"></div>
				<div class="row">					
					<div class="col-md-4">
						<div class="sg-img">
							<!-- Tab panes -->
							<div class="tab-content">
								<div class="tab-pane fade show active" id="sg1" role="tabpanel">
									<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="img-fluid" alt="{{ $productdetail->LargeImage }}"   
										src="{{ trim($productdetail->LargeImage)!='' ? url('uploads/product/'.$productdetail->LargeImage) : config('shop.fallback_img') }}">
								</div>
								@foreach($galleries as $gk => $gallery)
								<div class="tab-pane" id="sg{{ $gk }}" role="tabpanel">
									<img loading="lazy" class="img-fluid" alt="{{ $gallery->LargeImage }}" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';"   
									 src="{{ trim($gallery->LargeImage) != '' ? url('uploads/product/'.$gallery->LargeImage) : config('shop.fallback_img') }}">
								</div>
								@endforeach
							</div>
							<div class="nav d-flex justify-content-between">
								<a class="nav-item nav-link active" data-toggle="tab" href="#sg1">
									<img loading="lazy" alt="{{ $productdetail->Image }}" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';"   
									 src="{{ trim($productdetail->Image) != '' ? url('uploads/product/'.$productdetail->Image) : config('shop.fallback_img') }}">
								</a>
								@foreach($galleries as $gk => $gallery)
								<a class="nav-item nav-link" data-toggle="tab" href="#sg{{ $gk }}">
									<img loading="lazy" class="img-fluid" alt="{{ $gallery->Image }}" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';"   
									 src="{{ trim($gallery->Image) != '' ? url('uploads/product/'.$gallery->Image) : config('shop.fallback_img') }}">
								</a>
								@endforeach
							</div>
							@if(!empty($productdetail->Video) && ($brandObj && $brandObj->youtube_available ==1))
							<div class="mt-3">
							{!! $productdetail->Video !!}
							</div>
							@endif
						</div>
					</div>
					<div class="col-md-8">
						<div class="row ">
							<div class="col-md-12">
								<ul class="list-unstyled d-flex float-right">
									<li>
										<a title="Share this on Facebook" href="https://www.facebook.com/sharer/sharer.php?u={{urlencode(url()->current())}}" target="_blank">
											<i class="fa fa-facebook mt-2" style="font-size: 22px;"></i>
										</a>
									</li>
									<li>
										<a title="Share this on X" href="https://twitter.com/intent/tweet?text={{$productdetail->EnName}}&url={{urlencode(url()->current())}}" target="_blank">
											<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 248 204" width="20" height="20" fill="currentColor" style="color: #000;" class="mt-3">
												<path d="M65.2 0h43.3l36.4 50.7L185.8 0h42.2l-58.5 70.9L248 204h-85.3l-39.5-55-42.6 55H35.7l61.2-78.9L0 0h65.2Zm14.6 25H48.6l54.6 75-77.6 104h29.9l61.4-82 58 82H200L140.2 117 206.5 25h-29.4l-57.1 77.2-49.3-77.2Z"></path>
											</svg>
										</a>
									</li>
									<li>
										<a title="Share this on Whatsapp" href="https://wa.me/?text={{ urlencode($productdetail->EnName .' '. (url()->current())) }}" target="_blank">
											<i class="fa fa-whatsapp mt-3 ml-3" style="font-size: 22px;"></i>
										</a>
									</li>
								</ul>
							</div>
						</div>

						<div class="card ">
							@php
								$maxqty = $productdetail->Quantity;
								if(($productdetail->cust_qty_per_day < $productdetail->Quantity) && $productdetail->cust_qty_per_day > 0) $maxqty = $productdetail->cust_qty_per_day;
							@endphp
							<h1 class="mt-2 mb-3">{{ $productdetail->EnName }}</h1>
							<div>
								<img width="40px" 
								@if($productdetail->IsOverseasShippingTrue ==1) 
								 src="{{ url('frontend/images/international.jpeg') }}" alt="Available for international shipping." title="Available for international shipping."> 
								@else
								 src="{{ url('frontend/images/no-international.jpeg') }}" alt="Not available for international shipping." title="Not available for international shipping.">
								@endif
								<img width="40px" 
								@if($productdetail->localShipping ==1)
								 src="{{ url('frontend/images/local.jpeg') }}" alt="Available for local shipping." title="Available for local shipping."> 
								@else
								 src="{{ url('frontend/images/no-local.jpeg') }}" alt="Not available for local shipping." title="Not available for local shipping.">
								@endif
								<img width="40px" 
								@if($productdetail->selfCollection ==1) 
								 src="{{ url('frontend/images/selfcollection.jpeg') }}" alt="Available for self collection." title="Available for self collection."> 
								@else
								 src="{{ url('frontend/images/no-selfcollection.jpeg') }}" alt="Not available for self collection" title="Not available for self collection">
								@endif
							</div>
							<div>
								<div class="product__details__text">
									@php	
										$roundObj = new \App\Services\OrderServices(new \App\Services\CartServices());
										$displayprice = $productdetail->Price;
										$price = new \App\Models\Price();
										$actualprice = $roundObj->roundDecimal($price->getGroupPrice($productdetail->Id));
										$displayprice = $roundObj->roundDecimal($price->getDiscountPrice($productdetail->Id));
										$gstprice = $price->getGSTPrice($displayprice, 'SG');
										$actualgstprice = $price->getGSTPrice($actualprice, 'SG');
									@endphp
									<input type="hidden" name="displayprice" id="displayprice" value="{{ $displayprice }}">
									<input type="hidden" name="productprice" id="productprice" value="{{ $displayprice }}">
									@if($productdetail->Price > 0 && $productdetail->enquiryProduct ==0)
									<div class="row">
										<div class="col-5 prod-price-col">Price</div>
										@if($displayprice < $actualprice)
										<div class="col-5 prod-price-col-red">Promotion</div>
										@endif
									</div>
									<div class="row mb-3">
										@if($displayprice < $actualprice)
										<div class="col-5">
											<div class="oldrate flft" id="oldprice">
												S${{ number_format($actualprice, 2) }}
											</div>
											<div class="color-grey-tax">[ with GST ]</div>
										</div>
										<div class="col-5">
											<div class="newrate flft redclr" id="actualprice">
												S${{ number_format($displayprice, 2) }}
											</div>
											<div class="color-red-tax">[ with GST ]</div>
										</div>
										@else
										<div class="col-5">
											<div class="newrate flft blackclr" id="actualprice">
												S${{ number_format($displayprice, 2) }}
											</div>
											<div class="color-black-tax">[ with GST ]</div>
										</div>
										@endif
									</div>
									@elseif($productdetail->enquiryProduct ==1)
									<div class="row">
										<div class="col-5 prod-price-col-red">Call for Enquiry</div>	
									</div>
									@else
									<div class="row">
										<div class="col-5 prod-price-col-red">COMING SOON</div>	
									</div>
									@endif
									@if($variants->isNotEmpty() && $productdetail->Price > 0)
									<div class="row mb-3">
										<div class="col-md-6">
											<select name="options" id="options" class="form-control" required>
												<option value="">Select Option</option>
												@foreach($variants as $variant)										
													<option value="{{ $variant->Id }}">{{ $variant->Title }}</option>
												@endforeach
											</select>
											<small id="p_update_text" style="display: none;">{{__('labels.updating_price')}}</small>
										</div>
									</div>
									<input type="hidden" name="optionsproduct" id="optionsproduct" value="YES">
									@else
									<input type="hidden" name="optionsproduct" id="optionsproduct" value="NO">
									@endif
									
									{!! $productdetail->ProdCode !!}
									
									@if($productdetail->Quantity > 0 && $productdetail->Price > 0)
									<div class="product__details__button">
										<div class="quantity">
											<span>Quantity : </span>
											<div class="pro-qty">
												<input type="text" value="1" id="qty" name="qty">
											</div>
										</div>
									</div>
									@endif
								
								</div>
							</div>
							<div class=" mt-1">
							@if($productdetail->Price > 0 && $productdetail->enquiryProduct ==0)
								@if($productdetail->Quantity > 0)
									@if($productdetail->ProdStatus == 1)
									<button data-product-id="{{ $productdetail->Id }}" class="site-btn bg-dark mx-auto textyellow addToCartBtn" type="button">{{__('labels.add_to_cart')}}</button>
									@else
									<a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow">Item is Not Available</a>
									@endif
								@else
									<a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow">Out of Stock</a>
									<div class="emailus"><a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow" data-toggle="modal" data-target="#enquiryModal">Email US for More Enquiry</a></div>
								@endif
							@endif
							</div>
							<div class=" mt-1">
								<div class="col-5 prod-price-col" style="padding-left:0px;padding-top:20px;">MORE WAYS TO PAY:</div>
									<div class="social-links1">
										@foreach($paymentmethods as $paymentmethod)
										<label>
											<img style="height:22px; margin-right:20px;" src="{{ url('uploads/images/'.$paymentmethod->payment_logo) }}" />
										</label>
										@endforeach
									</div>
								</div>
							@if( $productdetail->warningMessage !='')
							<div class=" mt-1">
								<div  style="background: #FA812F!important; border: 2px solid #111;padding:14px 20px; font-size:14px;color:#000;margin-top:5px;font-weight:bold;">{!! $productdetail->warningMessage !!}</div>
							</div>
							@endif
							@if($productdetail->onlineExclusive ==1 && $productdetail->onlineExclusiveNotes !='')
							<div class=" mt-1">
								<div  style="background: #FAB12F!important; border: 2px solid #111;padding:14px 20px; font-size:14px;color:#000; margin-top:5px;font-weight:bold;">{!! $productdetail->onlineExclusiveNotes !!}</div>
							</div>
							@endif

							@if($productdetail->enquiryProduct ==1 && $productdetail->enquiryNotes !='')
							<div class=" mt-1">
								<div style="background: #fffb00!important; border: 1px solid #111;padding:14px 20px; font-size:14px;color:#000;margin-top:5px;font-weight:bold;">{!! $productdetail->enquiryNotes !!}</div>
							</div>
							@endif
							<div class="row">
							<div class="col-lg-12">
								<div class="product__details__tab sg-tab">
									<ul class="nav nav-tabs" role="tablist">
										<li class="nav-item">
											<a class="nav-link active" data-toggle="tab" href="#tabs-1" role="tab">Description</a>
										</li>
										<li class="nav-item">
											<a class="nav-link" data-toggle="tab" href="#tabs-2" role="tab">Specification</a>
										</li>
										<li class="nav-item">
											<a class="nav-link" data-toggle="tab" href="#tabs-3" role="tab">Download</a>
										</li>
										<li class="nav-item">
											<a class="nav-link" data-toggle="tab" href="#tabs-4" role="tab">Enquiry</a>
										</li>
										<!--li class="nav-item">
											<a class="nav-link" data-toggle="tab" href="#rev" role="tab">Reviews @if(count($reviews) > 0) ({{ count($reviews) }}) @endif</a>
										</li-->
									</ul>
									<div class="tab-content">
										<div class="tab-pane active" id="tabs-1" role="tabpanel">								
											<div class="row" style="margin-top:15px;">
												<div class="col-md-12 col-sm-12">
													@if($productdetail->EnInfo) {!! $productdetail->EnInfo !!} @else N/A @endif
													@if($productdetail->Color != '')
														<br>Color: {{ $productdetail->Color }}
													@endif
													@if($productdetail->Weight != '')
														<br>Weight(KG): {{ $productdetail->Weight }}
													@endif
													@if($productdetail->Dimension != '')
														<br>Dimension: {{ $productdetail->Dimension }}
													@endif
												</div>
											</div>		
										</div>
										<div class="tab-pane" id="tabs-2" role="tabpanel">
											@if($productdetail->Specs) {!! $productdetail->Specs !!} @else N/A @endif
										</div>
										<div class="tab-pane" id="tabs-3" role="tabpanel">
											@if($productdetail->Tds != '' && file_exists(public_path('/uploads/product/'.$productdetail->Tds)))
												<img src="{{ url('/frontend/images/icon-pdf.jpg') }}"> TDS : <a href="{{ url('/uploads/product/'.$productdetail->Tds) }}" download>{{ $productdetail->EnName }}</a><br><br>
											@endif
											@if($productdetail->Sds != '' && file_exists(public_path('/uploads/product/'.$productdetail->Sds)))
												<img src="{{ url('/frontend/images/icon-pdf.jpg') }}"> SDS : <a href="{{ urldecode(url('/uploads/product/'.$productdetail->Sds)) }}" download>{{ $productdetail->EnName }}</a>
											@endif	
										</div>
										<div class="tab-pane" id="tabs-4" role="tabpanel">
											<div class="alert" id="qamsg" style="display:none; color:green; font-weight:bold;"></div>
											<div id="qaerror" style="display:none; color:red; text-align:center;"></div>
											<form action="" name="qa_frm">
												<input type="hidden" name="productname" id="productname" class="rating-value" value="{{ $productdetail->EnName }}">
												<input type="hidden" name="productcode" id="productcode" class="rating-value" value="{{ $productdetail->ProdCode }}">	
													<div class="row">
														<div class="col-md-6">
															<div >
																<label>Name*</label>
																<input type="text" class="form-control" required name="custname" id="custname" value="" style="margin-bottom:10px;">
															</div>
														</div>
													</div>
													<div class="row">	
														<div class="col-md-6">
															<div>
																<label>Email*</label>
																<input type="email" class="form-control" required name="custemail" id="custemail" value="" style="margin-bottom:10px;">
															</div>
														</div>
													</div>
													<div class="row">	
														<div class="col-md-6">
															<label>Question*</label>
															<textarea required name="question" id="question" style="margin-bottom:10px;"></textarea>	
															<button type="button" name="submit" class="redbtn" id="submitquestion">Submit</button>
														</div>
													</div>
												</form>
										</div>
										<div class="tab-pane" id="rev" role="tabpanel">
												@foreach($reviews as $review)
												@php
													$customername = '';
													$customer = \App\Models\Customer::where('cust_id', '=', $review->CustomerId)->select('cust_firstname', 'cust_lastname')->first();
													if($customer) {
														$customername = $customer->cust_firstname.' '.$customer->cust_lastname;
													}
												@endphp
												<div class="review-box d-flex">
													<div class="rv-img">
														<img src="{{ url('frontend/images/general.png') }}" alt="">
													</div>
													<div class="rv-content">
														<h6>{{ $customername }} <span>({{ date('M d, Y', strtotime($review->created_at)) }})</span></h6>
														<ul class="list-unstyled list-inline">
															@php 
																$custrating = 0;
															@endphp
															@if((int)$review->rating == 5)
																<li class="list-inline-item"><i class="fa fa-star"></i></li>
																<li class="list-inline-item"><i class="fa fa-star"></i></li>
																<li class="list-inline-item"><i class="fa fa-star"></i></li>
																<li class="list-inline-item"><i class="fa fa-star"></i></li>
																<li class="list-inline-item"><i class="fa fa-star"></i></li>
															@else
																@php 
																	$custrating = 5 - (int)$review->rating;
																@endphp
																@php
																	for($x = 0; $x < $review->rating; $x++) {
																		echo '<li class="list-inline-item"><i class="fa fa-star"></i></li>';
																	}
																	if($custrating > 0) {
																		for($x = 0; $x < $custrating; $x++) {
																			echo '<li class="list-inline-item"><i class="fa fa-star-o"></i></li>';
																		}
																	}
																@endphp
															@endif	
														</ul>
														<p>{!! $review->comments !!}</p>
													</div>
												</div>
												@endforeach
											<div class="review-form">
												<h6>Add Your Review</h6>
												<div class="alert" id="reviewmsg" style="display:none; font-weight:bold;"></div>
												<form action="" name="rating_frm">
													<div class="row">
														<div class="col-md-12">
															<div class="star-rating">
																<label>Your Rating*</label>
																<span class="fa fa-star-o set-rating" data-rating="1"></span>
																<span class="fa fa-star-o set-rating" data-rating="2"></span>
																<span class="fa fa-star-o set-rating" data-rating="3"></span>
																<span class="fa fa-star-o set-rating" data-rating="4"></span>
																<span class="fa fa-star-o set-rating" data-rating="5"></span>
																<input type="hidden" name="rating" id="rating" class="rating-value" value="0">
																<input type="hidden" name="producid" id="producid" class="rating-value" value="{{ $productdetail->Id }}">
															</div>
														</div>
														
														<div class="col-md-12">
															<label>Your Review*</label>
															<textarea required name="comments" id="comments"></textarea>
															<input type="hidden" name="custid" id="custid" value="{{ auth()->check() ? auth()->id() : 0 }}">
															<button type="button" name="submit" id="submitreview">Submit</button>
														</div>
													</div>
												</form>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
			  	</div>
			</div>
		</div>
	</div>
</div>
		</div>
	</section>
	<!-- letest product section end -->
	
	@if($relatedproducts->isNotEmpty())
    <!-- Product Details Section Begin -->
	<section class="product-details sg-product">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <div class="related__title mt-3 mb-3">
                        <h5>RELATED PRODUCTS</h5>
                    </div>
                </div>
				@foreach($relatedproducts as $relatedproduct)
					@php
						$name = $relatedproduct->EnName;
						$id = $relatedproduct->Id;
					@endphp
				<div class="col-md-2 col-sm-4">
					<div class="product__item">
						@if($relatedproduct->Quantity <= 0)
							<div class="box-no-product"><span class="boxAdjest">Out of Stock</span></div>
						@endif
						<div class="box-Added-product" id="success{{ $id }}" style="display:none;">
							<span class="boxAdjest">Item has been Added into Your Cart</span>
						</div>
						<a href="{{ url('prod/'.$relatedproduct->UniqueKey) }}">
							@if(trim($relatedproduct->Image) != '')
								<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="card-img-top" src="{{ url('uploads/product/'.$relatedproduct->Image) }}"  alt="{{ $name }}" title="{{ $name }}">
							@else
								<img loading="lazy" onerror="this.onerror=null;this.src='{{ config('shop.fallback_img') }}';" class="card-img-top" src="{{config('shop.fallback_img')}}" alt="{{ $name }}" title="{{ $name }}">
							@endif
						</a>
						<div class="product__item__text">
							<h6 class="mt-3 mb-2 subcatlog">
								<a href="{{ url('prod/'.$relatedproduct->UniqueKey) }}" alt="{{ $name }}" title="{{ $name }}">
									@if(strlen($name) > 27){{ substr($name, 0, 27) }}...@else {{ $name }} @endif
								</a>
							</h6>
							@if($relatedproduct->Price >0)
							<div class="product__price">
							@php	
								$rdisplayprice = $relatedproduct->Price;
								$price = new \App\Models\Price();
								$rdisplayprice = $price->getPrice($id);
								$rdisplayprice = $price->getGSTPrice($rdisplayprice, 'SG');
							@endphp
							S${{ number_format($roundObj->roundDecimal($rdisplayprice), 2) }}
							</div>
							@else
							<div class="prod-price-col-red" style="font-size:14px;">	
								COMING SOON
							</div>					
							@endif
						</div>
						<div class="text-center mt-3">
						@if($relatedproduct->Quantity > 0)
							@if($relatedproduct->variants()->where('Status',1)->exists() || $relatedproduct->Price==0)
								<a href="{{ url('prod/'.$relatedproduct->UniqueKey) }}" class="site-btn bg-dark mx-auto textyellow">More Details</a>
							@else
								<a href="javascript:void(0);" data-product-id="{{ $id }}" class="site-btn bg-dark mx-auto textyellow relatedAddToCart" onclick="this.blur(); return false;">{{__('labels.add_to_cart')}}</a>
							@endif
						@else
							<a href="javascript:void(0);" class="site-btn bg-dark mx-auto textyellow">Out of Stock</a>
						@endif
						</div>
					</div>
				</div> 
				@endforeach
            </div>
        </div>
    </section>
	@endif

    <!-- Product Details Section End -->
<div class="modal fade" id="enquiryModal" tabindex="-1" role="dialog" aria-labelledby="enquiryModalLabel" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">Enquiry Form</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
		<div id="emailusmsg" style="display:none"></div>
		<div id="error" style="display:none; color:red; text-align:center;"></div>
        <form name="enquiry_frm" method="post">
			<div class="row">
				<div class="col-md-12">
					<label>Name*</label>
					<input type="text" name="name" id="name" required placeholder="" maxlength="100" class="mb-15 form-control">
				</div>
				<div class="col-md-12">
					<label>Email*</label>
					<input type="email" name="email" id="email" required placeholder="" maxlength="100" class="mb-15">
				</div>				
				<div class="col-md-12">
					<label>Phone*</label>
					<input type="number" name="phone" id="phone" required placeholder="" maxlength="50" class="mb-15">
				</div>				
				<div class="col-md-12">
					<label>Message*</label>
					<textarea id="message" name="message" required class="mb-15"></textarea>
				</div>
			</div>
		</form>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" id="enquiryemailus">Submit</button>
      </div>
    </div>
  </div>
</div>
@endsection
@push('child-scripts')
<script type="text/javascript">
document.getElementById('submitquestion').addEventListener('click', function(){

	let email = document.getElementById('custemail').value;
	let name = document.getElementById('custname').value;
	let question = document.getElementById('question').value;
	let productname = document.getElementById('productname').value;
	let productcode = document.getElementById('productcode').value;
	let errorElement = document.getElementById('qaerror');

	if(name.trim() == '' || email.trim() == '' || question.trim() == '')
	{
		errorElement.innerHTML = 'All fields are required*';
		errorElement.style.display = 'block';
		return false;
	}

	if(!validateEmail(email)){
		errorElement.innerHTML = 'Invalid Email Format';
		errorElement.style.display = 'block';
		return false;
	}

	webApi.post("{{ url('submitqa') }}", {'productname': productname, 'productcode': productcode, 'name': name, 'email': email, 'question':question},
		function() {
			errorElement.style.display = 'none';
		})
		.done(function(response) {
			document.getElementById('qamsg').innerHTML = 'Your Enquiry Successfully Submitted';
			document.getElementById('qamsg').style.display = 'block';
			document.getElementById('custemail').value = '';
			document.getElementById('custname').value = '';
			document.getElementById('question').value = '';
		});
});

$(document).ready(function() {

	$('#submitreview').click(function() {
		var custid = $('#custid').val();
		
		if(custid > 0) {
			var rating = $('#rating').val();
			var comments = $('#comments').val();
			var token = "{!! csrf_token() !!}";
			var producid = $('#producid').val();
			
			$.ajax({
				type: "POST",
				url: '{{ url("/") }}/productrating',				
				data: {'prodid': producid, 'rating': rating, 'comments': comments, 'custid':custid},
				headers: {'X-CSRF-TOKEN': token},		
				success: function(response) {
					$('#reviewmsg').html('Your Review Successfully Updated');
					$('#reviewmsg').show();
				},error: function(ts) {				
					console.log("Error:"+ts.responseText);  
				}
			});
		} else {
			$('#reviewmsg').html('Please login to review this product!');
			$('#reviewmsg').show();
		}
	});
	
	$('#enquiryemailus').click(function() {
		var name = $('#name').val();		
		var email = $('#email').val();
		var phone = $('#phone').val();
		var message = $('#message').val();
		var productname = $('#productname').val();
		var token = "{!! csrf_token() !!}";
		if(name != '' && email != '' && phone != '' && message != '') {
			if(validateEmail(email)) {
				$('#error').hide();
				$.ajax({
					type: "POST",
					url: '{{ url("/") }}/enquiryemailus',				
					data: {'name': name, 'email': email, 'phone': phone, 'message':message, 'productname': productname},
					headers: {'X-CSRF-TOKEN': token},		
					success: function(response) {
						$('#emailusmsg').html('Enquiry Details Successfully Submitted');
						$('#emailusmsg').show();
						$('#name').val('');
						$('#email').val('');
						$('#phone').val('');
						$('#message').val('');
					},error: function(ts) {				
						console.log("Error:"+ts.responseText);  
					}
				});
			} else {
				$('#error').html('Invalid Email Format');
				$('#error').show();
			}
		} else {			
			$('#error').html('All fields are mandatory.');
			$('#error').show();
		}
	});
	
	$('#name').keydown(function (e) {
        if (e.ctrlKey || e.altKey) {
             e.preventDefault();
        } else {
            var key = e.keyCode;
			
            if(!((key==8)||(key==9)||(key==32)||(key==46)||(key>=65 && key<=90)||(key==190))) {
                e.preventDefault();
            }
        }
    });
});

function validateEmail(email)
{
    const re = /^(([^<>()[\]\\.,;:\s@"]+(\.[^<>()[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
    return re.test(String(email).toLowerCase());
}

let actualProductId = '{{ $productdetail->Id }}';

// variant change event to update price
document.getElementById('options')?.addEventListener('change', function(){

	let displayPrice = '{{ $displayprice }}';
	let variantDropdown = this;
	let variantId = this.value;
	if(variantId.length == 0) return;

	let pUpdateText = document.getElementById('p_update_text');
	pUpdateText.style.display = 'block';

	variantDropdown.disabled = true;

	webApi.post('{{ url("setOptionPrice") }}', {'prodid': actualProductId, 'optionid': variantId, 'displayprice': displayPrice})
		.done(response => {
			let result = response.split("#");
			document.getElementById('actualprice').innerHTML = '$'+result[0];
			document.getElementById('productprice').innerHTML = result[0];
			let actualgstprice = document.getElementById('actualgstprice');
			if(actualgstprice) actualgstprice.innerHTML = '$'+result[1];
			if(result[2] == 1) {
				document.getElementById('oldprice').innerHTML = '$'+result[3];
				let oldgstprice = document.getElementById('oldgstprice');
				if(oldgstprice) oldgstprice.innerHTML = '$'+result[4];
			}
	}).fail(error => {
		console.log("Error : " + JSON.stringify(error));
		window.location.reload();
	}).always(() => {
		pUpdateText.style.display = 'none';
		variantDropdown.disabled = false;
	});
});

function addToCartProduct(productData) {
	return webApi.post('{{ url("addtocart") }}', productData).done(response => {
		return response;
	}).fail(error => {
		console.log("Error : " + JSON.stringify(error));
		//window.location.reload();
	});
}

// related product add to cart button click event
document.querySelectorAll('.relatedAddToCart').forEach(function (btn) {
	btn.addEventListener('click', async function () {
		let productId = this.dataset.productId;
		let results = await addToCartProduct({ productId: productId, qty: 1, variantId: 0});
		if(results.status){
			document.getElementById('cartcount').innerText = results.data.cart_items;
			document.getElementById('mcartcount').innerText = results.data.cart_items;
			document.getElementById(`success${productId}`).style.display = "block";
			$('.box-Added-product').delay(3000).fadeOut('fast');
		}else{
			alert(results.message);
		}
	});
});

// add to cart button click event
document.querySelectorAll('.addToCartBtn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        
		let btnObj = this;
		btnObj.innerHTML = "{{__('labels.adding_to_cart')}}";

		let productId = this.dataset.productId;
		let redirecturl = '{{ request()->url() }}';
		let qty = parseInt(document.getElementById('qty').value);
		let optionsproduct = document.getElementById('optionsproduct').value;
		let variantId = 0;
		let allowSubmit = true;
		let maxqty = parseInt("{{ $maxqty }}");
		if(optionsproduct == 'YES') {
			variantId = document.getElementById('options').value;
			let optionColor = '#ced4da';
			if(variantId == ''){
				allowSubmit = false;
				optionColor = 'red';
				btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
			}
			$('#options').css(`border`, `1px solid ${optionColor}`);
		}

		if(allowSubmit) {
			if(qty > maxqty) {
				window.location = "{{ url('addtocartstatus/?returnurl=') }}"+redirecturl+"&pid="+ProdId+"&status=notavailable";
			} else {
				btnObj.disabled = true;
				let results = await addToCartProduct({ productId: productId, qty: qty, variantId: variantId }).always(() => {
					btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
					btnObj.disabled = false;
				});

				let returnValue = results.status;
				if(returnValue) $('html, body').animate({ scrollTop: 0 }, 1000);

				let alertDivS = document.getElementById(returnValue ? 'success'+productId : 'message'+productId);
				alertDivS.style.display = 'block';
				alertDivS.innerHTML = returnValue ? 
					"\"{{ $productdetail->EnName }}\" successfully added in your shopping cart!" : 
					"Something went wrong while add product in your shopping cart!";

				setTimeout(() => {
					let alertDivST = returnValue ? document.getElementById('success'+productId) : 
						document.getElementById('message'+productId);
					if(alertDivST){
						alertDivST.innerHTML = '';
						alertDivST.style.display = 'none';
					}
				},3000);

				btnObj.innerHTML = "{{__('labels.add_to_cart')}}";
				btnObj.disabled = false;
			}
		}
    });
});

// rating setup
document.querySelectorAll('.set-rating').forEach(function (e) {
	e.addEventListener('click', function() { document.getElementById('rating').value = this.dataset.rating });
});
</script>
@endpush
