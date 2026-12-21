<?php

namespace App\Livewire\Forms;

use App\Models\Doctor;
use App\Support\Identifiers;
use Livewire\Form;

/** A referring doctor's details (Lab settings › Referring doctors). */
class DoctorForm extends Form
{
    public ?Doctor $doctor = null;

    public string $name = '';

    /** One of Doctor::SPECIALTIES, '' (none) or 'other' (typed below). */
    public string $specialty = '';

    public string $specialty_other = '';

    public string $hospital = '';

    public string $city = '';

    public string $phone = '';

    public string $email = '';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'specialty' => ['nullable', 'string', 'max:80'],
            'specialty_other' => ['nullable', 'required_if:specialty,other', 'string', 'max:80'],
            'hospital' => ['nullable', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20', fn ($a, $v, $fail) => $v && ! Identifiers::isValidPhone($v) ? $fail('Enter a Pakistani number, e.g. 0300-1234567 or 062-2881234.') : null],
            'email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function validationAttributes(): array
    {
        return ['specialty_other' => 'specialty'];
    }

    public function messages(): array
    {
        return ['specialty_other.required_if' => 'Type the specialty.'];
    }

    public function startNew(string $name = ''): void
    {
        $this->reset();
        $this->resetValidation();
        $this->name = $name;
    }

    public function load(Doctor $doctor): void
    {
        $this->reset();
        $this->resetValidation();
        $this->doctor = $doctor;

        $known = in_array($doctor->specialty, Doctor::SPECIALTIES, true);
        $this->fill([
            'name' => $doctor->name,
            'specialty' => $doctor->specialty === null ? '' : ($known ? $doctor->specialty : 'other'),
            'specialty_other' => $known ? '' : (string) $doctor->specialty,
            'hospital' => (string) $doctor->hospital,
            'city' => (string) $doctor->city,
            'phone' => (string) $doctor->phone_display,
            'email' => (string) $doctor->email,
        ]);
    }

    public function save(): Doctor
    {
        $data = $this->validate();
        $data['specialty'] = $data['specialty'] === 'other' ? trim($data['specialty_other']) : $data['specialty'];
        unset($data['specialty_other']);
        $data = array_map(fn ($v) => is_string($v) && trim($v) === '' ? null : $v, $data);

        $doctor = $this->doctor ?? new Doctor;
        $doctor->fill($data)->save();

        return $doctor;
    }
}
