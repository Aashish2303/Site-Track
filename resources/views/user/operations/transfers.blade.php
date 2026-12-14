@extends('user.layouts.app')
@section('title','Site transfers · SiteTrack Pro')
@section('contents')
<div class="content">
@include('user.operations.intro',['heading'=>'Move stock between sites','description'=>'Dispatch from this site, then let the receiving site confirm each arrival. Central purchases remain unchanged.'])
@php($projectNames=$projects->pluck('project_name','project_id'))
<div class="card mb-4"><div class="card-header"><h2 class="h5 mb-0">Incoming and outgoing transfers</h2></div><div class="card-body table-responsive"><table class="table"><thead><tr><th>Reference</th><th>From → To</th><th>Material</th><th>Dispatched</th><th>Received</th><th>In transit</th><th>Status</th></tr></thead><tbody>
@forelse($transfers as $t)<tr><td><a href="{{ route('user.transfer',['id'=>$t->id]) }}">{{ $t->reference }}</a></td><td>{{ $projectNames[$t->from_project_id]??'Archived site' }} → {{ $projectNames[$t->to_project_id]??'Archived site' }}</td><td>{{ $t->material_name }} / {{ $t->unit_name }}</td><td>{{ $t->quantity }}</td><td>{{ $t->received_qty }}</td><td>{{ round($t->quantity-$t->received_qty,4) }}</td><td>{{ str_replace('_',' ',$t->status) }}</td></tr>@empty<tr><td colspan="7">No site transfers yet.</td></tr>@endforelse
</tbody></table>{{ $transfers->links('pagination::bootstrap-5') }}</div></div>
@if(\App\Services\OperationsAccess::can('dispatch_transfer'))
<div class="card"><div class="card-header"><h2 class="h5 mb-0">Dispatch from {{ $workspaceProject->project_name }}</h2></div><div class="card-body"><form method="POST" action="{{ route('user.dispatch_transfer') }}" enctype="multipart/form-data" class="row g-3">@include('user.operations.key')
<div class="col-md-6"><label class="form-label" for="transfer-site">Receiving site</label><select id="transfer-site" name="to_project_id" class="form-select" required><option value="">Choose site</option>@foreach($projects as $p)@if($p->project_id!=$workspaceProject->project_id)<option value="{{ $p->project_id }}" @selected(old('to_project_id')==$p->project_id)>{{ $p->project_name }}</option>@endif @endforeach</select></div>
<div class="col-md-6"><label class="form-label" for="transfer-material">Material</label><select id="transfer-material" name="material_id" class="form-select" required><option value="">Choose material</option>@foreach($materials as $m)<option value="{{ $m->material_id }}" @selected(old('material_id')==$m->material_id)>{{ $m->material_name }} ({{ $m->unit_name }})</option>@endforeach</select></div>
<div class="col-md-4"><label class="form-label" for="transfer-date">Dispatch date</label><input id="transfer-date" class="form-control" type="date" name="dispatched_on" max="{{ date('Y-m-d') }}" value="{{ old('dispatched_on',date('Y-m-d')) }}" required></div>
<div class="col-md-4"><label class="form-label" for="transfer-quantity">Quantity</label><input id="transfer-quantity" class="form-control" type="number" name="quantity" step="0.0001" min="0.0001" value="{{ old('quantity') }}" required></div>
<div class="col-md-4"><label class="form-label" for="transfer-reference">Dispatch / vehicle reference</label><input id="transfer-reference" class="form-control" name="reference" maxlength="120" value="{{ old('reference') }}" required></div>
<div class="col-12"><label class="form-label" for="transfer-notes">Notes</label><textarea id="transfer-notes" name="notes" class="form-control" maxlength="2000">{{ old('notes') }}</textarea></div>@include('user.operations.evidence')
<div class="col-12"><button class="btn btn-primary">Dispatch stock</button></div></form></div></div>@endif
</div>@endsection
