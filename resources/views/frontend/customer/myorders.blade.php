@extends('layouts.app')
@section('content')
@includeIf('includes.breadcrumb',['page_title' => 'My Account', 'child_page' => 'Orders'])
 <!-- MyAccount -->
       <section class="pt-7 pb-12">
      <div class="container">
        <div class="row">
          <div class="col-12 text-center">

            <!-- Heading -->
            <h3 class="mb-10">Orders</h3>

          </div>
        </div>
        <div class="row">
			@includeIf('frontend.customer.leftnav')
			
          <div class="col-12 col-md-9">
			@if($orders->isNotEmpty())
				@include('frontend.customer.partials.order-cards')
			@else
				<div class="row"><div class="col-md-12">No Orders Found!</div></div>
			@endif

			{{-- 20 per page, ?page=N in the address bar --}}
			@include('includes.pagination', ['paginator' => $orders])
			
          </div>
        </div>
      </div>
    </section>
        <!-- End MyAccount -->
@endsection
@push('child-scripts')
<script type="text/javascript">
$(document).ready(function() {
	var email = $('#cust_email').val();
	var token = "{!! csrf_token() !!}";
	$.ajax({
		type: "POST",
		url: '{{ url("/") }}/chkcustomerexist',				
		data: {'id': 0, 'email': email},
		headers: {'X-CSRF-TOKEN': token},		
		success: function(response) {			
			if(response == 1) {				
				$('#emailerror').toggle();
				$('#allowsubmit').val('NO');
			} else {
				$('#allowsubmit').val('YES');
			}
		},error: function(ts) {				
			console.log("Error:"+ts.responseText);  
		}
	});
});

function checkformsubmit() {
	var allowsubmit = $('#allowsubmit').val();
	if(allowsubmit == 'NO') {
		return false;
	}
}
</script>
@endpush