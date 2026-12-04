<!DOCTYPE html>
<html lang="en" data-bs-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create your company · SiteTrack Pro</title>
<link rel="stylesheet" href="{{ asset('assets/admin/css/bootstrap.min.css') }}"><link rel="stylesheet" href="{{ asset('assets/admin/css/style.css') }}">@include('user.partials.core-style')</head>
<body class="st-auth"><div class="st-auth-shell">@include('user.partials.auth-story')
<main class="st-auth-form-area"><form method="post" action="{{ route('user.signup.submit') }}" class="st-auth-form">@csrf
<span class="st-eyebrow">Your company, connected</span><h2>Create your workspace.</h2><p>Start free with up to {{ config('tenancy.free_site_limit') }} sites. Your company’s records stay separate from every other workspace.</p>
@foreach(['company_name'=>'Company name','company_code'=>'Company code','name'=>'Your full name','username'=>'Your username','email'=>'Work email','phone'=>'Phone (optional)'] as $field=>$label)
<div class="st-auth-field"><label for="{{ $field }}" class="form-label">{{ $label }}</label><input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}" type="{{ $field==='email'?'email':'text' }}" maxlength="{{ $field==='company_code'?24:($field==='username'?40:($field==='phone'?30:120)) }}" {{ $field!=='phone'?'required':'' }} @if($field==='company_code') pattern="[A-Za-z][A-Za-z0-9]{2,23}" placeholder="e.g. BUILDCO" @endif>
@if($field==='company_code')<small>You and your team will use this code when signing in.</small>@endif
@error($field)<span class="st-field-error">{{ $message }}</span>@enderror</div>@endforeach
@foreach(['password'=>'Password','password_confirmation'=>'Confirm password'] as $field=>$label)<div class="st-auth-field"><label for="{{ $field }}" class="form-label">{{ $label }}</label><input id="{{ $field }}" name="{{ $field }}" type="password" class="form-control" autocomplete="new-password" required minlength="12" maxlength="72">@error($field)<span class="st-field-error">{{ $message }}</span>@enderror</div>@endforeach
<p><small>Use at least 12 characters with a letter and a number.</small></p>
<div style="display:none" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
<button type="submit" class="btn btn-primary">Create company workspace</button><p class="mt-3">Already part of a team? <a href="{{ route('user.login') }}">Sign in</a></p>
</form></main></div></body></html>
