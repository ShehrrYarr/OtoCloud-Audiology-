<?php

use App\Support\Identifiers;

it('normalises Pakistani mobile numbers to E.164', function (string $input) {
    expect(Identifiers::normalizePhone($input))->toBe('+923001234567');
})->with([
    '0300-1234567',
    '03001234567',
    '0300 1234567',
    '+92 300 1234567',
    '923001234567',
    '0092-300-1234567',
    '3001234567',
]);

it('formats mobiles for display', function () {
    expect(Identifiers::formatPhone('+923001234567'))->toBe('0300-1234567');
});

it('accepts CNICs with or without dashes and spaces', function (string $input) {
    expect(Identifiers::isValidCnic($input))->toBeTrue()
        ->and(Identifiers::normalizeCnic($input))->toBe('3120212345678')
        ->and(Identifiers::formatCnic($input))->toBe('31202-1234567-8');
})->with(['31202-1234567-8', '3120212345678', '31202 1234567 8', ' 31202-1234567-8 ']);

it('rejects malformed CNICs', function (string $input) {
    expect(Identifiers::isValidCnic($input))->toBeFalse();
})->with(['31202-1234567', '31202-1234567-89', 'abcde-1234567-8']);

it('detects which identifier a customer typed', function (string $input, ?array $expected) {
    expect(Identifiers::detect($input))->toBe($expected);
})->with([
    'email' => ['Aswad@Example.PK', ['type' => 'email', 'value' => 'aswad@example.pk']],
    'mobile' => ['0300-1234567', ['type' => 'phone', 'value' => '+923001234567']],
    'cnic' => ['31202-1234567-8', ['type' => 'cnic', 'value' => '3120212345678']],
    'garbage' => ['hello', null],
    'landline is not a login' => ['062-2881234', null],
]);
