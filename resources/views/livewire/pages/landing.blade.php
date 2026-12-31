<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/*
 * Public product page. Only two ways in: Lab Admin and Customer portal.
 * Super Admin access is deliberately absent from this page.
 */
new #[Layout('layouts.public')] #[Title('Cloud audiology workspace')] class extends Component {
    public function with(): array
    {
        // Shared sign-in pages are gone (each lab has its own), so these open the demo lab's page.
        $demo = \App\Models\Lab::where('is_demo', true)->where('is_active', true)->value('slug');

        return [
            'patientLogin' => $demo ? route('shop.login', ['lab' => $demo]) : route('portal.login'),
            'adminLogin' => $demo ? route('shop.login', ['lab' => $demo, 'as' => 'admin']) : route('login'),
            'tour' => [
                'audiometry' => [
                    'label' => 'Audiometry', 'icon' => 'ri-line-chart-line', 'w' => 2520, 'h' => 1500,
                    'title' => 'Pure-tone audiometry, entered the way you test',
                    'text' => 'A two-channel audiometer panel drives the audiogram: pick output, stimulus and masking, set the level with the arrow keys and press Enter. Or click the chart, or type values in the table.',
                    'points' => ['Right/FF1 and Left/FF2 charts with standard symbols', 'HL, MCL, UCL and tinnitus curves, masked and no-response marks', 'Average hearing level per ear with its WHO grade', 'Extended high frequencies up to 20 kHz'],
                ],
                'tympanometry' => [
                    'label' => 'Tympanometry', 'icon' => 'ri-pulse-line', 'w' => 2520, 'h' => 1500,
                    'title' => 'Tympanograms from four numbers',
                    'text' => 'Enter volume, pressure, compliance and gradient: the curve draws itself and suggests the Jerger type. Reshape it by hand if you need to.',
                    'points' => ['226, 678 and 1000 Hz probe tones', 'Jerger type A, As, Ad, B or C — you confirm it', 'Ipsilateral and contralateral reflex thresholds', 'Normative box and ear-canal volume bar'],
                ],
                'abr' => [
                    'label' => 'ABR & OAE', 'icon' => 'ri-brain-line', 'w' => 2520, 'h' => 1680,
                    'title' => 'ABR curves you can mark on screen',
                    'text' => 'The curves come from your Sentiero, both ears side by side. Drag waves I, III and V to where you see them, and the times between them are worked out for you.',
                    'points' => ['Grey boxes show the normal range for the client\'s age', 'Seen, Doubtful or No response for each level', 'TEOAE graphs with Pass or Refer for each ear', 'Curves, tables and your wording in the printed report'],
                ],
                'extended' => [
                    'label' => 'Extended tests', 'icon' => 'ri-flask-line', 'w' => 2520, 'h' => 1500,
                    'title' => 'More tests, each with its own form',
                    'text' => 'Otoscopy, tuning fork, speech, OAE, ABR screening, REM and HIT have structured forms that calculate as you type and chart the results live.',
                    'points' => ['Speech table and graph, WR comments, MLD, SISI, QuickSIN', 'DPOAE and TEOAE with SNR and pass bands', 'ABR screening, REM and HIT', 'Video Otoscopy with photos for each ear'],
                ],
                'clients' => [
                    'label' => 'Clients', 'icon' => 'ri-contacts-book-2-line', 'w' => 2160, 'h' => 1350,
                    'title' => 'Every client, one screen',
                    'text' => 'The familiar client card with Person IDs that number themselves, a searchable directory and a clinical journal for notes, counselling and referrals.',
                    'points' => ['Person ID from the date plus a daily counter', 'Search by name, Person ID, mobile or CNIC', 'Journal of notes, counselling, follow-ups and referrals', 'One click to set up the patient\'s portal login'],
                ],
                'designer' => [
                    'label' => 'Report designer', 'icon' => 'ri-layout-masonry-line', 'w' => 2520, 'h' => 1500,
                    'title' => 'Design your own report layouts',
                    'text' => 'Drag letterhead, client card, audiograms, tympanograms, tables and any test onto an A4 page. What you see is what prints.',
                    'points' => ['Move, resize, align and snap blocks', 'Several pages, portrait or landscape', 'Live preview with a real client\'s data', 'Logo, signature and stamp from Lab settings'],
                ],
                'report' => [
                    'label' => 'Report', 'icon' => 'ri-file-pdf-2-line', 'w' => 1650, 'h' => 1950,
                    'title' => 'Print or download a clean PDF',
                    'text' => 'Choose the client, the session and the template. Print from the browser or download a PDF that matches the preview exactly.',
                    'points' => ['Audiogram, Tympanogram, Combined and Full templates included', 'Your own templates and a default per lab', 'Diagnosis, recommendations and signature block', 'A4, ready to hand to the patient'],
                ],
                'portal' => [
                    'label' => 'Patient portal', 'icon' => 'ri-user-heart-line', 'w' => 2160, 'h' => 1500,
                    'title' => 'Patients see their own results',
                    'text' => 'Patients sign in with their email, mobile number or CNIC and see their signed-off results explained in plain language, with their reports to download.',
                    'points' => ['Audiograms with speech-sounds and everyday-sounds overlays', 'Hearing level explained in plain words', 'Appointments and recommendations', 'Only finalised sessions are shown'],
                ],
            ],
        ];
    }
}; ?>

<div class="oto-landing" x-data="{ shot: null, open(src, alt) { this.shot = { src, alt } } }" x-on:keydown.escape.window="shot = null">
    {{-- Navigation --}}
    <header class="oto-l-nav" x-data="{
            menu: false, scrolled: false, onScroll: null,
            init() { this.onScroll = () => this.scrolled = window.scrollY > 8; this.onScroll(); window.addEventListener('scroll', this.onScroll, { passive: true }) },
            destroy() { window.removeEventListener('scroll', this.onScroll) },
        }" :class="{ 'is-scrolled': scrolled }">
        <div class="container d-flex align-items-center gap-3 py-3">
            <a href="{{ route('home') }}" wire:navigate class="oto-brand me-auto">
                <span class="oto-brand-mark"><x-brand-mark /></span>
                <span class="fs-5">OtoCloud</span>
            </a>
            <nav class="d-none d-lg-flex gap-4 me-3" aria-label="Page sections">
                <a href="#tour" class="oto-l-link">Product tour</a>
                <a href="#features" class="oto-l-link">Features</a>
                <a href="#how" class="oto-l-link">How it works</a>
                <a href="#demo" class="oto-l-link">Demo</a>
                <a href="#faq" class="oto-l-link">FAQ</a>
            </nav>
            <a href="{{ $patientLogin }}" wire:navigate class="btn btn-light d-none d-sm-inline-flex">Customer portal</a>
            <a href="{{ $adminLogin }}" wire:navigate class="btn btn-primary d-none d-sm-inline-flex">Lab Admin sign in</a>
            <button type="button" class="btn btn-light d-lg-none" x-on:click="menu = ! menu" :aria-expanded="menu" aria-controls="oto-l-menu" aria-label="Menu"><i class="ri-menu-line"></i></button>
        </div>
        <div id="oto-l-menu" class="container pb-3 d-lg-none" x-show="menu" x-cloak x-transition>
            <div class="d-grid gap-1">
                @foreach (['tour' => 'Product tour', 'features' => 'Features', 'how' => 'How it works', 'demo' => 'Demo', 'faq' => 'FAQ'] as $id => $label)
                    <a href="#{{ $id }}" class="oto-l-link py-2" x-on:click="menu = false" wire:key="m-{{ $id }}">{{ $label }}</a>
                @endforeach
                <div class="d-flex gap-2 mt-2 d-sm-none">
                    <a href="{{ $patientLogin }}" wire:navigate class="btn btn-light flex-fill">Customer portal</a>
                    <a href="{{ $adminLogin }}" wire:navigate class="btn btn-primary flex-fill">Lab Admin sign in</a>
                </div>
            </div>
        </div>
    </header>

    <main id="main-content" tabindex="-1">
        @if (session('status'))
            <div class="container pt-4"><div class="alert alert-warning mb-0">{{ session('status') }}</div></div>
        @endif

        {{-- Hero --}}
        <section class="oto-l-hero">
            <div class="container">
                <div class="row align-items-center g-4 g-lg-5">
                    <div class="col-lg-5">
                        <span class="oto-l-eyebrow"><i class="ri-shield-check-line"></i> Works with the equipment you already use</span>
                        <h1 class="oto-l-title">Your audiology clinic, <span class="text-primary">in the cloud</span>.</h1>
                        <p class="oto-l-lead">
                            Clients, audiograms, tympanometry, ABR, OAE and print-ready reports. Enter results from any
                            equipment by hand, and send ABR and OAE curves straight from a PATH MEDICAL Sentiero.
                        </p>
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <form method="POST" action="{{ route('demo.login', 'lab-admin') }}">
                                @csrf
                                <button class="btn btn-primary btn-lg"><i class="ri-play-circle-line me-1"></i>Try the Lab Admin demo</button>
                            </form>
                            <form method="POST" action="{{ route('demo.login', 'customer') }}">
                                @csrf
                                <button class="btn btn-light btn-lg"><i class="ri-user-heart-line me-1"></i>Try the patient portal</button>
                            </form>
                        </div>
                        <p class="text-muted fs-13 mb-0"><i class="ri-information-line me-1"></i>One click, no sign-up. The shared demo lab resets every night.</p>
                    </div>
                    <div class="col-lg-7">
                        <div class="oto-l-hero-shot">
                            <button type="button" class="oto-l-frame" x-on:click="open(@js(asset('images/landing/audiometry.jpg')), 'Audiometry screen')" aria-label="otocloud · Diagnostic Suite: enlarge the audiometry screenshot">
                                <span class="oto-l-frame-bar" aria-hidden="true"><i></i><i></i><i></i><span>otocloud · Diagnostic Suite</span></span>
                                <img src="{{ asset('images/landing/audiometry.jpg') }}" width="2520" height="1500" alt="OtoCloud Diagnostic Suite: audiometer panel with right and left audiograms" fetchpriority="high">
                            </button>
                            <div class="oto-l-float oto-l-float-1" aria-hidden="true">
                                <span class="oto-l-float-icon bg-info-subtle text-info"><x-brand-mark :size="18" /></span>
                                <span><strong>33.8 dB HL</strong><small>Average · Mild to moderate</small></span>
                            </div>
                            <div class="oto-l-float oto-l-float-2" aria-hidden="true">
                                <span class="oto-l-float-icon bg-success-subtle text-success"><i class="ri-pulse-line"></i></span>
                                <span><strong>Type A</strong><small>Tymp 226 Hz · right</small></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Proof strip --}}
        <section class="oto-l-strip" aria-label="Highlights">
            <div class="container">
                <ul class="list-unstyled d-flex flex-wrap justify-content-center gap-4 gap-lg-5 mb-0">
                    <li><i class="ri-plug-line"></i> Works with any equipment</li>
                    <li><i class="ri-global-line"></i> Runs in the browser</li>
                    <li><i class="ri-building-2-line"></i> Each lab's data kept separate</li>
                    <li><i class="ri-file-pdf-2-line"></i> PDF reports</li>
                    <li><i class="ri-smartphone-line"></i> Patient portal</li>
                </ul>
            </div>
        </section>

        {{-- Product tour --}}
        <section id="tour" class="oto-l-section" x-data="{ tab: 'audiometry' }">
            <div class="container">
                <div class="oto-l-head">
                    <span class="oto-l-kicker">Product tour</span>
                    <h2>Everything a hearing clinic records, in one place</h2>
                    <p>These are real screens from the demo lab. Click a screenshot to enlarge it.</p>
                </div>

                <div class="oto-l-tabs" role="tablist" aria-label="Product screens">
                    @foreach ($tour as $key => $item)
                        <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" wire:key="tab-{{ $key }}"
                                :aria-selected="tab === '{{ $key }}'" :tabindex="tab === '{{ $key }}' ? 0 : -1"
                                :class="{ 'active': tab === '{{ $key }}' }" x-on:click="tab = '{{ $key }}'"
                                x-on:keydown.arrow-right.prevent="$el.nextElementSibling?.focus(); $el.nextElementSibling?.click()"
                                x-on:keydown.arrow-left.prevent="$el.previousElementSibling?.focus(); $el.previousElementSibling?.click()">
                            <i class="{{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                        </button>
                    @endforeach
                </div>

                @foreach ($tour as $key => $item)
                    <div class="oto-l-panel" role="tabpanel" id="panel-{{ $key }}" aria-labelledby="tab-{{ $key }}" wire:key="panel-{{ $key }}"
                         x-show="tab === '{{ $key }}'" @if (! $loop->first) x-cloak @endif x-transition.opacity.duration.200ms>
                        <div class="row g-4 g-lg-5 align-items-center">
                            <div class="col-lg-4">
                                <h3 class="h4 mb-3">{{ $item['title'] }}</h3>
                                <p class="text-muted">{{ $item['text'] }}</p>
                                <ul class="oto-l-checks">
                                    @foreach ($item['points'] as $point)
                                        <li wire:key="pt-{{ $key }}-{{ $loop->index }}">{{ $point }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            <div class="col-lg-8">
                                <button type="button" class="oto-l-frame {{ $key === 'report' ? 'is-portrait' : '' }}" x-on:click="open(@js(asset("images/landing/{$key}.jpg")), @js($item['label'].' screen'))" aria-label="otocloud · {{ $item['label'] }}: enlarge the {{ strtolower($item['label']) }} screenshot">
                                    <span class="oto-l-frame-bar" aria-hidden="true"><i></i><i></i><i></i><span>otocloud · {{ $item['label'] }}</span></span>
                                    <img src="{{ asset("images/landing/{$key}.jpg") }}" width="{{ $item['w'] }}" height="{{ $item['h'] }}" alt="OtoCloud {{ strtolower($item['label']) }} screen" loading="lazy">
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- ABR and OAE from the Sentiero --}}
        <section id="sentiero" class="oto-l-section pt-0">
            <div class="container">
                <div class="oto-l-panel-card">
                    <div class="row g-4 g-lg-5 align-items-center">
                        <div class="col-lg-5">
                            <span class="oto-l-kicker">New</span>
                            <h2 class="h3 mb-3">ABR and OAE, straight from your Sentiero</h2>
                            <p class="text-muted mb-4">No typing and no scanned printouts. The real curves go into the client's session, ready to mark and print.</p>
                            <ol class="oto-l-flow list-unstyled mb-0">
                                @foreach ([
                                    ['Test as usual', 'Record ABR or TEOAE on the Sentiero, then connect it to the computer by USB.'],
                                    ['Send with the OtoCloud Helper', 'This small Windows app shows the finished tests. Check the marks and send the ones you want.'],
                                    ['Find them with the client', 'If the number, name and birth date match, the test is filed for you. If not, it waits until you choose the client.'],
                                ] as [$title, $text])
                                    <li wire:key="flow-{{ $loop->index }}">
                                        <span class="oto-l-step-n" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <div>
                                            <h3 class="h6 mb-1">{{ $title }}</h3>
                                            <p class="text-muted mb-0">{{ $text }}</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                        <div class="col-lg-7">
                            <button type="button" class="oto-l-frame" x-on:click="open(@js(asset('images/landing/oae.jpg')), 'OAE screen')" aria-label="otocloud · OAE: enlarge the OAE screenshot">
                                <span class="oto-l-frame-bar" aria-hidden="true"><i></i><i></i><i></i><span>otocloud · OAE</span></span>
                                <img src="{{ asset('images/landing/oae.jpg') }}" width="2520" height="1500" alt="OtoCloud OAE screen: TEOAE from the Sentiero, right ear Refer and left ear Pass" loading="lazy">
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- Features --}}
        <section id="features" class="oto-l-section oto-l-alt">
            <div class="container">
                <div class="oto-l-head">
                    <span class="oto-l-kicker">Features</span>
                    <h2>Built for how audiologists work</h2>
                    <p>OtoCloud follows the familiar workflow of desktop diagnostic suites, without being tied to any device.</p>
                </div>
                <div class="row g-4">
                    @foreach ([
                        ['ri-keyboard-box-line', 'Keyboard-fast entry', 'Arrow keys set the level and frequency, Enter stores the point. Quick-entry tables accept values like "120 NR".'],
                        ['ri-bar-chart-grouped-line', 'Results that calculate themselves', 'Degree and type of hearing loss, on the BSA, WHO or ASHA scale too, Jerger types, SISI scores, QuickSIN SNR loss, OAE SNR and more.'],
                        ['ri-layout-masonry-line', 'Your reports, your layout', 'A drag-and-drop designer for A4 reports, with built-in templates to start from and a default per lab.'],
                        ['ri-user-heart-line', 'A portal for patients', 'Patients sign in with email, mobile or CNIC to see their signed-off results and download their reports.'],
                        ['ri-lock-2-line', 'Each lab on its own', 'Every query is limited to the signed-in lab. A lab has one administrator account, and every sign-in and change is logged.'],
                        ['ri-time-line', 'Nothing to install', 'Runs in a modern browser on any computer in the clinic. Only sending tests from a Sentiero needs the small Helper app.'],
                    ] as [$icon, $title, $text])
                        <div class="col-md-6 col-lg-4" wire:key="feat-{{ $loop->index }}">
                            <div class="oto-l-card h-100">
                                <span class="oto-l-card-icon"><i class="{{ $icon }}"></i></span>
                                <h3 class="h5">{{ $title }}</h3>
                                <p class="text-muted mb-0">{{ $text }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- How it works --}}
        <section id="how" class="oto-l-section">
            <div class="container">
                <div class="oto-l-head">
                    <span class="oto-l-kicker">How it works</span>
                    <h2>From first visit to printed report</h2>
                </div>
                <ol class="oto-l-steps list-unstyled row g-4 mb-0">
                    @foreach ([
                        ['Register the client', 'Fill in the client card. The Person ID numbers itself, and you can give the patient a portal login.'],
                        ['Enter the results', 'Record the audiogram on the audiometer panel, add tympanometry and other tests, or send ABR and OAE from the Sentiero.'],
                        ['Print the report', 'Choose a template in the Print wizard, then print it or download a PDF to give the patient.'],
                        ['Patient follows up', 'Once you mark the session final, the patient sees their results and report in the portal.'],
                    ] as [$title, $text])
                        <li class="col-md-6 col-lg-3" wire:key="step-{{ $loop->index }}">
                            <div class="oto-l-step">
                                <span class="oto-l-step-n">{{ $loop->iteration }}</span>
                                <h3 class="h5">{{ $title }}</h3>
                                <p class="text-muted mb-0">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        {{-- Demo --}}
        <section id="demo" class="oto-l-section oto-l-alt">
            <div class="container">
                <div class="oto-l-head">
                    <span class="oto-l-kicker">Live demo</span>
                    <h2>Try it now: no sign-up</h2>
                    <p>Both demos open the same shared demo lab with sample clients and results. Edit anything; it resets every night.</p>
                </div>
                <div class="row g-4 justify-content-center">
                    <div class="col-lg-5">
                        <div class="oto-l-card oto-l-demo h-100">
                            <span class="oto-l-card-icon"><i class="ri-stethoscope-line"></i></span>
                            <h3 class="h4">Lab Admin</h3>
                            <p class="text-muted">Run the clinic: clients and journal, appointments, audiometry, tympanometry, extended tests, report designer and lab settings.</p>
                            <ul class="oto-l-checks mb-4">
                                <li>Open Aswad Fatima and plot a point with the keyboard</li>
                                <li>Change a tympanogram value and watch the curve redraw</li>
                                <li>Open Inaya Rehman, go to ABR and drag a wave mark along its curve</li>
                                <li>Duplicate a report template and drag blocks around</li>
                            </ul>
                            <div class="d-flex flex-wrap gap-2 mt-auto">
                                <form method="POST" action="{{ route('demo.login', 'lab-admin') }}">
                                    @csrf
                                    <button class="btn btn-primary"><i class="ri-play-circle-line me-1"></i>Try Lab Admin demo</button>
                                </form>
                                <a href="{{ $adminLogin }}" wire:navigate class="btn btn-light">See the lab sign-in page</a>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="oto-l-card oto-l-demo h-100">
                            <span class="oto-l-card-icon bg-success-subtle text-success"><i class="ri-user-heart-line"></i></span>
                            <h3 class="h4">Customer portal</h3>
                            <p class="text-muted">See OtoCloud as a patient does: signed-off results in plain language, appointments, and reports to print or download.</p>
                            <ul class="oto-l-checks mb-4">
                                <li>Turn on the speech-sounds area on your audiogram</li>
                                <li>Read what your hearing level means</li>
                                <li>Open your report and print it</li>
                            </ul>
                            <div class="d-flex flex-wrap gap-2 mt-auto">
                                <form method="POST" action="{{ route('demo.login', 'customer') }}">
                                    @csrf
                                    <button class="btn btn-success"><i class="ri-play-circle-line me-1"></i>Try Customer demo</button>
                                </form>
                                <a href="{{ $patientLogin }}" wire:navigate class="btn btn-light">See the patient sign-in page</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- FAQ --}}
        <section id="faq" class="oto-l-section">
            <div class="container">
                <div class="oto-l-head">
                    <span class="oto-l-kicker">FAQ</span>
                    <h2>Questions clinics ask</h2>
                </div>
                <div class="oto-l-faq mx-auto">
                    @foreach ([
                        ['Does OtoCloud connect to my equipment?', 'For ABR and TEOAE, yes: the OtoCloud Helper, a small Windows app, sends finished tests from a PATH MEDICAL Sentiero. Audiograms, tympanograms and all other tests are entered by hand, so they work with any equipment.'],
                        ['Does the Helper change anything on my Sentiero?', 'No. It only reads finished tests. Marks you move in the Helper or in OtoCloud are saved in OtoCloud, and the Sentiero\'s own marks are always kept.'],
                        ['Which tests can I record?', 'Pure-tone audiometry (including 9–20 kHz), tympanometry at 226, 678 and 1000 Hz with acoustic reflexes, and Speech table, Speech graph, WR comments, MLD, SISI, QuickSIN, DPOAE, TEOAE, ABR, REM, HIT, otoscopy with photos and tuning fork tests.'],
                        ['How do patients sign in?', 'The lab sets up a portal login from the client card. Patients then sign in with their email, mobile number or CNIC and their password. They only see sessions you have marked final.'],
                        ['Can I use my own report layout?', 'Yes. Start from a built-in template or a blank page in the report designer, add your logo, signature and stamp in Lab settings, and set your favourite as the default.'],
                        ['Is one lab\'s data visible to another?', 'No. Every record belongs to one lab and every query is limited to the signed-in lab. Each lab has a single administrator account, and sign-ins and changes are written to an audit log.'],
                        ['Is the demo my own copy?', 'No, it is one shared demo lab, so other visitors may change things too. It is rebuilt every night. Please don\'t enter real patient information in it.'],
                    ] as [$q, $a])
                        <details class="oto-l-faq-item" wire:key="faq-{{ $loop->index }}" @if ($loop->first) open @endif>
                            <summary>{{ $q }}<i class="ri-add-line" aria-hidden="true"></i></summary>
                            <p>{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Closing CTA --}}
        <section class="oto-l-section pt-0">
            <div class="container">
                <div class="oto-l-cta">
                    <div>
                        <h2 class="h3 mb-2">See your own workflow in OtoCloud</h2>
                        <p class="mb-0 opacity-75">Open the demo lab and record a full audiogram in under a minute.</p>
                    </div>
                    <form method="POST" action="{{ route('demo.login', 'lab-admin') }}">
                        @csrf
                        <button class="btn btn-light btn-lg"><i class="ri-play-circle-line me-1"></i>Start the demo</button>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <footer class="oto-l-footer">
        <div class="container d-flex flex-wrap gap-3 align-items-center">
            <span class="oto-brand me-auto">
                <span class="oto-brand-mark"><x-brand-mark :size="18" /></span>
                <span>OtoCloud</span>
            </span>
            <a href="{{ $adminLogin }}" wire:navigate class="oto-l-link">Lab Admin sign in</a>
            <a href="{{ $patientLogin }}" wire:navigate class="oto-l-link">Customer portal</a>
            <span class="text-muted fs-13">© {{ now()->year }} OtoCloud · Sentiero is a product of PATH MEDICAL, which is not connected with OtoCloud.</span>
        </div>
    </footer>

    {{-- Screenshot lightbox --}}
    <template x-teleport="body">
        <div class="oto-l-lightbox" x-show="shot" x-cloak x-transition.opacity x-on:click="shot = null" role="dialog" aria-modal="true" aria-label="Screenshot">
            <button type="button" class="btn btn-light oto-l-lightbox-close" x-on:click="shot = null" aria-label="Close"><i class="ri-close-line"></i></button>
            <img :src="shot?.src" :alt="shot?.alt" x-on:click.stop>
        </div>
    </template>
</div>
