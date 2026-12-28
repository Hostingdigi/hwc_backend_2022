{{--
	"Load More" button of the storefront listings: adds the next page of cards below the list.
	Shown only while there are more pages; one request at a time; after an error the same page can be tried again.
	$paginator: the listed page (->paginate()); $list: selector of the row the cards go in;
	$endpoint: 'getproductslist' or 'gettypeslist'; $filters: what the page is filtered and sorted by.
--}}
@if($paginator->hasMorePages())
<a href="javascript:void(0);" id="loadmore" class="loadmorebtn mx-auto">Load More</a>
@push('child-scripts')
<script type="text/javascript">
$(document).ready(function() {
	var page = {{ $paginator->currentPage() }};
	var lastPage = {{ $paginator->lastPage() }};
	var filters = @json($filters + ['show' => $paginator->perPage()]);
	var loading = false;

	$('#loadmore').click(function() {
		if (loading) {
			return; // a second click while loading would mix up the pages
		}
		loading = true;
		var btn = $(this).text('Loading...');
		$.ajax({
			type: "POST",
			url: @json(url($endpoint)),
			data: $.extend({'page': page + 1}, filters),
			headers: {'X-CSRF-TOKEN': "{{ csrf_token() }}"},
			success: function(response) {
				page++;
				$(@json($list)).append(response);
				if (page >= lastPage || $.trim(response) === '') {
					btn.hide();
				}
			},
			error: function(ts) {
				console.log("Error:" + ts.status);
			},
			complete: function() {
				loading = false;
				btn.text('Load More');
			}
		});
	});
});
</script>
@endpush
@endif
