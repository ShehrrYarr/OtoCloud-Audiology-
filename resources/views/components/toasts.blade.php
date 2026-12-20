{{--
    Toasts for both session flashes and Livewire: $this->dispatch('toast', message: '...', type: 'success').
    Persisted so a toast shown just before a wire:navigate stays visible.
--}}
@persist('toasts')
<div x-data="{
        toasts: [],
        push(detail) {
            const toast = { id: Date.now() + Math.random(), type: detail.type ?? 'success', message: detail.message };
            this.toasts.push(toast);
            setTimeout(() => this.toasts = this.toasts.filter(t => t.id !== toast.id), detail.timeout ?? 4000);
        },
    }"
     x-on:toast.window="push($event.detail)"
     class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090">
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast show align-items-center border-0" :class="'text-bg-' + toast.type" role="status" aria-live="polite">
            <div class="d-flex">
                <div class="toast-body" x-text="toast.message"></div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Close"
                        x-on:click="toasts = toasts.filter(t => t.id !== toast.id)"></button>
            </div>
        </div>
    </template>
</div>
@endpersist

{{-- Session flashes are per page, so they live outside the persisted container. --}}
@if (session('status'))
    <div x-data x-init="$nextTick(() => $dispatch('toast', { message: @js(session('status')) }))"></div>
@endif
