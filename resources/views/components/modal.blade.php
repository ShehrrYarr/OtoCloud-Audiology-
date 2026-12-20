@props(['name', 'title', 'size' => null])
{{--
    Alpine-driven Bootstrap modal (no Bootstrap JS instance to leak across wire:navigate).
    Open:  $dispatch('open-modal', { name: 'x' })   or   $this->dispatch('open-modal', name: 'x') from PHP
    Close: $dispatch('close-modal', { name: 'x' })  or   $this->dispatch('close-modal', name: 'x')
--}}
<div x-data="{ open: false }"
     x-on:open-modal.window="if ($event.detail?.name === @js($name)) open = true"
     x-on:close-modal.window="if ($event.detail?.name === @js($name)) open = false"
     x-on:keydown.escape.window="open = false"
     x-effect="document.body.classList.toggle('modal-open', open)">
    <template x-teleport="body">
        <div x-show="open" x-cloak>
            <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="modal-{{ $name }}-title"
                 x-on:click.self="open = false" x-trap.noscroll="open">
                <div @class(['modal-dialog modal-dialog-centered modal-dialog-scrollable', 'modal-'.$size => $size])>
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="modal-{{ $name }}-title">{{ $title }}</h5>
                            <button type="button" class="btn-close" aria-label="Close" x-on:click="open = false"></button>
                        </div>
                        {{ $slot }}
                    </div>
                </div>
            </div>
            <div class="modal-backdrop fade show"></div>
        </div>
    </template>
</div>
