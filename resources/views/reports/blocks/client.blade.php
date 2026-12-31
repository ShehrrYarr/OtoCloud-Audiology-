@php
    $p = $ctx->patient;
    $labels = ['person_id' => 'Person ID', 'first_name' => 'First name', 'last_name' => 'Last name', 'gender' => 'Gender', 'birth_date' => 'Birth date', 'age' => 'Age', 'mobile' => 'Mobile', 'cnic' => 'CNIC'];
    $value = fn ($field) => match ($field) {
        'gender' => $p?->gender?->label(),
        'birth_date' => $p?->birth_date?->format('d/m/Y'),
        'age' => $p?->age() !== null ? $p->age().' years' : null,
        'mobile' => $p?->mobile_display,
        'cnic' => $p?->cnic_display,
        default => $p?->{$field},
    };
@endphp
{{-- The box prints its fields under each other, or in two columns where the paper has little room. --}}
<div class="{{ ['card' => 'r-card', 'box' => 'r-client-box'][$o['style']] ?? 'r-plain' }} {{ $o['style'] === 'box' && $block['h'] < 5.5 * count($o['fields']) ? 'is-low' : '' }}" style="font-size:{{ $o['font_size'] }}pt">
    @foreach ($o['fields'] as $field)
        <div class="r-kv">
            <span class="r-kv-label">{{ $labels[$field] }}</span>
            <span class="r-kv-value">{{ $value($field) ?? ($ctx->design ? '—' : '') }}</span>
        </div>
    @endforeach
</div>
