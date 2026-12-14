@extends('user.layouts.app')
@section('title','Client change · SiteTrack Pro')
@section('contents')<div class="content">
@include('user.operations.intro',['heading'=>$change->title,'description'=>'Client request by '.$change->requested_by.' · '.$change->requested_on.' · Revision '.$change->revision])
<a href="{{ route('user.client_changes') }}" class="btn btn-white mb-4">All changes</a>
<div class="card mb-4"><div class="card-body"><h2 class="h5">{{ ucfirst($change->state) }} · {{ $change->quantity }} {{ $change->unit }}</h2><p>{{ $change->description }}</p><p>{{ $change->location }}</p>
@if(\App\Services\OperationsAccess::finance())<p>Estimate: {{ $change->rate===null ? 'Not priced' : 'INR '.Helper::moneyFormat($change->quantity*$change->rate) }}</p>@endif
@if($change->state==='approved')<p>Client confirmation: {{ $change->client_confirmation }}</p><p>{{ $change->decision_note }}</p><p>Approved scope has its own extra BOQ item. <a href="{{ route('user.boq_tracker') }}">Open BOQ</a></p>@elseif($change->state==='rejected')<p>{{ $change->decision_note }}</p>@else<p class="text-warning">Approval is pending. Confirm scope before starting extra work.</p>@endif</div></div>
@if($change->state==='proposed' && \App\Services\OperationsAccess::can('record_client_change'))<details class="card mb-4"><summary class="card-header">Revise this request</summary><div class="card-body">@include('user.operations.change-form')</div></details>@endif
@if($change->state==='proposed' && \App\Services\OperationsAccess::can('review_client_change'))<div class="card"><div class="card-header"><h2 class="h5 mb-0">Record the client's decision</h2></div><div class="card-body"><p>Record an actual client confirmation, such as a signed change order or referenced message. This records your team's evidence; it does not send an approval request to the client.</p>
<form method="POST" action="{{ route('user.review_client_change',['id'=>$change->id]) }}" enctype="multipart/form-data" class="row g-3">@include('user.operations.key')<input type="hidden" name="revision" value="{{ $change->revision }}">
<div class="col-md-4"><label class="form-label" for="change-decision">Decision</label><select id="change-decision" name="decision" class="form-select"><option value="approved">Approved by client</option><option value="rejected">Rejected</option></select></div>
<div class="col-md-4"><label class="form-label" for="final-rate">Agreed unit rate (INR)</label><input id="final-rate" class="form-control" name="rate" type="number" min="0" step="0.0001" value="{{ old('rate',$change->rate) }}"></div>
<div class="col-md-4"><label class="form-label" for="client-confirmation">Client confirmation reference</label><input id="client-confirmation" class="form-control" name="client_confirmation" maxlength="200" value="{{ old('client_confirmation') }}"></div>
<div class="col-12"><label class="form-label" for="decision-note">Decision / pricing basis</label><textarea id="decision-note" class="form-control" name="decision_note" maxlength="2000" required>{{ old('decision_note') }}</textarea></div>@include('user.operations.evidence',['fileId'=>'decision-file'])<div class="col-12"><button class="btn btn-primary">Record decision</button></div></form></div></div>@endif
@include('user.operations.history',['hideCommercialFiles'=>true])
</div>@endsection
