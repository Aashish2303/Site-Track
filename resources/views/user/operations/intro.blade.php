<div class="st-page-intro"><span class="st-eyebrow">{{ $eyebrow ?? 'SITE OPERATIONS' }}</span><h1>{{ $heading }}</h1><p>{{ $description }}</p></div>
@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please check these details.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
