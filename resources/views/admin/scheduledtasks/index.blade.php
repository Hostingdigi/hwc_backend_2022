@include('admin.includes.header')
<body class="horizontal-layout horizontal-menu 2-columns  navbar-floating footer-static  " data-open="hover" data-menu="horizontal-menu" data-col="2-columns">

@include('admin.includes.topmenu')
@include('admin.includes.mainmenu')

<div class="app-content content" style="background-color:#fff;">
        <div class="content-overlay"></div>
        <div class="header-navbar-shadow"></div>
        <div class="content-wrapper" style="width:85%; margin:0 auto;">
            <div class="content-header row mb-2">
                <div class="content-header-left col-md-12 col-12 mb-2">
                    <div class="row breadcrumbs-top">
                        <div class="col-12">
                            <h2 class="content-header-title float-left mb-0">Scheduled Tasks</h2>
                        </div>
                    </div>
                </div>
            </div>
            <div class="content-body">
            <section>
				@if (session('success'))
					<div class="alert alert-success alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('success') }}</p>
					</div>
				@endif
				@if (session('error'))
					<div class="alert alert-danger alert-dismissible fade show" role="alert">
						<button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<p class="mb-0">{{ session('error') }}</p>
					</div>
				@endif
				@if ($errors->any())
					<div class="alert alert-danger"><p class="mb-0">{{ $errors->first() }}</p></div>
				@endif

				<p class="text-muted mb-1">
					Times are {{ config('app.timezone') }} (now {{ now()->format('d M Y H:i') }}).
					Cron (scheduler):
					@if ($schedulerLastRun)
						last ran {{ $schedulerLastRun->diffForHumans() }}
						@if ($schedulerLastRun->lt(now()->subMinutes(5))) <span class="badge badge-danger">Not running?</span> @endif
					@else
						<span class="badge badge-danger">no record</span>
					@endif
					&nbsp;|&nbsp; Catch-up (hourly):
					@if ($catchUpLastRun)
						last ran {{ $catchUpLastRun->started_at->format('d M Y H:i') }}
					@else
						no record
					@endif
				</p>

				<h4 class="mt-2">Today</h4>
				<div class="table-responsive">
					<table class="table table-bordered" id="scheduled-today">
						<thead>
							<tr style="background:#CCC;">
								<th>TASK</th>
								<th>DUE</th>
								<th>TODAY</th>
								<th>LAST SUCCESS</th>
								<th>ACTION</th>
							</tr>
						</thead>
						<tbody>
						@foreach ($summary as $item)
							<tr>
								<td><code>{{ $item['task'] }}</code></td>
								<td>{{ $item['due'] }}</td>
								<td>
									@switch($item['state'])
										@case('success')
											<span class="badge badge-success">OK</span> {{ $item['last']->started_at->format('H:i') }}
											@if ($item['last']->trigger !== 'schedule') ({{ $item['last']->trigger }}) @endif
											@break
										@case('running')
											<span class="badge badge-warning">RUNNING</span> since {{ $item['last']->started_at->format('H:i') }}
											@break
										@case('failed')
											<span class="badge badge-danger">FAILED</span> {{ $item['attempts'] }} attempt(s)
											<div class="small text-danger">{{ \Illuminate\Support\Str::limit((string) $item['last']->output, 150) }}</div>
											@break
										@case('missing')
											<span class="badge badge-danger">MISSED</span>
											@break
										@default
											<span class="badge badge-secondary">Not due yet</span>
									@endswitch
								</td>
								<td>{{ $item['lastSuccess'] ? $item['lastSuccess']->started_at->format('d M Y H:i') : 'Never' }}</td>
								<td>
									@if ($item['state'] !== 'running')
									<form method="post" action="{{ url('/admin/scheduled-tasks/run') }}" class="d-inline" onsubmit="return confirm('Run {{ $item['task'] }} now?');">
										@csrf
										<input type="hidden" name="task" value="{{ $item['task'] }}">
										<button type="submit" class="btn btn-sm btn-outline-primary">Run now</button>
									</form>
									@endif
								</td>
							</tr>
						@endforeach
						</tbody>
					</table>
				</div>

				<h4 class="mt-2">Run history</h4>
				<form method="get" action="{{ url('/admin/scheduled-tasks') }}" class="row mb-0">
					<div class="col-md-4 mb-1">
						<select name="task" class="form-control">
							<option value="">All tasks</option>
							@foreach ($taskNames as $name)
								<option value="{{ $name }}" @selected($taskFilter === $name)>{{ $name }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<select name="status" class="form-control">
							<option value="">All statuses</option>
							@foreach ($statuses as $value)
								<option value="{{ $value }}" @selected($statusFilter === $value)>{{ ucfirst($value) }}</option>
							@endforeach
						</select>
					</div>
					<div class="col-md-3 mb-1">
						<button type="submit" class="btn btn-primary">Filter</button>
						@if ($taskFilter !== '' || $statusFilter !== '')
							<a href="{{ url('/admin/scheduled-tasks') }}" class="btn btn-outline-secondary">Clear</a>
						@endif
					</div>
				</form>

				<p class="text-muted">{{ $runs->total() }} run(s), kept for {{ \App\Services\ScheduledTasks::KEEP_DAYS }} days</p>

				<div class="table-responsive">
					<table class="table table-striped table-bordered" id="scheduled-runs">
						<thead>
							<tr style="background:#CCC;">
								<th>STARTED</th>
								<th>TASK</th>
								<th>TRIGGER</th>
								<th>STATUS</th>
								<th>DURATION</th>
								<th>OUTPUT</th>
							</tr>
						</thead>
						<tbody>
						@forelse ($runs as $run)
							<tr>
								<td style="white-space:nowrap;">{{ $run->started_at->format('d M Y H:i:s') }}</td>
								<td><code>{{ $run->task }}</code></td>
								<td>{{ $run->trigger }}</td>
								<td>
									@if ($run->status === \App\Models\ScheduledTaskRun::SUCCESS) <span class="badge badge-success">Success</span>
									@elseif ($run->status === \App\Models\ScheduledTaskRun::FAILED) <span class="badge badge-danger">Failed</span>
									@else <span class="badge badge-warning">Running</span>
									@endif
									@if ($run->exit_code !== null && $run->exit_code !== 0) <div class="small text-muted">exit {{ $run->exit_code }}</div> @endif
								</td>
								<td style="white-space:nowrap;">{{ $run->duration_ms !== null ? number_format($run->duration_ms / 1000, 2) . ' s' : '' }}</td>
								<td style="max-width:420px;">
									@if ($run->output)
										@if (mb_strlen($run->output) > 120)
											<details>
												<summary>{{ \Illuminate\Support\Str::limit(str_replace(["\r", "\n"], ' ', $run->output), 120) }}</summary>
												<pre style="white-space:pre-wrap; font-size:12px; margin:5px 0 0;">{{ $run->output }}</pre>
											</details>
										@else
											<span style="white-space:pre-wrap;">{{ $run->output }}</span>
										@endif
									@endif
								</td>
							</tr>
						@empty
							<tr><td colspan="6" align="center">No Records Found</td></tr>
						@endforelse
						</tbody>
					</table>
				</div>
				<div class="row" style="padding:10px 0;">
					<div class="col-md-12">
						{{ $runs->links('pagination::bootstrap-4') }}
					</div>
				</div>
            </section>
            </div>
        </div>
</div>
    <div class="sidenav-overlay"></div>
    <div class="drag-target"></div>
@include('admin.includes.footer')
