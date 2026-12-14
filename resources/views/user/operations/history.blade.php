<div class="card mt-4"><div class="card-header"><h2 class="h5 mb-0">Evidence and history</h2></div><div class="card-body">
@if(($hideCommercialFiles ?? false) && !\App\Services\OperationsAccess::finance())<p>Commercial confirmation documents are available to authorised financial roles.</p>@else
@forelse($files as $file)<p><a href="{{ route('user.operations_file',['id'=>$file->id]) }}">{{ $file->name }}</a> <small>Uploaded {{ $file->created_at }}</small></p>@empty<p>No supporting files attached.</p>@endforelse
@endif
<ol>@foreach($events as $event)<li class="mb-3"><strong>{{ str_replace('_',' ',ucfirst($event->action)) }}</strong> · {{ $event->user_name ?? 'Former team member' }} · {{ $event->created_at }}@if($event->reason)<p class="mb-0">{{ $event->reason }}</p>@endif
@if(\App\Services\OperationsAccess::finance())<details><summary>Record snapshot</summary><pre class="p-2 border rounded text-wrap">{{ json_encode(['before'=>json_decode($event->before_data??'null',true),'after'=>json_decode($event->after_data,true)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif</li>@endforeach</ol>
</div></div>
