@php
	$navLinks = [
		'orders'       => 'Orders',
		'orders/pending'  => 'Pending Orders',
		'quotations'     => 'Quotations',
		'personalinfo'   => 'Personal Info',
		'address'        => 'Addresses',
		'changepassword' => 'Change Password',
	];
	// Compare paths, not full URLs: host, http/https, port or a sub-folder install
	// can differ between the request URL and url(), which broke the match.
	$currentPath = trim(request()->path(), '/');

	// A page under a menu path is part of it (orders/info/123 -> Orders, quotations/5 -> Quotations).
	// Only the most specific (longest) match is active, so "orders/pending" does not also highlight "orders".
	$activePath = collect(array_keys($navLinks))
		->filter(fn ($path) => $currentPath === $path || str_starts_with($currentPath, $path . '/'))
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