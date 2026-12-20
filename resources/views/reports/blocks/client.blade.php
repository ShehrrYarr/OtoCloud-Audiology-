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
<div class="{{ $o['style'] === 'card' ? 'r-card' : 'r-plain' }}" style="font-size:{{ $o['font_size'] }}pt">
    @foreach ($o['fields'] as $field)
        <div class="r-kv">
            <span class="r-kv-label">{{ $labels[$field] }}</span>
            <span class="r-kv-value">{{ $value($field) ?? ($ctx->design ? '—' : '') }}</span>
        </div>
    @endforeach
</div>
