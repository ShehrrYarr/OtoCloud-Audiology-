@props(['label', 'value', 'icon', 'tone' => 'primary', 'hint' => null])
<div class="card h-100 mb-0">
    <div class="card-body d-flex align-items-center gap-4">
        <span class="avatar avatar-lg avatar-title rounded-3 bg-{{ $tone }}-subtle text-{{ $tone }} fs-3 flex-shrink-0">
            <i class="{{ $icon }}"></i>
        </span>
        <div class="min-w-0">
            <p class="text-muted mb-1 text-truncate">{{ $label }}</p>
            <h4 class="mb-0 fw-semibold">{{ $value }}</h4>
            @if ($hint)
                <p class="fs-12 text-muted mb-0 mt-1">{{ $hint }}</p>
            @endif
        </div>
    </div>
</div>
