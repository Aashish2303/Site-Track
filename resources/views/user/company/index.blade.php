@extends('user.layouts.app')
@section('title', 'Company workspace · SiteTrack Pro')
@section('contents')
<div class="content">
<div class="card"><div class="card-body"><h2>{{ $company->name }}</h2><p>Your company workspace</p>
<dl><dt>Company code</dt><dd><strong>{{ $company->code }}</strong> — share this with your team for sign-in</dd><dt>Plan</dt><dd>{{ ucfirst($company->plan) }}</dd><dt>Sites</dt><dd>{{ $sites }} of {{ $company->site_limit }}</dd></dl>
<p>Your team, company settings and project records belong to this workspace.</p><div class="d-flex gap-2 flex-wrap"><a class="btn btn-primary" href="{{ route('user.users') }}">Manage team</a><a class="btn btn-light" href="{{ route('user.roles') }}">Roles & permissions</a><a class="btn btn-light" href="{{ route('user.settings') }}">Company settings</a><a class="btn btn-light" href="{{ route('user.projects') }}">Projects</a></div>
@if(auth()->user()->is_platform_admin)<p class="mt-4"><a href="{{ route('user.platform') }}">Open platform administration</a></p>@endif
</div></div>
</div>
@endsection
