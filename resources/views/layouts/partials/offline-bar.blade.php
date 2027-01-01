{{-- The #oto-laptop in the link tells the website that this computer can switch by itself (laptop-switch.js). --}}
{{-- On a clinic's laptop: where you are working, and what is not on the website yet (asked every 10 s). --}}
<div class="oto-offline-bar mb-3" role="status"
     x-data="{
        s: null, timer: 0,
        async ask() {
            try { const r = await fetch(@js(route('laptop.status')), { headers: { Accept: 'application/json' } }); if (r.ok) this.s = await r.json(); } catch (e) {}
            this.timer = setTimeout(() => this.ask(), 10000);
        },
        init() { this.ask() },
        destroy() { clearTimeout(this.timer) },
     }">
    <i class="ri-macbook-line" aria-hidden="true"></i>
    <span><strong>OtoCloud on this laptop.</strong>
        <span x-show="s && !s.online && !s.problem" x-cloak>No internet. Your work is saved here<span x-show="s?.waiting"> (<span x-text="s?.waiting"></span> not sent yet)</span>.</span>
        <span x-show="s?.problem" x-cloak x-text="s?.problem"></span>
        <span x-show="s?.online && s?.waiting" x-cloak>Sending <span x-text="s?.waiting"></span> to the website…</span>
        <span x-show="s?.online && !s?.waiting" x-cloak>Everything is sent.</span>
    </span>
    <a x-show="s?.website" x-cloak :href="s?.website + '#oto-laptop'" class="btn btn-sm btn-success ms-auto">Continue on the website</a>
    <span x-show="s && s.days >= {{ \App\Offline\Laptop::REMIND_AFTER_DAYS }}" x-cloak class="oto-offline-late">
        <span x-show="s?.days < {{ \App\Offline\Laptop::DAYS }}">No contact with the website for <span x-text="s?.days"></span> days. Please connect to the internet once, so that nothing is lost. After {{ \App\Offline\Laptop::DAYS }} days OtoCloud closes on this laptop until you do.</span>
        <span x-show="s?.days >= {{ \App\Offline\Laptop::DAYS }}">{{ \App\Offline\OfflineTooLong::MESSAGE }}</span>
    </span>
</div>
