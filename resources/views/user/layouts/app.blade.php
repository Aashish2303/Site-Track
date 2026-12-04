<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
<meta charset="utf-8">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta http-equiv="content-type" content="text/html;charset=UTF-8" />
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>@yield('title')</title>
@include('user.partials.style')
@yield('custom_style')
@include('user.partials.core-style')
</head>
<body class="st-app" data-navigation="{{ ($inProjectWorkspace ?? false) ? 'project' : 'global' }}">
<div class="main-wrapper">
   @include('user.partials.header')
   @include('user.partials.sidebar')
   <div class="page-wrapper">
      @include('user.workspace.context')
      @yield('contents')
      @include('user.partials.footer')
   </div>
</div>
@include('user.partials.script')
@yield('custom_script')
<script src="{{ asset(config('constants.admin_path').'js/sitetrack-core.js') }}?v={{ filemtime(public_path(config('constants.admin_path').'js/sitetrack-core.js')) }}"></script>
<script src="{{ asset(config('constants.admin_path').'js/sitetrack-workspace.js') }}?v={{ filemtime(public_path(config('constants.admin_path').'js/sitetrack-workspace.js')) }}" data-project="{{ app(\App\Services\ProjectContext::class)->scoped ? ($workspaceProject->project_id ?? '') : '' }}"></script>
</body>
</html>
