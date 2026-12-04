@extends('user.layouts.app')
@section('title', 'Platform administration · SiteTrack Pro')
@section('contents')
<div class="content">
<h2>Platform administration</h2><p>Manage company access, plans and site limits. Company administrators cannot open this page.</p>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@foreach($companies as $company)<form method="post" action="{{ route('user.platform.update') }}" class="card mb-3">@csrf<input type="hidden" name="company" value="{{ $company->id }}"><div class="card-body"><h3>{{ $company->code }}</h3><div class="row g-3">
<div class="col-md-4"><label class="form-label">Company name</label><input class="form-control" name="name" value="{{ $company->name }}" maxlength="120" required></div>
<div class="col-md-2"><label class="form-label">Plan</label><select class="form-select" name="plan">@foreach(['free','starter','growth','legacy'] as $plan)<option value="{{ $plan }}" @selected($company->plan===$plan)>{{ ucfirst($plan) }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="active" @selected($company->status==='active')>Active</option><option value="suspended" @selected($company->status==='suspended')>Suspended</option></select></div>
<div class="col-md-2"><label class="form-label">Site limit</label><input class="form-control" type="number" name="site_limit" min="1" max="10000" value="{{ $company->site_limit }}" required></div><div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary" type="submit">Save company</button></div></div></div></form>@endforeach
{{ $companies->links() }}
</div>
@endsection
