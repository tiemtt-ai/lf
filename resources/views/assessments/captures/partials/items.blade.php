@php $section = null; @endphp
@foreach ($items as $item)
    @if (filled($item->section_title) && $item->section_title !== $section)
        <h2 class="ui-capture-section" data-capture-item="section-{{ $item->id }}">{{ $item->section_title }}</h2>
    @endif
    @php $section = $item->section_title; @endphp
    @include('assessments.captures.partials.item')
@endforeach
