@php
	$navLinks = [
		'orders'       => 'Orders',
		'orders/pending'  => 'Pending Orders',
		'quotations'     => 'Quotations',
		'personalinfo'   => 'Personal Info',
		'address'        => 'Addresses',
		'changepassword' => 'Change Password',
	];
	$currentUrl = url()->current();

	// Only the most specific (longest) matching path is active, so
	// "orders/pending" does not also highlight "orders".
	$activePath = collect(array_keys($navLinks))
		->filter(fn ($path) => $currentUrl === url($path) || str_starts_with($currentUrl, url($path) . '/'))
		->sortByDesc(fn ($path) => strlen($path))
		->first();
@endphp
<div class="col-12 col-md-3">
	<nav class="mb-10 mb-6 mb-md-0">
		<div class="list-group list-group-sm list-group-strong list-group-flush-x">
			@foreach($navLinks as $path => $label)
			@php $linkUrl = url($path); @endphp
			<a class="list-group-item list-group-item-action dropright-toggle {{ $path === $activePath ? 'active' : '' }}" href="{{ $linkUrl }}">{{ $label }}</a>
			@endforeach
			<a class="list-group-item list-group-item-action dropright-toggle" href="{{ url('logout') }}">Logout</a>
		</div>
	</nav>
</div>