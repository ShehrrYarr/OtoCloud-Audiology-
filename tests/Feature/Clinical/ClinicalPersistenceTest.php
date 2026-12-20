<?php

use App\Enums\Conduction;
use App\Enums\CurveType;
use App\Enums\Ear;
use App\Enums\Stimulus;
use App\Enums\Transducer;
use App\Models\AcousticReflex;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\TympanometryRecord;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->patient = $this->createPatient($this->lab);
    $this->actingAs($this->adminOf($this->lab));
    $this->session = AudiologySession::create([
        'patient_id' => $this->patient->id,
        'examiner_name' => 'ADM',
        'session_datetime' => '2017-12-04 14:50:24',
        'counseling_overlays_json' => ['speech_banana' => true, 'severity_areas' => false],
    ]);
});

it('persists manually entered audiogram points with their full symbol description', function () {
    AudiogramPoint::create([
        'audiology_session_id' => $this->session->id,
        'ear' => Ear::Left,
        'conduction' => Conduction::Bone,
        'transducer' => Transducer::Bone,
        'stimulus' => Stimulus::Warble,
        'masked' => true,
        'masking_level_db' => 50,
        'curve_type' => CurveType::HL,
        'frequency_hz' => 2000,
        'db_hl' => 15,
    ]);

    $point = $this->session->audiogramPoints()->sole();

    expect($point->ear)->toBe(Ear::Left)
        ->and($point->conduction)->toBe(Conduction::Bone)
        ->and($point->stimulus)->toBe(Stimulus::Warble)
        ->and($point->masked)->toBeTrue()
        ->and($point->masking_level_db)->toBe(50)
        ->and($point->db_hl)->toBe(15)
        ->and($point->no_response)->toBeFalse()
        ->and($point->lab_id)->toBe($this->lab->id);
});

it('stores negative thresholds, no-response marks and high frequencies', function () {
    $base = ['audiology_session_id' => $this->session->id, 'ear' => Ear::Right, 'conduction' => Conduction::Air];

    AudiogramPoint::create([...$base, 'frequency_hz' => 125, 'db_hl' => -10]);
    AudiogramPoint::create([...$base, 'frequency_hz' => 8000, 'db_hl' => 120, 'no_response' => true]);
    AudiogramPoint::create([...$base, 'transducer' => Transducer::HfPhone, 'frequency_hz' => 16000, 'db_hl' => 70]);

    expect($this->session->audiogramPoints()->orderBy('frequency_hz')->pluck('db_hl', 'frequency_hz')->all())
        ->toBe([125 => -10, 8000 => 120, 16000 => 70]);
});

it('keeps one threshold per symbol and frequency', function () {
    $point = ['audiology_session_id' => $this->session->id, 'ear' => Ear::Right, 'conduction' => Conduction::Air, 'frequency_hz' => 1000, 'db_hl' => 30];

    AudiogramPoint::create($point);
    AudiogramPoint::create([...$point, 'db_hl' => 35]);
})->throws(UniqueConstraintViolationException::class);

it('allows masked and unmasked thresholds at the same frequency', function () {
    $point = ['audiology_session_id' => $this->session->id, 'ear' => Ear::Right, 'conduction' => Conduction::Air, 'frequency_hz' => 1000];

    AudiogramPoint::create([...$point, 'db_hl' => 30]);
    AudiogramPoint::create([...$point, 'db_hl' => 45, 'masked' => true]);

    expect($this->session->audiogramPoints()->count())->toBe(2);
});

it('persists tympanometry values, curve and reflexes', function () {
    TympanometryRecord::create([
        'audiology_session_id' => $this->session->id,
        'patient_id' => $this->patient->id,
        'ear' => 'right',
        'volume_ml' => 0.70,
        'pressure_dapa' => -28,
        'compliance_ml' => 0.33,
        'gradient_dapa' => 96,
        'curve_points_json' => [[-400, 0.02], [-28, 0.33], [200, 0.01]],
        'recorded_at' => $this->session->session_datetime,
    ]);
    AcousticReflex::create([
        'audiology_session_id' => $this->session->id, 'ear' => 'right', 'mode' => 'ipsi', 'frequency_hz' => 1000, 'threshold_db' => 90,
    ]);

    $tymp = TympanometryRecord::sole();

    expect($tymp->probe_hz)->toBe(226)
        ->and($tymp->volume_ml)->toBe('0.70')
        ->and($tymp->pressure_dapa)->toBe(-28)
        ->and($tymp->compliance_ml)->toBe('0.33')
        ->and($tymp->gradient_dapa)->toBe(96)
        ->and($tymp->curve_points_json[1])->toBe([-28, 0.33])
        ->and($this->session->acousticReflexes()->sole()->threshold_db)->toBe(90);
});

it('round-trips counseling overlay settings', function () {
    expect($this->session->fresh()->counseling_overlays_json)->toBe(['speech_banana' => true, 'severity_areas' => false]);
});

it('deletes a session\'s points and tymps with it', function () {
    AudiogramPoint::create(['audiology_session_id' => $this->session->id, 'ear' => Ear::Right, 'conduction' => Conduction::Air, 'frequency_hz' => 500, 'db_hl' => 20]);
    TympanometryRecord::create(['audiology_session_id' => $this->session->id, 'patient_id' => $this->patient->id, 'ear' => 'left', 'recorded_at' => now()]);

    $this->session->delete();

    expect(AudiogramPoint::count())->toBe(0)->and(TympanometryRecord::count())->toBe(0);
});
