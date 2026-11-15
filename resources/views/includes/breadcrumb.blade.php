<section id="breadcrumbs" class="breadcrumbs">
  <div class="container">
	<ol>
		<li><a href="{{ url('/') }}">Home</a></li>
		@if(isset($grand_parent_name) && trim($grand_parent_name)!='')
		<li><a href="{{ url('category/'.$grand_parent_url) }}">{{ $grand_parent_name }}</a></li>
		@endif
		@if(isset($parent_name) && trim($parent_name)!='')
		<li><a href="{{ url('type/'.$parent_url) }}">{{ $parent_name }}</a></li>
		@endif
		@if(isset($child_page) && trim($child_page)!='')
		<li>{{$page_title}}</li>
		<li><div class="pageheading">{{$child_page}}</div></li>
		@else
		<li><div class="pageheading">{{$page_title}}</div></li>
		@endif
	</ol>
  </div>
</section>