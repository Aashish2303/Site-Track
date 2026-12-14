@extends('user.layouts.app')
@section('title','Transfer · SiteTrack Pro')
@section('contents')<div class="content">
@include('user.operations.intro',['heading'=>$transfer->reference,'description'=>($projects[$transfer->from_project_id]??'Archived site').' → '.($projects[$transfer->to_project_id]??'Archived site')])
<a class="btn btn-white mb-4" href="{{ route('user.material_transfers') }}">All transfers</a>
<div class="card mb-4"><div class="card-body"><h2 class="h5">{{ $transfer->material_name }}</h2><p>Dispatched {{ $transfer->quantity }} {{ $transfer->unit_name }} on {{ $transfer->dispatched_on }} · Received {{ $transfer->received_qty }} · In transit {{ round($transfer->quantity-$transfer->received_qty,4) }}</p><p>{{ $transfer->notes }}</p>
<table class="table"><thead><tr><th>Received on</th><th>Quantity</th><th>Notes</th></tr></thead><tbody>@forelse($receipts as $r)<tr><td>{{ $r->received_on }}</td><td>{{ $r->quantity }} {{ $transfer->unit_name }}</td><td>{{ $r->notes }}</td></tr>@empty<tr><td colspan="3">The destination has not confirmed arrival.</td></tr>@endforelse</tbody></table></div></div>
@if($transfer->to_project_id==$workspaceProject->project_id && $transfer->status==='in_transit' && \App\Services\OperationsAccess::can('receive_transfer'))
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Confirm arrival at this site</h2></div><div class="card-body"><form method="POST" action="{{ route('user.receive_transfer',['id'=>$transfer->id]) }}" enctype="multipart/form-data" class="row g-3">@include('user.operations.key')
<div class="col-md-6"><label class="form-label" for="received-date">Received on</label><input id="received-date" class="form-control" name="received_on" type="date" min="{{ $transfer->dispatched_on }}" max="{{ date('Y-m-d') }}" value="{{ old('received_on',date('Y-m-d')) }}" required></div>
<div class="col-md-6"><label class="form-label" for="received-quantity">Quantity actually received</label><input id="received-quantity" class="form-control" name="quantity" type="number" step="0.0001" min="0.0001" max="{{ $transfer->quantity-$transfer->received_qty }}" value="{{ old('quantity') }}" required></div>
<div class="col-12"><label class="form-label" for="received-note">Condition / receiving note</label><textarea id="received-note" name="notes" class="form-control" maxlength="2000">{{ old('notes') }}</textarea></div>@include('user.operations.evidence')<div class="col-12"><button class="btn btn-primary">Confirm received quantity</button></div>
</form></div></div>@else<p>Only the receiving site can confirm arrival. Switch to that site's workspace to receive outstanding stock.</p>@endif
@include('user.operations.history')
</div>@endsection
