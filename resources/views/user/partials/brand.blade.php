@if(!empty(Request()->settings->settings_wlogo) && is_file(public_path(config('constants.admin_path').'uploads/logo/'.Request()->settings->settings_wlogo)))
<span class="st-brand-copy st-brand-configured">
    <img class="st-brand-logo st-logo-on-dark" src="{{ asset(config('constants.admin_path').'uploads/logo/'.Request()->settings->settings_wlogo) }}" alt="{{ Request()->settings->settings_title }}">
    <img class="st-brand-logo st-logo-on-light" src="{{ asset(config('constants.admin_path').'uploads/logo/'.(Request()->settings->settings_logo ?: Request()->settings->settings_wlogo)) }}" alt="{{ Request()->settings->settings_title }}">
    <small>{{ ($inProjectWorkspace ?? false) ? 'Project workspace' : 'Company workspace' }}</small>
</span>
@else
<span class="st-brand-mark" aria-hidden="true">
    <svg viewBox="0 0 32 40" fill="none"><path d="m3 12 13-8 13 8-13 8zM3 21l13 8 13-8M3 30l13 8 13-8" stroke="currentColor" stroke-width="2.3" stroke-linejoin="round"/></svg>
</span>
<span class="st-brand-copy"><strong>{{ Request()->settings->settings_title }}</strong><small>{{ ($inProjectWorkspace ?? false) ? 'Project workspace' : 'Company workspace' }}</small></span>
@endif
