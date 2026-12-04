@extends('user.layouts.app')
@section('title', 'Dashboard - ' . Request()->settings->settings_title)
@section('contents')
<div class="content fd-dashboard">
    <div class="st-page-intro d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div><div class="fd-date">{{ now()->format('l, d F Y') }}</div><h1>Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening') }}, {{ Auth::user()->user_name }}<span class="fd-orange">.</span></h1><p>Your sites. Your priorities. A clear view of the work ahead.</p></div>
        <div class="d-flex align-items-center flex-wrap gap-2">
            <a href="{{ route('user.dashboard') }}" class="btn btn-icon btn-white" aria-label="Refresh dashboard"><i class="ti ti-refresh" aria-hidden="true"></i></a>
            @if(Helper::userHasPermission('user.add_project'))<a href="{{ route('user.add_project') }}" class="btn btn-primary"><i class="ti ti-plus me-1" aria-hidden="true"></i>New project</a>@endif
        </div>
    </div>
    @php
        $metrics = [
            ['sites', 'Active sites', $active_projects, 'ti-building', 'user.projects', 'Across your portfolio'],
            ['work', "Today's work", $todays_work, 'ti-calendar', 'user.daily_works', 'Daily work entries'],
            ['team', "Today's team", $today_workers, 'ti-users-group', 'user.labour_trackers', 'People on site'],
            ['approvals', 'Pending approvals', $pending_approvals, 'ti-bell', 'user.indents', 'Quotations and review'],
            ['issues', 'Open issues', $open_issues, 'ti-alert-triangle', 'user.issues', 'Track and resolve'],
            ['orders', "Today's orders", $todays_order, 'ti-package', 'user.orders', 'Purchase activity'],
        ];
    @endphp
    <section class="fd-metrics" aria-label="Workspace statistics">
        @foreach($metrics as [$key, $label, $value, $icon, $route, $hint])
        @if(Helper::userHasPermission($route))<a href="{{ route($route) }}" class="fd-metric dashboard-summary-link" data-stat="{{ $key }}"><span class="fd-metric-label">{{ $label }}<i class="ti {{ $icon }}" aria-hidden="true"></i></span><strong class="fd-metric-value">{{ $value }}</strong><span class="fd-metric-hint">{{ $hint }}</span></a>@endif
        @endforeach
    </section>
    <div class="fd-overview">
        @if(Helper::userHasPermission('user.projects') && Helper::userHasPermission('user.view_project'))
        <section aria-labelledby="fd-sites-title">
            <div class="fd-section-title"><h2 id="fd-sites-title">Your sites, at a glance</h2><a href="{{ route('user.projects') }}">All projects</a></div>
            <div class="fd-hero"><img src="{{ asset('assets/admin/images/field-desk/construction.jpg') }}" alt="" fetchpriority="high"><div class="fd-hero-top"><span>Company workspace</span><span>{{ $active_projects }} active {{ $active_projects == 1 ? 'site' : 'sites' }}</span></div><h2>Built on good work<span class="fd-orange">.</span></h2><p>Keep the people, materials and progress connected.</p><span class="fd-hero-caption">Construction image · illustrative</span></div>
            <div class="fd-portfolio-foot"><p><strong>{{ $active_projects ? 'The work is moving.' : 'Your next project starts here.' }}</strong>Open a site to see its daily workspace.</p><a class="btn btn-white" href="{{ route('user.projects') }}">Open projects</a></div>
        </section>
        @endif
        @if(Helper::userHasPermission('user.indents'))
        <section class="fd-radar" aria-labelledby="fd-radar-title"><span class="st-eyebrow">YOUR NEXT STEPS</span><h2 id="fd-radar-title">On your radar<span class="fd-orange">.</span></h2><p>Material requests awaiting quotations or review.</p>
            @forelse($pending_indents as $pending_indent)
            <a class="fd-attention-row" href="{{ route('user.indents') }}"><span class="fd-attention-icon"><i class="ti ti-clipboard" aria-hidden="true"></i></span><span><strong>{{ $pending_indent->project?->project_name ?? 'Project' }}</strong><small>{{ date('d M Y', strtotime($pending_indent->indent_date)) }} · Material request</small></span><span class="badge {{ $pending_indent->indent_status == 1 ? 'badge-pending-quotation' : 'badge-md-review' }}">{{ $pending_indent->indent_status == 1 ? 'Pending Quotation' : 'MD Review' }}</span></a>
            @empty<div class="fd-empty"><strong>You’re all caught up.</strong>New quotations and approvals will appear here.</div>@endforelse
            <a href="{{ route('user.indents') }}" class="btn btn-white mt-3">View all requests</a>
        </section>
        @endif
    </div>
    @if(Helper::userHasPermission('user.projects') && Helper::userHasPermission('user.view_project'))
    <section class="fd-progress-section" aria-labelledby="fd-progress-title"><div class="fd-section-title"><h2 id="fd-progress-title">Reported project progress</h2><span class="text-muted fs-13">From recorded BOQ quantities</span></div>
        @forelse($projects as $project)
        @php
            // Preserve the existing dashboard's reported progress calculation.
            $boqs = App\Models\ProjectBoq::where('pboq_project', $project->project_id)->get();
            $boq_total = array_sum(array_column($boqs->toArray(), 'pboq_amount'));
            $all_progress = App\Models\DailyProgress::join('project_boqs', 'project_boqs.pboq_id', 'daily_progress.dprogress_boq')->where('dprogress_project', $project->project_id)->get();
            $done_value = $all_progress->sum(fn ($entry) => $entry->dprogress_qty * $entry->pboq_rate);
            $total_average = max(0, min(100, round($boq_total > 0 ? ($done_value / $boq_total) * 100 : 0)));
        @endphp
        <article class="fd-progress-row"><div><h3>{{ $project->project_name }}</h3><p>{{ $project->project_location }} · {{ $project->client?->client_name ?? 'Client not assigned' }}</p></div><div class="fd-progress-track" role="progressbar" aria-label="{{ $project->project_name }} reported progress" aria-valuenow="{{ $total_average }}" aria-valuemin="0" aria-valuemax="100"><span style="width:{{ $total_average }}%"></span></div><strong class="fd-progress-percent">{{ $total_average }}%</strong></article>
        @empty<div class="fd-empty"><strong>No active projects yet.</strong>Your active sites and their progress will appear here.</div>@endforelse
    </section>
    @endif
</div>
@endsection
