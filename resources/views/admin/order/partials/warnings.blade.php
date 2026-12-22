{{--
	Data warnings of the order pages ($warnings from OrderController: [alert type, text, link, link text]).
--}}
@foreach($warnings ?? [] as $warning)
	<div class="alert alert-{{ $warning[0] }} py-2 mb-2">
		{{ $warning[1] }}
		@if(!empty($warning[2]))
			<a href="{{ $warning[2] }}" class="alert-link ml-1">{{ $warning[3] ?? 'Show' }}</a>
		@endif
	</div>
@endforeach
