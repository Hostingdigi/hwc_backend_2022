@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

<!-- END: Head-->
@include('admin.includes.topmenu')
<!-- BEGIN: Body-->
@include('admin.includes.mainmenu')

@if($canViewOrders)
    <!-- BEGIN: Header-->
<div class="app-content content">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper">
            <div class="content-header row">
            </div>
            <div class="content-body">
                <!-- Dashboard Ecommerce Starts -->
                <section id="dashboard-ecommerce">
                    
                    <div class="row">
                        <div class="col-lg-8 col-md-6 col-12">
						
							@foreach(['overall' => 'Overall', 'this_month' => 'This Month ('.now()->format('M Y').')', 'last_month' => 'Last Month ('.now()->startOfMonth()->subMonth()->format('M Y').')'] as $period => $title)
							<div class="card">
                                <div class="card-header d-flex justify-content-between align-items-end">
                                    <h4 class="card-title">{{ $title }} Sales</h4>
                                    
                                </div>
                                <div class="card-content">
                                    <div class="card-body pb-0">
										<div class="row">
											<div class="col-md-4">
												<p class="mb-50 text-bold-600">Sales</p>
                                                <h2 class="text-bold-400">
                                                    <span class="text-success">S${{ number_format($sales[$period]['total'], 2) }}</span>
                                                </h2>
											</div>
											<div class="col-md-4">
												<p class="mb-50 text-bold-600">Paid</p>
                                                <h2 class="text-bold-400">
                                                    <span>S${{ number_format($sales[$period]['paid'], 2) }}</span>
                                                </h2>
											</div>
											<div class="col-md-4">
												<p class="mb-50 text-bold-600">Pending</p>
                                                <h2 class="text-bold-400">                                                    
                                                    <span>S${{ number_format($sales[$period]['pending'], 2) }}</span>
                                                </h2>
											</div>
										</div>
                                        
                                        
                                    </div>
                                </div>
                            </div>
							@endforeach
                        </div>
                        <div class="col-lg-4 col-md-6 col-12">
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-end">
                                    <h4 class="mb-0">Overall Overview</h4>
                                    <p class="font-medium-5 mb-0"><i class="feather icon-help-circle text-muted cursor-pointer"></i></p>
                                </div>
                                <div class="card-content">
                                    <div class="card-body px-0 pb-0">
                                        <div id="goal-overview-chart" class="mt-75"></div>
                                        <div class="row text-center mx-0">
                                            <div class="col-6 border-top border-right d-flex align-items-between flex-column py-1">
                                                <p class="mb-50">Paid ({{ $paidPercentage }}%)</p>
                                                <p class="font-large-1 text-bold-700">{{ number_format($sales['overall']['paid'], 2) }}</p>
                                            </div>
                                            <div class="col-6 border-top d-flex align-items-between flex-column py-1">
                                                <p class="mb-50">Pending ({{ $pendingPercentage }}%)</p>
                                                <p class="font-large-1 text-bold-700">{{ number_format($sales['overall']['pending'], 2) }}</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
					
					<div class="card">
						<div class="card-header d-flex justify-content-between align-items-end">
							<h4 class="mb-0">Recent Orders</h4>
						</div>
						<div class="card-content">
							<div class="card-body px-0 pb-0">
								<div class="row">
									<div class="col-md-12 col-12">
										<div class="table-responsive">
										<table class="table table-striped dataex-html5-selectors" id="subscriber">
										<thead>
											<tr style="background:#CCC;">                                    
												<th>Order Id</th>                                                                        
												<th>Date</th>
												<th>Customer Name</th>
												<th>Amount</th>
												<th>Invoice Type</th>
												<th>Delivery In</th>
												<th>Status</th>
												<th>Actions</th>
											</tr>
										</thead>
										<tbody>
										@forelse($recentOrders as $order)
												<tr>
														
														<td>
														{{ $order->order_id }}
														</td>
														<td>{{ date('d M Y', strtotime($order->date_entered)) }}</td>
														<td>{{ $order->bill_fname }} {{ $order->bill_lname }}</td>
														<td>S${{ $order->payable_amount }}</td>
														<td>
															@if($order->order_type == "1")
																Online Order
															@else
																Quotation
															@endif
														</td>
														<td>@if(str_contains($shippingNames[$order->ship_method] ?? '', 'Self Collection')) Self Collection @elseif($order->delivery_times == 1) Single Delivery @else Multiple Delivery @endif</td>
														<td>{{ \App\Models\OrderMaster::STATUSES[(int) $order->order_status] ?? '' }}</td>
														<td align="center">											
														<a href="{{ url('/admin/orders/'.$order->order_id) }}"><i class="fa fa-search" aria-hidden="true"></i></a>
														</td>
												</tr>
										@empty
											<tr><td colspan="8" align="center">No Records Found</td></tr>
										@endforelse
										</tbody>
										</table>
									</div>                        
								</div>
							</div>
						</div>
					</div>		
                </section>
                <!-- Dashboard Ecommerce ends -->

            </div>
        </div>
    </div>
    <!-- END: Content-->
@endif
    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')

@if($canViewOrders)
<script type="text/javascript">
$(window).on("load", function () {
	var $primary = '#7367F0';
	var $success = '#28C76F';
	var $danger = '#EA5455';
	var $warning = '#FF9F43';
	var $info = '#00cfe8';
	var $primary_light = '#A9A2F6';
	var $danger_light = '#f29292';
	var $success_light = '#55DD92';
	var $warning_light = '#ffc085';
	var $info_light = '#1fcadb';
	var $strok_color = '#b9c3cd';
	var $label_color = '#e7e7e7';
	var $white = '#fff';
	
	var goalChartoptions = {
	chart: {
	  height: 250,
	  type: 'radialBar',
	  sparkline: {
		enabled: true,
	  },
	  dropShadow: {
		enabled: true,
		blur: 3,
		left: 1,
		top: 1,
		opacity: 0.1
	  },
	},
	colors: [$success],
	plotOptions: {
	  radialBar: {
		size: 110,
		startAngle: -150,
		endAngle: 150,
		hollow: {
		  size: '77%',
		},
		track: {
		  background: $strok_color,
		  strokeWidth: '50%',
		},
		dataLabels: {
		  name: {
			show: false
		  },
		  value: {
			offsetY: 18,
			color: '#99a2ac',
			fontSize: '4rem'
		  }
		}
	  }
	},
	fill: {
	  type: 'gradient',
	  gradient: {
		shade: 'dark',
		type: 'horizontal',
		shadeIntensity: 0.5,
		gradientToColors: ['#00b5b5'],
		inverseColors: true,
		opacityFrom: 1,
		opacityTo: 1,
		stops: [0, 100]
	  },
	},
	series: [{{ $paidPercentage }}],
	stroke: {
	  lineCap: 'round'
	},

  }

  var goalChart = new ApexCharts(
	document.querySelector("#goal-overview-chart"),
	goalChartoptions
  );

  goalChart.render();
});	

</script>
@endif
