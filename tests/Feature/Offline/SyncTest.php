<?php

use App\Models\Appointment;
use App\Models\AudiogramPoint;
use App\Models\AudiologySession;
use App\Models\DeviceTest;
use App\Models\Doctor;
use App\Models\HelperConnection;
use App\Models\Patient;
use App\Models\PatientJournal;
use App\Models\PossibleDouble;
use App\Models\ReportTemplate;
use App\Models\SyncHistory;
use App\Models\TympanometryRecord;
use App\Models\User;
use App\Offline\JoinClients;
use App\Offline\Laptop;
use App\Reports\TemplateRepository;
use App\Services\PersonIdGenerator;
use App\Services\PortalAccountManager;
use App\Support\LabFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\TwoPlaces;

/* The clinic's laptop and the website stay the same, without double entries. All people are invented. */

beforeEach(function () {
    // Xdebug 3.3 crashes PHP on errors that pass through two databases' worth of clean-up code.
    if (function_exists('xdebug_info') && in_array('develop', xdebug_info('mode'), true)) {
        $this->markTestSkipped('Switch Xdebug off for these: composer test, or XDEBUG_MODE=off.');
    }
    $this->travelTo('2026-12-30 09:00:00');
    $this->lab = $this->createLab(['code' => 'HLC']);
    $this->places = new TwoPlaces($this, $this->lab);

    $this->client = fn (array $values = []) => Patient::create([
        'person_id' => app(PersonIdGenerator::class)->next($this->lab->id), 'first_name' => 'Test', 'last_name' => 'Person',
        'birth_date' => '1990-05-04', 'gender' => 'male', ...$values,
    ]);
    $this->session = fn (Patient $p, array $values = []) => AudiologySession::create(['patient_id' => $p->id, 'session_datetime' => now(), ...$values]);
    $this->point = fn (AudiologySession $s, int $hz, int $db, array $values = []) => $s->audiogramPoints()->create(['ear' => 'right', 'conduction' => 'air', 'frequency_hz' => $hz, 'db_hl' => $db, ...$values]);

    // The same content on both sides, whatever the row numbers are.
    $this->content = fn () => [
        'clients' => Patient::with('referringDoctor')->orderBy('person_id')->get()->map(fn ($p) => [$p->person_id, $p->full_name, $p->birth_date->format('Y-m-d'), $p->mobile, $p->address, $p->referringDoctor?->name, $p->last_session_at?->toDateTimeString()])->all(),
        'sessions' => AudiologySession::with('patient', 'audiogramPoints')->get()->map(fn ($s) => [$s->patient->person_id, $s->session_datetime->toDateTimeString(), $s->comments, $s->report_json,
            $s->audiogramPoints->map(fn ($p) => "{$p->ear->value} {$p->conduction->value} ".(int) $p->masked." {$p->frequency_hz}={$p->db_hl}")->sort()->values()->all()])->sort()->values()->all(),
        'journal' => PatientJournal::with('patient')->get()->map(fn ($j) => [$j->patient->person_id, $j->title])->sort()->values()->all(),
    ];
    $this->same = function () {
        $website = $this->places->onWebsite($this->content);
        expect($this->places->onLaptop($this->content))->toEqual($website);

        return $website;
    };
});

it('copies everything the clinic has to a new laptop', function () {
    $this->places->onWebsite(function () {
        $doctor = Doctor::create(['name' => 'Dr. Invented Name']);
        $p = ($this->client)(['referring_doctor_id' => $doctor->id, 'mobile' => '0300-1234567']);
        $s = ($this->session)($p, ['comments' => 'First visit', 'report_json' => ['texts' => ['history' => 'Typed']]]);
        foreach ([500 => 20, 1000 => 25, 2000 => 40] as $hz => $db) {
            ($this->point)($s, $hz, $db);
        }
        PatientJournal::create(['patient_id' => $p->id, 'title' => 'Called', 'recorded_at' => now()]);
        Appointment::create(['patient_id' => $p->id, 'service_type' => 'full_audiometry', 'scheduled_at' => now()->addDay()]);
        TympanometryRecord::create(['patient_id' => $p->id, 'audiology_session_id' => $s->id, 'ear' => 'left', 'volume_ml' => 1.1, 'recorded_at' => now()]);
    });
    $this->places->connect();

    $website = ($this->same)();
    expect($website['clients'])->toHaveCount(1);
    $this->places->onLaptop(function () {
        expect(Laptop::isReady())->toBeTrue()
            ->and(Laptop::waiting())->toBe(0)
            ->and(Appointment::count())->toBe(1)
            ->and((float) TympanometryRecord::sole()->volume_ml)->toBe(1.1);
    });
});

it('sends what was entered without internet, once, and nothing twice', function () {
    $this->places->connect();
    $this->places->internet = false;

    $this->places->onLaptop(function () {
        $s = ($this->session)(($this->client)());
        ($this->point)($s, 1000, 30);
        expect(Laptop::waiting())->toBe(3);
    });
    expect($this->places->failedSync())->toStartWith('No internet connection.');

    $this->places->internet = true;
    $this->travel(1)->minutes();
    expect($this->places->sync()['sent'])->toBe(3)
        ->and($this->places->sync()['sent'])->toBe(0);
    $website = ($this->same)();
    expect($website['clients'])->toHaveCount(1)->and($website['sessions'][0][4])->toBe(['right air 0 1000=30']);
});

it('does not make double entries when the answer gets lost on the way', function () {
    $this->places->connect();
    $this->places->onLaptop(fn () => ($this->point)(($this->session)(($this->client)()), 1000, 30));

    $this->places->loseAnswerOf = '/push';
    expect($this->places->failedSync())->not->toBe('It did not fail.');
    $this->places->loseAnswerOf = null;
    $this->travel(1)->minutes();
    $this->places->sync();

    expect(($this->same)()['clients'])->toHaveCount(1);
    $this->places->onWebsite(fn () => expect(AudiogramPoint::count())->toBe(1)->and(PossibleDouble::count())->toBe(0));
});

it('keeps both changes when different things were changed, and the newest when it was the same thing', function () {
    $this->places->onWebsite(fn () => ($this->client)(['address' => 'Old street']));
    $this->places->connect();

    $this->travel(1)->hours();
    $this->places->onLaptop(fn () => Patient::sole()->update(['mobile' => '0300-1111111', 'address' => 'Laptop street']));
    $this->travel(1)->hours();
    $this->places->onWebsite(fn () => Patient::sole()->update(['first_name' => 'Changed', 'address' => 'Website street']));
    $this->travel(1)->hours();
    $this->places->sync();

    $website = ($this->same)();
    expect($website['clients'][0])->toContain('Changed Person', '+923001111111', 'Website street');
    $lost = $this->places->onWebsite(fn () => SyncHistory::sole());
    expect([$lost->field, $lost->old_value, $lost->kept_value, $lost->old_from])->toBe(['address', 'Laptop street', 'Website street', 'laptop']);

    // An ordinary change afterwards is not a conflict.
    $this->places->onLaptop(fn () => Patient::sole()->update(['address' => 'Newest street']));
    $this->travel(1)->minutes();
    $this->places->sync();
    expect(($this->same)()['clients'][0])->toContain('Newest street');
    $this->places->onWebsite(fn () => expect(SyncHistory::count())->toBe(1));
});

it('joins points that were set at the same spot on both sides', function () {
    $this->places->onWebsite(fn () => ($this->session)(($this->client)()));
    $this->places->connect();

    $this->travel(1)->hours();
    $this->places->onWebsite(function () {
        ($this->point)(AudiologySession::sole(), 1000, 30);
        ($this->point)(AudiologySession::sole(), 2000, 45);
    });
    $this->travel(1)->hours();
    $this->places->onLaptop(function () {
        ($this->point)(AudiologySession::sole(), 1000, 35);
        ($this->point)(AudiologySession::sole(), 4000, 60);
    });
    $this->travel(1)->minutes();
    $this->places->sync();

    expect(($this->same)()['sessions'][0][4])->toBe(['right air 0 1000=35', 'right air 0 2000=45', 'right air 0 4000=60']);
});

it('takes over deletions, moved points and points set again', function () {
    $this->places->onWebsite(function () {
        $s = ($this->session)(($this->client)());
        foreach ([500, 1000, 2000] as $hz) {
            ($this->point)($s, $hz, 20);
        }
    });
    $this->places->connect();
    $this->travel(1)->minutes();

    $this->places->onLaptop(function () {
        AudiogramPoint::where('frequency_hz', 500)->sole()->delete();
        AudiogramPoint::where('frequency_hz', 1000)->sole()->update(['frequency_hz' => 1500]);
    });
    $this->travel(1)->minutes();
    $this->places->sync();
    expect(($this->same)()['sessions'][0][4])->toBe(['right air 0 1500=20', 'right air 0 2000=20']);

    $this->travel(1)->minutes();
    $this->places->onWebsite(fn () => ($this->point)(AudiologySession::sole(), 500, 55));
    $this->travel(1)->minutes();
    $this->places->sync();
    expect(($this->same)()['sessions'][0][4])->toContain('right air 0 500=55');

    $this->travel(1)->minutes();
    $this->places->onWebsite(fn () => Patient::sole()->delete());
    $this->places->sync();
    expect(($this->same)())->toBe(['clients' => [], 'sessions' => [], 'journal' => []]);
});

it('keeps a client who was deleted in one place while a test was added in the other', function (string $deletedOn) {
    $this->places->onWebsite(fn () => ($this->point)(($this->session)(($this->client)(), ['comments' => 'Old']), 500, 20));
    $this->places->connect();
    $delete = fn () => Patient::sole()->delete();
    $add = fn () => ($this->point)(($this->session)(Patient::sole(), ['comments' => 'New']), 1000, 30);

    $this->travel(1)->hours();
    $deletedOn === 'website' ? $this->places->onWebsite($delete) : $this->places->onLaptop($delete);
    $this->travel(1)->hours();
    $deletedOn === 'website' ? $this->places->onLaptop($add) : $this->places->onWebsite($add);
    $this->travel(1)->minutes();
    $this->places->sync();
    $this->travel(1)->minutes();
    $this->places->sync();

    $website = ($this->same)();
    expect($website['clients'])->toHaveCount(1)->and(array_column($website['sessions'], 2))->toEqualCanonicalizing(['Old', 'New']);
    $this->places->onLaptop(fn () => expect(Laptop::waiting())->toBe(0));
})->with(['website', 'laptop']);

it('gives different numbers on the laptop and the website', function () {
    $this->places->connect();
    $website = $this->places->onWebsite(fn () => [($this->client)()->person_id, ($this->client)(['first_name' => 'Two', 'birth_date' => '1970-01-01'])->person_id]);
    $laptop = $this->places->onLaptop(fn () => [($this->client)(['first_name' => 'Three', 'birth_date' => '1980-01-01'])->person_id, ($this->client)(['first_name' => 'Four', 'birth_date' => '1981-01-01'])->person_id]);
    expect($website)->toBe(['30122601', '30122602'])->and($laptop)->toBe(['301226501', '301226502']);

    $this->places->sync();
    expect(($this->same)()['clients'])->toHaveCount(4);
    // The other side's range is not continued.
    $this->places->onWebsite(fn () => expect(app(PersonIdGenerator::class)->next($this->lab->id))->toBe('30122603'));
    $this->places->onLaptop(fn () => expect(app(PersonIdGenerator::class)->next($this->lab->id))->toBe('301226503'));
});

it('gives a new number when the same one was typed by hand for two people', function () {
    $this->places->connect();
    $this->places->onWebsite(fn () => ($this->client)(['person_id' => '777', 'first_name' => 'One', 'birth_date' => '1970-01-01']));
    $this->places->onLaptop(fn () => ($this->client)(['person_id' => '777', 'first_name' => 'Other', 'birth_date' => '1980-01-01']));
    $this->places->sync();

    expect(array_column(($this->same)()['clients'], 0))->toEqualCanonicalizing(['777', '30122601']);
    $this->places->onLaptop(fn () => expect(Patient::where('first_name', 'Other')->sole()->previousIds())->toBe(['777']));
});

it('joins a client who was surely registered twice', function () {
    $this->places->connect();
    $same = ['first_name' => 'Same', 'cnic' => '31202-1234567-1'];
    $this->places->onWebsite(fn () => ($this->session)(($this->client)($same), ['comments' => 'Website']));
    $this->places->onLaptop(fn () => ($this->session)(($this->client)([...$same, 'address' => 'Laptop street']), ['comments' => 'Laptop']));
    $this->travel(1)->minutes();
    $this->places->sync();

    $website = ($this->same)();
    expect($website['clients'])->toHaveCount(1)
        ->and($website['clients'][0])->toContain('30122601', 'Laptop street')
        ->and(array_column($website['sessions'], 2))->toEqualCanonicalizing(['Website', 'Laptop']);

    // Entries made on the laptop later still find the joined client.
    $this->travel(1)->minutes();
    $this->places->onLaptop(function () {
        expect(Patient::sole()->previousIds())->toBe(['301226501']);
        ($this->session)(Patient::sole(), ['comments' => 'Later']);
        // The number is on reports and in the Sentiero, so nobody else ever gets it.
        expect(app(PersonIdGenerator::class)->next($this->lab->id))->toBe('301226502');
    });
    $this->places->sync();
    expect(($this->same)()['sessions'])->toHaveCount(3);
});

it('never joins by a guess: brothers with one CNIC, or one name with different birth dates', function () {
    $this->places->connect();
    $family = ['cnic' => '31202-1234567-1', 'mobile' => '0300-1234567'];
    $this->places->onWebsite(function () use ($family) {
        ($this->client)([...$family, 'first_name' => 'Hassan', 'birth_date' => '2020-01-01']);
        ($this->client)(['first_name' => 'Unclear', 'mobile' => '0300-7777777', 'birth_date' => '1990-01-01']);
    });
    $this->places->onLaptop(function () use ($family) {
        ($this->client)([...$family, 'first_name' => 'Hussain', 'birth_date' => '2020-01-01']); // a twin
        ($this->client)([...$family, 'first_name' => 'Bilal', 'birth_date' => '2023-01-01']);   // a brother
        ($this->client)(['first_name' => 'Unclear', 'mobile' => '0300-7777777', 'birth_date' => '1991-01-01']);
    });
    $this->places->sync();

    expect(($this->same)()['clients'])->toHaveCount(5);
    $pairs = $this->places->onWebsite(fn () => PossibleDouble::with('first', 'second')->get()->map(fn ($d) => $d->first->first_name.'/'.$d->second->first_name)->all());
    expect($pairs)->toEqualCanonicalizing(['Hassan/Hussain', 'Unclear/Unclear']);
});

it('joins possible doubles when the clinic says so, on both sides', function () {
    $this->places->connect();
    $this->places->onWebsite(fn () => ($this->session)(($this->client)(['first_name' => 'Unclear', 'birth_date' => '1990-01-01', 'mobile' => '0300-7777777']), ['comments' => 'A']));
    $this->places->onLaptop(function () {
        $p = ($this->client)(['first_name' => 'Unclear', 'birth_date' => '1991-01-01', 'mobile' => '0300-7777777', 'address' => 'Somewhere']);
        ($this->session)($p, ['comments' => 'B']);
        PatientJournal::create(['patient_id' => $p->id, 'title' => 'Note', 'recorded_at' => now()]);
    });
    $this->places->sync();
    $this->travel(1)->minutes();
    $this->places->onWebsite(function () {
        $double = PossibleDouble::with('first', 'second')->sole();
        app(JoinClients::class)->handle($this->lab, $double->first, $double->second);
        expect(PossibleDouble::count())->toBe(0);
    });
    $this->places->sync();

    $website = ($this->same)();
    expect($website['clients'])->toHaveCount(1)->and($website['clients'][0])->toContain('30122601', 'Somewhere')
        ->and($website['sessions'])->toHaveCount(2)->and($website['journal'])->toBe([['30122601', 'Note']]);
});

it('adds a doctor only once', function () {
    $this->places->connect();
    $this->places->onWebsite(fn () => Doctor::create(['name' => 'Dr. Invented Name', 'hospital' => 'City Hospital']));
    $this->places->onLaptop(fn () => ($this->client)(['referring_doctor_id' => Doctor::create(['name' => 'dr invented name', 'phone' => '0621234567'])->id]));
    $this->places->sync();

    ($this->same)();
    foreach (['onWebsite', 'onLaptop'] as $place) {
        $this->places->{$place}(fn () => expect(Doctor::sole()->hospital)->toBe('City Hospital')->and(Patient::sole()->referring_doctor_id)->toBe(Doctor::sole()->id));
    }
});

it('takes portal logins made on the laptop, but never sends a password to it', function () {
    $this->places->onWebsite(fn () => app(PortalAccountManager::class)->setCredentials(($this->client)(['mobile' => '0300-1234567']), 'website-pass-1'));
    $this->places->connect();
    $this->places->onLaptop(function () {
        expect(Hash::check('website-pass-1', User::where('role', 'customer')->sole()->password))->toBeFalse();
        app(PortalAccountManager::class)->setCredentials(($this->client)(['first_name' => 'New', 'birth_date' => '1980-01-01', 'mobile' => '0300-7654321']), 'laptop-pass-1');
    });
    $this->places->sync();

    $this->places->onWebsite(function () {
        $new = Patient::where('first_name', 'New')->sole()->user;
        expect($new->role->value)->toBe('customer')->and(Hash::check('laptop-pass-1', $new->password))->toBeTrue()
            ->and(Hash::check('website-pass-1', Patient::where('first_name', 'Test')->sole()->user->password))->toBeTrue();
    });
});

it('exchanges pictures in both directions', function () {
    $store = fn (string $name) => function () use ($name) {
        $p = Patient::sole();
        $path = UploadedFile::fake()->image($name)->storeAs("labs/{$this->lab->id}/patients", $name, LabFiles::DISK);
        $p->update(['picture_path' => $path]);

        return $path;
    };
    $this->places->onWebsite(fn () => ($this->client)());
    $first = $this->places->onWebsite($store('website.jpg'));
    $this->places->connect();
    $this->places->onLaptop(fn () => expect(LabFiles::disk()->exists($first))->toBeTrue());

    $this->travel(1)->minutes();
    $second = $this->places->onLaptop($store('laptop.png'));
    $this->places->sync();
    $this->places->onWebsite(fn () => expect(LabFiles::disk()->exists($second))->toBeTrue()->and(Patient::sole()->picture_path)->toBe($second));
});

it('keeps the default report template although its row number differs', function () {
    $this->places->connect();
    $this->places->onWebsite(function () {
        ReportTemplate::create(['name' => 'Filler', 'layout_json' => ['blocks' => []]])->delete();
        $t = ReportTemplate::create(['name' => 'Mine', 'layout_json' => ['blocks' => []]]);
        app(TemplateRepository::class)->setDefault($this->lab->refresh(), (string) $t->id);
    });
    $this->places->sync();
    $this->places->onLaptop(function () {
        $lab = Laptop::lab();
        expect(app(TemplateRepository::class)->defaultKey($lab))->toBe((string) ReportTemplate::sole()->id);
    });
});

it('stores a device test once when the helper sent it to both', function () {
    $this->places->onWebsite(fn () => ($this->client)(['person_id' => '12345678']));
    $this->places->onWebsite(fn () => HelperConnection::issue('Laptop'));
    $this->places->connect();
    $id = (string) Str::uuid();
    $receive = fn () => app(App\DeviceTests\DeviceTestInbox::class)->receive(HelperConnection::sole(), [
        'id' => $id, 'type' => 'abr', 'ear' => 'right', 'tested_at' => now()->toDateTimeString(), 'abr' => ['traces' => []],
        'patient' => ['number' => '12345678', 'first_name' => 'Test', 'last_name' => 'Person', 'birth_date' => '1990-05-04'],
    ]);
    expect($this->places->onWebsite($receive))->toBe('filed')->and($this->places->onLaptop($receive))->toBe('filed');
    $this->travel(1)->minutes();
    $this->places->sync();

    ($this->same)();
    foreach (['onWebsite', 'onLaptop'] as $place) {
        $this->places->{$place}(fn () => expect(DeviceTest::count())->toBe(1)->and(AudiologySession::count())->toBe(1)
            ->and(DeviceTest::sole()->audiology_session_id)->toBe(AudiologySession::sole()->id));
    }
});

it('syncs removed ABR curves and their heights both ways', function () {
    $this->places->onWebsite(fn () => ($this->client)(['person_id' => '12345678']));
    $this->places->onWebsite(fn () => HelperConnection::issue('Laptop'));
    $this->places->connect();
    $trace = ['level' => 80, 'frames' => 1, 'scale' => 1, 'samples' => array_fill(0, 256, 1), 'marks' => []];
    $this->places->onLaptop(fn () => app(App\DeviceTests\DeviceTestInbox::class)->receive(HelperConnection::sole(), [
        'id' => (string) Str::uuid(), 'type' => 'abr', 'ear' => 'right', 'tested_at' => now()->toDateTimeString(),
        'patient' => ['number' => '12345678', 'first_name' => 'Test', 'last_name' => 'Person', 'birth_date' => '1990-05-04'],
        'abr' => ['sample_rate' => 16000, 'plot_end' => 240, 'traces' => [$trace, ['level' => 60] + $trace, ['level' => 40] + $trace]],
        'curve_view' => ['height' => 1.25, 'traces' => [['trace' => 2, 'removed' => true, 'height' => 1], ['trace' => 1, 'removed' => false, 'height' => 1.6]]],
    ]));
    $this->travel(1)->minutes();
    $this->places->sync();

    $view = function () {
        $reading = new App\DeviceTests\AbrReading(DeviceTest::sole());

        return [$reading->zoom(), array_map(fn ($t) => [$t->level, $t->stretch], $reading->shown())];
    };
    expect($this->places->onWebsite($view))->toBe([1.25, [[80, 1.0], [60, 1.6]]]);

    $this->places->onWebsite(function () {
        $review = app(App\DeviceTests\DeviceTestReview::class);
        $review->height(DeviceTest::sole(), 1, 0);
        $review->height(DeviceTest::sole(), 0, 1);
        $review->show(DeviceTest::sole(), 2, true);
    });
    $this->travel(1)->minutes();
    $this->places->sync();
    expect($this->places->onLaptop($view))->toBe([1.25, [[80, 1.25], [60, 1.0], [40, 1.0]]]);
});

it('corrects a laptop clock that is wrong', function () {
    $this->places->onWebsite(fn () => ($this->client)(['address' => 'Old']));
    $this->places->connect();
    // The laptop believes it is ten days later.
    $this->places->onLaptop(function () {
        Laptop::put(['clock_offset' => 0]);
        $this->travel(10)->days();
        Patient::sole()->update(['address' => 'Laptop']);
        $this->travelBack();
        $this->travelTo('2026-12-30 09:10:00');
    });
    $this->places->sync();
    $this->travel(1)->hours();
    $this->places->onWebsite(fn () => Patient::sole()->update(['address' => 'Website later']));
    $this->places->sync();

    expect(($this->same)()['clients'][0])->toContain('Website later');
});

it('works through more entries than fit in one request', function () {
    $this->places->onWebsite(fn () => collect(range(1, 340))->each(fn ($i) => ($this->client)(['person_id' => "W{$i}", 'birth_date' => now()->subDays(1000 + $i)->toDateString()])));
    $this->places->connect();
    $this->places->onLaptop(fn () => collect(range(1, 230))->each(fn ($i) => ($this->client)(['person_id' => "L{$i}", 'birth_date' => now()->subDays(9000 + $i)->toDateString()])));
    $this->places->sync();
    $this->places->onWebsite(fn () => expect(Patient::count())->toBe(570));
    $this->places->onLaptop(fn () => expect(Patient::count())->toBe(570)->and(Laptop::waiting())->toBe(0));
});
