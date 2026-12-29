<section class="lf-info-cta" aria-labelledby="info-cta-title">
    <div>
        <h2 id="info-cta-title">{{ __('lf.LF_site_cta_title') }}</h2>
        <p>{{ __('lf.LF_site_cta_text', ['tenant' => $tenant->name]) }}</p>
    </div>
    <div class="lf-info-cta__actions">
        <a class="lf-info-button is-light" href="{{ route('tenant.contact') }}">{{ __('lf.LF_site_cta_contact') }}</a>
        <a class="lf-info-button is-ghost" href="{{ route('tenant.courses.index') }}">{{ __('lf.LF_site_cta_courses') }}</a>
    </div>
</section>
