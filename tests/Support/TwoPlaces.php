<?php

namespace Tests\Support;

use App\Models\Lab;
use App\Models\OfflineClinic;
use App\Models\User;
use App\Offline\ChangeLog;
use App\Offline\SyncRunner;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A website and a clinic's laptop in one test, each with its own database and pictures.
 * The laptop's requests go through the website's real routes and middleware.
 */
class TwoPlaces
{
    public bool $internet = true;

    /** Requests to this address reach the website, but its answer gets lost on the way back. */
    public ?string $loseAnswerOf = null;

    public int $requests = 0;

    /** The test run's own connection: SQLite, or MySQL as on the live site (DB_CONNECTION=mysql). */
    private string $website;

    private string $files;

    public function __construct(private TestCase $test, public Lab $lab)
    {
        $this->website = DB::getDefaultConnection();
        $this->files = sys_get_temp_dir().'/oto-two-places-'.Str::random(10);
        config([
            'database.connections.laptop' => [...config('database.connections.sqlite'), 'database' => ':memory:'],
            'app.url' => 'http://localhost',
        ]);
        $this->disk('website');
        $this->onLaptop(fn () => Artisan::call('migrate', ['--force' => true]));

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $this->toWebsite($request));
    }

    public function connect(): static
    {
        $clinic = OfflineClinic::of($this->lab);
        $clinic->setPin('274918');
        $code = $clinic->newSetupCode();
        $this->onLaptop(fn () => app(SyncRunner::class)->setUp($code, 'Test laptop'));
        $this->sync();

        return $this;
    }

    public function sync(): array
    {
        return $this->onLaptop(fn () => app(SyncRunner::class)->run());
    }

    /**
     * The message of a sync that must fail. Caught here, because Xdebug 3.3.2 crashes PHP when an
     * exception leaves through the "finally" below.
     */
    public function failedSync(): string
    {
        return $this->onLaptop(function () {
            try {
                app(SyncRunner::class)->run();
            } catch (\App\Offline\SyncProblem $e) {
                return $e->getMessage();
            }

            return 'It did not fail.';
        });
    }

    public function onLaptop(Closure $do): mixed
    {
        return $this->in('laptop', true, fn () => $this->signedIn($do));
    }

    public function onWebsite(Closure $do): mixed
    {
        return $this->in($this->website, false, fn () => $this->signedIn($do));
    }

    /** As the clinic's lab admin, with the clinic's data. */
    private function signedIn(Closure $do): mixed
    {
        $lab = \Schema::hasTable('labs') ? Lab::find($this->lab->id) : null;
        $admin = $lab ? User::where('lab_id', $lab->id)->where('role', 'lab_admin')->first() : null;
        $admin ? Auth::setUser($admin) : Auth::forgetGuards();

        return $lab ? app(TenantContext::class)->run($lab->id, $do) : $do();
    }

    private function in(string $connection, bool $laptop, Closure $do): mixed
    {
        $before = [DB::getDefaultConnection(), config('otocloud.offline.laptop'), app(TenantContext::class), app(ChangeLog::class), Auth::guard('web')->hasUser() ? Auth::user() : null];
        DB::setDefaultConnection($connection);
        config(['otocloud.offline.laptop' => $laptop]);
        app()->forgetInstance(TenantContext::class);
        app()->forgetInstance(ChangeLog::class);
        $this->disk($laptop ? 'laptop' : 'website');

        try {
            return $do();
        } finally {
            DB::setDefaultConnection($before[0]);
            config(['otocloud.offline.laptop' => $before[1]]);
            app()->instance(TenantContext::class, $before[2]);
            app()->instance(ChangeLog::class, $before[3]);
            Auth::forgetGuards();
            if ($before[4]) {
                Auth::setUser($before[4]);
            }
            $this->disk($before[1] ? 'laptop' : 'website');
        }
    }

    private function disk(string $place): void
    {
        config(['filesystems.disks.lab_files.root' => "{$this->files}/{$place}"]);
        Storage::forgetDisk('lab_files');
    }

    private function toWebsite(Request $request)
    {
        if (! $this->internet) {
            throw new ConnectionException('no internet');
        }
        $this->requests++;

        $answer = $this->in($this->website, false, function () use ($request) {
            Auth::forgetGuards();
            $url = parse_url($request->url());
            $server = ['HTTP_AUTHORIZATION' => $request->header('Authorization')[0] ?? '', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SYNC_FORMAT' => $request->header('X-Sync-Format')[0] ?? ''];
            parse_str($url['query'] ?? '', $query);

            if ($request->isMultipart()) {
                $parts = collect($request->data())->keyBy('name');
                $file = UploadedFile::fake()->createWithContent($parts['file']['filename'], $parts['file']['contents']);

                return $this->test->call('POST', $url['path'], ['path' => $parts['path']['contents']], [], ['file' => $file], $server);
            }

            return $this->test->call($request->method(), $url['path'], $query, [], [], [...$server, 'CONTENT_TYPE' => 'application/json'], $request->body());
        });
        if ($this->loseAnswerOf && str_contains($request->url(), $this->loseAnswerOf)) {
            return Http::failedConnection('cut off');
        }
        $body = $answer->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $answer->streamedContent() : $answer->getContent();

        return Http::response($body, $answer->getStatusCode(), ['Content-Type' => $answer->headers->get('Content-Type')]);
    }

    public function __destruct()
    {
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($this->files);
    }
}
