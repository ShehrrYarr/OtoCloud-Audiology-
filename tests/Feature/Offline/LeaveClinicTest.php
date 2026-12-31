<?php

use App\Models\AuditLog;
use App\Models\Lab;
use App\Models\OfflineClinic;
use App\Models\Patient;
use App\Offline\Laptop;
use App\Offline\LeaveClinic;
use App\Support\LabFiles;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Volt\Volt;
use Tests\Support\TwoPlaces;

/* A laptop is taken off one clinic and set up for another one. All people are invented. */

beforeEach(function () {
    if (function_exists('xdebug_info') && in_array('develop', xdebug_info('mode'), true)) {
        $this->markTestSkipped('Switch Xdebug off for these: composer test, or XDEBUG_MODE=off.');
    }
    $this->travelTo('2026-12-30 09:00:00');

    // The real thing deletes sign-ins and logs: here in a folder of its own.
    $this->storage = sys_get_temp_dir().'/oto-leave-'.Str::random(10);
    $this->realStorage = storage_path();
    foreach (['framework/sessions', 'framework/views', 'logs', 'app/private/livewire-tmp'] as $dir) {
        File::ensureDirectoryExists("{$this->storage}/{$dir}");
    }
    app()->useStoragePath($this->storage);
    foreach (['framework/sessions/abc', 'logs/laravel-2026-12-30.log', 'app/private/livewire-tmp/photo.png'] as $file) {
        File::put("{$this->storage}/{$file}", 'Someone Invented');
    }

    $this->old = $this->createLab(['code' => 'OLD', 'name' => 'Old Clinic']);
    $this->new = $this->createLab(['code' => 'NEW', 'name' => 'New Clinic']);
    $this->places = new TwoPlaces($this, $this->old);
    $this->client = fn (string $name) => Patient::create(['person_id' => Str::random(8), 'first_name' => $name, 'last_name' => 'Invented', 'birth_date' => '1990-05-04', 'gender' => 'male']);
    $this->places->onWebsite(fn () => ($this->client)('Oldclient'));
    $this->places->connect();

    $this->ask = fn (string $pin = '274918') => $this->places->onLaptop(function () use ($pin) {
        auth()->forgetGuards();
        $page = Volt::test('pages.offline.pin')->assertSee('Use this laptop for another clinic')->call('askToLeave')->set('leavePin', $pin)->call('leave');

        return ['errors' => $page->errors()->get('leavePin'), 'redirected' => isset($page->effects['redirect']), 'leaving' => LeaveClinic::isUnderWay()];
    });
    $this->work = fn () => $this->places->onLaptop(fn () => Artisan::call('offline:work', ['--once' => true]));
    $this->rows = fn () => $this->places->onLaptop(fn () => collect(Schema::getTableListing(schemaQualified: false))
        ->reject(fn ($t) => in_array($t, ['migrations', 'offline_state']) || str_starts_with($t, 'sqlite_'))->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->filter()->all());
});

afterEach(function () {
    if (isset($this->realStorage)) {
        app()->useStoragePath($this->realStorage);
        File::deleteDirectory($this->storage);
    }
});

it('removes the old clinic and sets the laptop up for another one', function () {
    $this->places->onLaptop(fn () => LabFiles::disk()->put('labs/'.$this->old->id.'/patients/photo.jpg', 'picture'));
    expect(($this->rows)())->not->toBe([]);

    expect(($this->ask)())->toBe(['errors' => [], 'redirected' => true, 'leaving' => true]);
    ($this->work)();

    expect(($this->rows)())->toBe([]);
    $this->places->onLaptop(function () {
        expect(Laptop::isReady())->toBeFalse()->and(Laptop::get('token'))->toBeNull()->and(LabFiles::disk()->allFiles())->toBe([]);
        Volt::test('pages.offline.setup')->assertSee('The clinic was removed')->assertSee('Setup code');
    });
    expect(File::allFiles($this->storage.'/framework/sessions'))->toBe([])
        ->and(File::allFiles($this->storage.'/app/private'))->toBe([])
        ->and(File::exists($this->storage.'/logs/laravel-2026-12-30.log'))->toBeFalse();

    // Nothing is missing on the website, and it knows that the laptop is gone.
    $this->places->onWebsite(function () {
        expect(Patient::sole()->first_name)->toBe('Oldclient')
            ->and(OfflineClinic::of($this->old)->hasLaptop())->toBeFalse()
            ->and(AuditLog::where('action', 'offline.laptop_left')->count())->toBe(1);
        Illuminate\Support\Facades\URL::defaults(['lab' => $this->old->slug]);
        Volt::test('pages.lab.offline')->assertSee('No laptop is set up yet')->assertSee('Make setup code')->assertDontSee('Replace the laptop');
    });

    $this->places->lab = $this->new;
    $this->places->onWebsite(fn () => ($this->client)('Newclient'));
    $this->places->connect();
    $this->places->onLaptop(function () {
        expect(Lab::pluck('name')->all())->toBe(['New Clinic'])
            ->and(Patient::withoutGlobalScopes()->pluck('first_name')->all())->toBe(['Newclient'])
            ->and(Laptop::get('clinic_removed'))->toBeFalse();
    });
});

it('still notes changes for the next laptop of the clinic that was left', function () {
    ($this->ask)();
    ($this->work)();
    $this->travel(1)->hours();
    $this->places->onWebsite(function () {
        Patient::sole()->update(['first_name' => 'Renamed']);
        ($this->client)('Later');
    });
    $this->travel(1)->hours();
    $this->places->connect();
    $this->places->onLaptop(fn () => expect(Patient::orderBy('id')->pluck('first_name')->sort()->values()->all())->toBe(['Later', 'Renamed']));
});

it('sends what is still waiting before anything is removed', function () {
    $this->places->onLaptop(fn () => ($this->client)('Unsent'));
    expect(($this->ask)()['leaving'])->toBeTrue();
    ($this->work)();

    expect(($this->rows)())->toBe([]);
    $this->places->onWebsite(fn () => expect(Patient::pluck('first_name')->sort()->values()->all())->toBe(['Oldclient', 'Unsent']));
});

it('removes nothing when the internet stops before everything is sent', function () {
    $this->places->onLaptop(fn () => ($this->client)('Unsent'));
    ($this->ask)();
    $this->places->internet = false;
    ($this->work)();

    $this->places->onLaptop(function () {
        expect(Patient::count())->toBe(2)->and(LeaveClinic::isUnderWay())->toBeFalse()->and(Laptop::isReady())->toBeTrue();
        auth()->forgetGuards();
        Volt::test('pages.offline.pin')->assertSee('1 entry on this laptop is not on the website yet')->assertSee('Open OtoCloud');
    });
    // Without internet it does not even start.
    expect(($this->ask)())->toMatchArray(['leaving' => false, 'redirected' => false])->and(($this->ask)()['errors'][0])->toContain('needs the internet');
    expect(File::exists($this->storage.'/framework/sessions/abc'))->toBeTrue();
});

it('works on a laptop whose clinic has another laptop now, but not while entries are stuck on it', function () {
    $this->places->onWebsite(fn () => OfflineClinic::of($this->old)->connectLaptop('Other laptop', '1'));
    $this->places->onLaptop(fn () => ($this->client)('Stuck'));
    ($this->work)();

    $answer = ($this->ask)();
    expect($answer['leaving'])->toBeFalse()->and($answer['errors'][0])->toContain('1 entry on this laptop is not on the website yet', 'cannot be sent any more');
    $this->places->onLaptop(function () {
        auth()->forgetGuards();
        Volt::test('pages.offline.pin')->assertSee('not connected any more');
        DB::table('sync_records')->update(['pending' => false]);
        Laptop::put(['files_open' => false]);
    });

    expect(($this->ask)()['leaving'])->toBeTrue();
    ($this->work)();
    expect(($this->rows)())->toBe([]);
    // The clinic's other laptop stays connected.
    $this->places->onWebsite(fn () => expect(OfflineClinic::of($this->old)->laptop_name)->toBe('Other laptop'));
});

it('needs the PIN, with the same limit as signing in', function () {
    foreach (range(1, 4) as $i) {
        expect(($this->ask)('111222'))->toMatchArray(['leaving' => false])->and(($this->places->onLaptop(fn () => Laptop::get('pin_tries'))))->toBe($i);
    }
    ($this->ask)('111222');
    $this->places->onLaptop(function () {
        auth()->forgetGuards();
        Volt::test('pages.offline.pin')->assertSee('Too many wrong PINs')->set('leavePin', '274918')->call('leave');
        expect(LeaveClinic::isUnderWay())->toBeFalse()->and(Patient::count())->toBe(1);
    });
});

it('opens no other page meanwhile, and gives up after ten minutes', function () {
    ($this->ask)();
    $this->places->onLaptop(function () {
        $this->get('/'.$this->old->slug.'/dashboard')->assertRedirect('/pin');
        $this->get('/pin')->assertOk()->assertSee('Removing this clinic');
    });
    $this->travel(11)->minutes();
    ($this->work)();
    $this->places->onLaptop(function () {
        expect(Patient::count())->toBe(1);
        $this->get('/'.$this->old->slug.'/dashboard')->assertOk();
    });
});

it('is not possible on the website', function () {
    $this->places->onWebsite(function () {
        Laptop::put(['leaving' => now()->timestamp]);
        app(LeaveClinic::class)->finish();
        expect(Patient::count())->toBe(1);
        $this->postJson('/api/offline/leave')->assertUnauthorized();
    });
});

it('sends a picture again when the internet stopped in the middle', function () {
    $path = 'labs/'.$this->old->id.'/patients/face.jpg';
    $this->places->onLaptop(function () use ($path) {
        LabFiles::disk()->put($path, Illuminate\Http\UploadedFile::fake()->image('face.jpg')->getContent());
        Patient::sole()->update(['picture_path' => $path]);
    });
    $this->travel(1)->minutes();
    $this->places->loseAnswerOf = '/pull';
    expect($this->places->failedSync())->not->toBe('It did not fail.');
    $this->places->loseAnswerOf = null;
    $this->places->onLaptop(fn () => expect(Laptop::waiting())->toBe(0)->and(Laptop::get('files_open'))->toBeTrue());

    $this->places->sync();
    $this->places->onWebsite(fn () => expect(LabFiles::disk()->exists($path))->toBeTrue());
    $this->places->onLaptop(fn () => expect(Laptop::get('files_open'))->toBeFalse());
});
