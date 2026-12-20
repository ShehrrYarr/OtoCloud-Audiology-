@php($lab = $ctx->lab)
<div class="r-fill" style="font-size:{{ $o['font_size'] }}pt;text-align:{{ $o['align'] }}">
    @if (in_array('name', $o['show'], true))
        <div style="font-weight:700;font-size:1.45em;line-height:1.15;margin-bottom:0.8mm">{{ $lab->name }}</div>
    @endif
    @if (in_array('address', $o['show'], true) && ($lab->address || $lab->city))
        <div>{{ collect([$lab->address, $lab->city])->filter()->implode(', ') }}</div>
    @endif
    @php($contact = collect([in_array('phone', $o['show'], true) && $lab->phone ? 'Tel: '.$lab->phone : null, in_array('email', $o['show'], true) && $lab->email ? $lab->email : null])->filter())
    @if ($contact->isNotEmpty())
        <div class="r-muted">{{ $contact->implode(' · ') }}</div>
    @endif
</div>
