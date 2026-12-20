<?php

namespace App\Livewire\Forms;

use App\Enums\Gender;
use App\Models\Patient;
use App\Services\PersonIdGenerator;
use App\Support\ClientOptions;
use App\Support\Identifiers;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Livewire\Form;

/** Every field of the OtoAccess "Clients" tab. */
class PatientForm extends Form
{
    public ?Patient $patient = null;

    public string $first_name = '';

    public string $last_name = '';

    public string $initials = '';

    public string $person_id = '';

    public ?string $birth_date = null;

    public string $gender = '';

    public string $phone = '';

    public string $mobile = '';

    public string $fax = '';

    public string $email = '';

    public string $cnic = '';

    public string $address = '';

    public string $address2 = '';

    public string $zipcode = '';

    public string $city = '';

    public string $country = 'Pakistan';

    public string $state = '';

    public string $county = '';

    public string $category_1 = '';

    public string $category_2 = '';

    public bool $with_schedule_today = false;

    public function rules(): array
    {
        $labId = auth()->user()->lab_id;
        $categories = ClientOptions::categories(auth()->user()->lab);

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'initials' => ['nullable', 'string', 'max:10'],
            'person_id' => [
                'required', 'string', 'max:32', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('patients', 'person_id')->where('lab_id', $labId)->ignore($this->patient?->id),
            ],
            'birth_date' => ['required', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'gender' => ['required', new Enum(Gender::class)],
            'phone' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => $v && ! Identifiers::isValidPhone($v) ? $fail('Enter a Pakistani phone number, e.g. 062-2881234.') : null],
            'mobile' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => $v && ! Identifiers::isValidMobile($v) ? $fail('Enter a mobile number like 0300-1234567.') : null],
            'fax' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => $v && ! Identifiers::isValidPhone($v) ? $fail('Enter a valid fax number.') : null],
            'email' => ['nullable', 'email', 'max:255'],
            'cnic' => ['nullable', 'string', 'max:15', fn ($a, $v, $fail) => $v && ! Identifiers::isValidCnic($v) ? $fail('Enter a CNIC like 31202-1234567-8.') : null],
            'address' => ['nullable', 'string', 'max:255'],
            'address2' => ['nullable', 'string', 'max:255'],
            'zipcode' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', Rule::in(ClientOptions::COUNTRIES)],
            'state' => ['nullable', 'string', 'max:100'],
            'county' => ['nullable', 'string', 'max:100'],
            'category_1' => ['nullable', Rule::in($categories)],
            'category_2' => ['nullable', Rule::in($categories)],
            'with_schedule_today' => ['boolean'],
        ];
    }

    public function validationAttributes(): array
    {
        return ['person_id' => 'Person ID', 'cnic' => 'CNIC', 'category_1' => 'Category 1', 'category_2' => 'Category 2'];
    }

    public function startNew(): void
    {
        $this->reset();
        $this->resetValidation();
        $this->person_id = app(PersonIdGenerator::class)->next(auth()->user()->lab_id);
    }

    public function load(Patient $patient): void
    {
        $this->resetValidation();
        $this->patient = $patient;

        $values = [
            ...$patient->only([
                'first_name', 'last_name', 'initials', 'person_id', 'address', 'address2', 'zipcode', 'city',
                'country', 'state', 'county', 'category_1', 'category_2', 'email',
            ]),
            'birth_date' => $patient->birth_date?->format('Y-m-d'),
            'gender' => $patient->gender?->value,
            'phone' => $patient->phone_display,
            'mobile' => $patient->mobile_display,
            'fax' => Identifiers::formatPhone($patient->fax),
            'cnic' => $patient->cnic_display,
        ];

        // Text inputs are typed as string; database NULLs become ''.
        $this->fill(array_map(fn ($value) => $value ?? '', $values));
        $this->birth_date = $values['birth_date'];
        $this->with_schedule_today = $patient->with_schedule_today;
    }

    public function save(): Patient
    {
        $data = $this->validate();
        $data = array_map(fn ($value) => $value === '' ? null : $value, $data);
        $data['initials'] ??= mb_strtoupper(mb_substr($data['first_name'], 0, 1).mb_substr($data['last_name'], 0, 1));

        $patient = $this->patient ?? new Patient;
        $patient->fill($data)->save();

        $this->load($patient->fresh());

        return $patient;
    }
}
