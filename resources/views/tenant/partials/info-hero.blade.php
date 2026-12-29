{{-- Banner of the information pages (Giới thiệu, Dịch vụ, Giáo viên, Liên hệ). Needs: $title, $description, $icon. --}}
<div class="sb2b-page-title">
    <div>
        <span>{{ $tenant->name }}</span>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
    </div>
    <b class="lf-info-hero__icon" aria-hidden="true">{!! \App\Support\LearnerHubIcon::svg($icon, 60) !!}</b>
</div>
