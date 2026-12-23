{{--
    Toasts for both session flashes and Livewire: $this->dispatch('toast', message: '...', type: 'success').
    Optional action button: action: ['label' => 'Undo', 'event' => 'some-livewire-event', 'params' => [...]]
    (clicking dispatches that Livewire event and closes the toast).
    Persisted so a toast shown just before a wire:navigate stays visible.
--}}
@persist('toasts')
<div x-data="{
        toasts: [],
        push(detail) {
            const toast = { id: Date.now() + Math.random(), type: detail.type ?? 'success', message: detail.message, action: detail.action ?? null };
            this.toasts.push(toast);
            // Errors stay until closed; others give time to read (WCAG 2.2.1) and pause while hovered or focused.
            if (toast.type === 'danger' && detail.timeout === undefined) return;
            toast.remaining = detail.timeout ?? 6000;
            this.schedule(toast);
        },
        schedule(toast) {
            toast.started = Date.now();
            toast.timer = setTimeout(() => this.dismiss(toast.id), toast.remaining);
        },
        pause(toast) {
            if (! toast.timer) return;
            clearTimeout(toast.timer);
            toast.timer = null;
            toast.remaining -= Date.now() - toast.started;
        },
        resume(toast) {
            if (toast.timer || toast.remaining === undefined) return;
            this.schedule(toast);
        },
        dismiss(id) { this.toasts = this.toasts.filter(t => t.id !== id); },
        act(toast) {
            window.Livewire?.dispatch(toast.action.event, toast.action.params ?? {});
            this.dismiss(toast.id);
        },
    }"
     x-on:toast.window="push($event.detail)"
     class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090" role="status" aria-live="polite" aria-atomic="false">
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast show align-items-center border-0" :class="'text-bg-' + toast.type"
             x-on:mouseenter="pause(toast)" x-on:mouseleave="resume(toast)" x-on:focusin="pause(toast)" x-on:focusout="resume(toast)">
            <div class="d-flex">
                <div class="toast-body" x-text="toast.message"></div>
                <template x-if="toast.action">
                    <button type="button" class="btn btn-sm my-auto flex-shrink-0" x-text="toast.action.label"
                            :class="toast.type === 'warning' || toast.type === 'light' ? 'btn-outline-dark' : 'btn-outline-light'"
                            x-on:click="act(toast)"></button>
                </template>
                <button type="button" class="btn-close me-2 m-auto" :class="toast.type === 'warning' || toast.type === 'light' ? '' : 'btn-close-white'" aria-label="Close"
                        x-on:click="dismiss(toast.id)"></button>
            </div>
        </div>
    </template>
</div>
@endpersist

{{-- Session flashes are per page, so they live outside the persisted container. --}}
@if (session('status'))
    <div x-data x-init="$nextTick(() => $dispatch('toast', { message: @js(session('status')) }))"></div>
@endif
