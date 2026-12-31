{{-- Yes / No checks above "History and complaint" (resources/js/components/history-checks.js). --}}
@php($groups = \App\Reports\HistoryChecks::offered($this->session->patient->lab))
@if ($groups)
    <div class="oto-history" wire:ignore x-data="historyChecks(@js($groups))" data-answers="{{ json_encode((object) $this->written->historyAnswers()) }}" x-on:history-text.window="text = $event.detail">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-sm btn-light py-0" x-on:click="toggle()" :aria-expanded="open" aria-controls="history-checks">
                <i class="me-1" :class="open ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" aria-hidden="true"></i><span x-text="open ? 'Hide checks' : 'Show checks'">Hide checks</span>
            </button>
            <a href="{{ route('lab.history-checks') }}" wire:navigate class="btn btn-sm btn-link py-0"><i class="ri-settings-3-line me-1" aria-hidden="true"></i>Change the list</a>
        </div>
        <div class="oto-history-groups mb-3" id="history-checks" x-show="open">
            <template x-for="group in groups" :key="group.id">
                <section class="oto-history-group" :aria-label="group.name">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="fw-semibold fs-13 me-auto" x-text="group.name"></span>
                        <button type="button" class="btn btn-sm btn-link p-0 fs-12" x-on:click="othersNo(group)" x-show="others(group).length" :aria-label="'All others No: ' + group.name">All others No</button>
                    </div>
                    <template x-for="check in group.checks" :key="check.id">
                        <div class="oto-history-check" role="group" :aria-label="check.label">
                            <span class="oto-history-label" x-text="check.label"></span>
                            <span class="btn-group btn-group-sm">
                                <button type="button" class="btn" :class="is(check, 'yes') ? 'btn-primary' : 'btn-light'" :aria-pressed="is(check, 'yes')" x-on:click="choose(check, 'yes')">Yes</button>
                                <button type="button" class="btn" :class="is(check, 'no') ? 'oto-history-no' : 'btn-light'" :aria-pressed="is(check, 'no')" x-on:click="choose(check, 'no')">No</button>
                            </span>
                            <template x-if="is(check, 'yes') && (check.ear || check.choices.length || check.time)">
                                <span class="oto-history-more">
                                    <template x-if="check.ear">
                                        <span class="btn-group btn-group-sm" role="group" aria-label="Ear">
                                            @foreach (['right' => ['Right', 'Right ear'], 'left' => ['Left', 'Left ear'], 'both' => ['B/L', 'Both ears']] as $ear => [$short, $long])
                                                <button type="button" class="btn" title="{{ $long }}" aria-label="{{ $long }}" :class="state(check)?.ear === '{{ $ear }}' ? 'btn-primary' : 'btn-light'" :aria-pressed="state(check)?.ear === '{{ $ear }}'" x-on:click="ear(check, '{{ $ear }}')">{{ $short }}</button>
                                            @endforeach
                                        </span>
                                    </template>
                                    <template x-for="(list, i) in check.choices" :key="i">
                                        <span class="oto-history-choices">
                                            <template x-for="choice in list" :key="choice">
                                                <button type="button" class="btn btn-sm" :class="state(check)?.choices?.includes(choice) ? 'btn-primary' : 'btn-light'" :aria-pressed="!!state(check)?.choices?.includes(choice)"
                                                        x-text="choice.charAt(0).toUpperCase() + choice.slice(1)" x-on:click="pick(check, list, choice)"></button>
                                            </template>
                                        </span>
                                    </template>
                                    <template x-if="check.time">
                                        <input type="text" class="form-control form-control-sm" list="history-times" maxlength="60" autocomplete="off" placeholder="how long, e.g. 2 years" aria-label="How long or how often"
                                               :value="state(check)?.time" x-on:change="time(check, $el)" x-on:keydown.enter.prevent="time(check, $el)">
                                    </template>
                                </span>
                            </template>
                        </div>
                    </template>
                </section>
            </template>
        </div>
        <datalist id="history-times">@foreach (\App\Reports\HistoryChecks::TIMES as $time)<option value="{{ $time }}"></option>@endforeach</datalist>
    </div>
@endif
