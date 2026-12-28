@extends('layouts.app')
@section('content')

<section id="breadcrumbs" class="breadcrumbs">
  <div class="container">
	<ol>
		<li><a href="{{ url('/') }}">Home</a></li>
		
		<li><div class="pageheading">Types</div></li>
	</ol>
  </div>
</section>

<!-- Category Area -->
        <section class="category">
            <div class="container">
                <div class="row">
                    
					
                    <div class="col-md-12">
                        <div class="product-box">
                            <div class="cat-box d-flex justify-content-between">
                                <!-- Nav tabs -->
                                
                                <div class="sortby">
                                    <span>Sort By</span>
                                    <select class="sort-box" id="sortby" name="sortby">
                                        <option value="DisplayOrder" @if($sortby == 'DisplayOrder') selected @endif>Position</option>
                                        <option value="EnName" @if($sortby == 'EnName') selected @endif>Name</option>                                        
                                    </select>
                                </div>
                                <div class="show-item">
                                    <span>Show</span>
                                    <select class="show-box" id="showrecord" name="showrecord">
                                        <option value="20" @if($show == 20) selected @endif>20</option>
                                        <option value="28" @if($show == 28) selected @endif>28</option>
                                        <option value="36" @if($show == 36) selected @endif>36</option>
                                    </select>
                                </div>
								
                                <div class="page" style="display:none;">
									@if($types->total() == 0)
										<p>Page 0 of 0</p>
									@else
										<p>Page {{ $page }} of {{ $types->lastPage() }}</p>
									@endif
                                </div>
                            </div>
                            <!-- Tab panes -->
							
                            <div class="tab-content">
                                <div class="tab-pane fade show active" id="grid" role="tabpanel">
                                    <div class="row" id="typeslist">	
										@include('frontend.product.partials.type-cards')
                                    </div>
                                </div>
                                
                            </div>
							
							<div class="pagination-box" style="float:right;">
								@include('includes.loadmore', ['paginator' => $types, 'list' => '#typeslist', 'endpoint' => 'gettypeslist', 'filters' => ['sortby' => $sortby]])
							</div>
                            
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <!-- End Category Area -->
@endsection
