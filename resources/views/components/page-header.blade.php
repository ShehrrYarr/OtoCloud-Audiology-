@props(['title', 'subtitle' => null, 'breadcrumbs' => []])
<div class="hstack flex-wrap gap-3 mb-5">
    <div class="flex-grow-1">
        <h4 class="mb-1 fw-semibold">{{ $title }}</h4>
        @if ($breadcrumbs)
            <nav aria-label="Breadcrumb">
                <ol class="breadcrumb breadcrumb-arrow mb-0">
                    @foreach ($breadcrumbs as $label => $url)
                        @if ($loop->last)
                            <li class="breadcrumb-item active" aria-current="page">{{ is_int($label) ? $url : $label }}</li>
                        @else
                            <li class="breadcrumb-item"><a href="{{ $url }}" wire:navigate>{{ $label }}</a></li>
                        @endif
                    @endforeach
                </ol>
            </nav>
        @elseif ($subtitle)
            <p class="text-muted mb-0">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot))
        <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0" style="max-width: 100%">{{ $slot }}</div>
    @endif
</div>
