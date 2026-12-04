<aside class="st-auth-story">
    <a class="st-brand" href="{{ route('user.login') }}">@include('user.partials.brand')</a>
    <div class="st-auth-story-content">
        <span class="st-auth-tag"><i class="ti ti-building-community" aria-hidden="true"></i> A clearer way to build</span>
        <h1>Good work starts<br>with a <em>clear view.</em></h1>
        <p>Your projects, materials, and teams. One connected workspace to keep every detail moving in the right direction.</p>
        <div class="fd-auth-proof"><span><i class="ti ti-building" aria-hidden="true"></i> Projects</span><span><i class="ti ti-users" aria-hidden="true"></i> People</span><span><i class="ti ti-chart-bar" aria-hidden="true"></i> Progress</span></div>
    </div>
    <div class="st-auth-note"><span>Built for the work ahead.</span><span>&copy; {{ date('Y') }} {{ Request()->settings->settings_title }}</span></div>
</aside>
