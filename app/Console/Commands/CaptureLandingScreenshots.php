<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\AudiologySession;
use App\Models\Patient;
use App\Models\User;
use App\Reports\Pdf\BrowsershotRenderer;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Spatie\Browsershot\Browsershot;
use Throwable;

/**
 * Captures the product screenshots shown on the landing page from the live
 * demo lab, so they always match the current UI. Local use only: it needs the
 * app running (php artisan serve) and Chrome (PDF_CHROME_PATH).
 *
 *   php artisan demo:reset && php artisan landing:screenshots
 */
class CaptureLandingScreenshots extends Command
{
    protected $signature = 'landing:screenshots {--url= : Base URL of the running app (default APP_URL)} {--only= : Capture one shot by name}';

    protected $description = 'Capture landing page screenshots from the demo lab';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Run this on a development machine, not in production.');

            return self::FAILURE;
        }

        $base = rtrim($this->option('url') ?: config('app.url'), '/');
        $admin = User::where('role', Role::LabAdmin->value)->where('is_demo', true)->first();
        $customer = User::where('role', Role::Customer->value)->where('is_demo', true)->has('patient')->first();

        if (! $admin || ! $customer) {
            $this->error('No demo lab found. Run php artisan demo:reset first.');

            return self::FAILURE;
        }

        // Every address starts with the demo lab's own name.
        $shop = '/'.$admin->lab->slug;

        [$patient, $session, $infant, $visit] = app(TenantContext::class)->run($admin->lab_id, function () {
            $patient = Patient::where('person_id', 'like', '04121701%')->first() ?? Patient::first();
            $session = AudiologySession::where('patient_id', $patient->id)->oldest('session_datetime')->first();

            // A visit with ABR and OAE from the Sentiero, both with a difference between the ears.
            $visit = AudiologySession::whereHas('deviceTests', fn ($q) => $q->where('type', 'abr'))->whereHas('deviceTests', fn ($q) => $q->where('type', 'teoae'))
                ->latest('session_datetime')->first();

            return [$patient, $session, $visit?->patient_id, $visit?->id];
        });

        $shots = [
            'clients' => [$admin, "/clients?client={$patient->id}", 1440, 900],
            'audiometry' => [$admin, "/clients/{$patient->id}/suite/aud?session={$session->id}", 1680, 1000],
            'tympanometry' => [$admin, "/clients/{$patient->id}/suite/imp?session={$session->id}", 1680, 1000],
            'extended' => [$admin, "/clients/{$patient->id}/suite/oae?session={$session->id}", 1680, 1000],
            'abr' => [$admin, "/clients/{$infant}/suite/abr?session={$visit}", 1680, 1120],
            'oae' => [$admin, "/clients/{$infant}/suite/oae?session={$visit}", 1680, 1000],
            'designer' => [$admin, "/report-designer?template=combined&preview={$session->id}", 1680, 1000],
            'report' => [$admin, "/reports/{$session->id}/preview?template=combined", 1100, 1300],
            'portal' => [$customer, '/portal/results', 1440, 1000],
        ];

        foreach ($shots as $name => [$user, $path, $width, $height]) {
            if ($this->option('only') && $this->option('only') !== $name) {
                continue;
            }

            $file = public_path("images/landing/{$name}.jpg");
            try {
                $this->shot($base.$shop.$path, $user, $file, $width, $height);
                $this->line("  <info>✓</info> {$name}.jpg");
            } catch (Throwable $e) {
                $this->error("  ✗ {$name}: ".strtok($e->getMessage(), "\n"));
            }
        }

        return self::SUCCESS;
    }

    private function shot(string $url, User $user, string $file, int $width, int $height): void
    {
        $shot = BrowsershotRenderer::configure(Browsershot::url($url))
            ->useCookies([config('session.cookie') => $this->sessionCookie($user)])
            ->windowSize($width, $height)
            ->deviceScaleFactor(1.5)
            ->waitUntilNetworkIdle()
            ->setDelay(900)
            ->setScreenshotType('jpeg', 82);

        $shot->save($file);
    }

    /** A real signed-in session for the user, as the encrypted cookie the browser would hold. */
    private function sessionCookie(User $user): string
    {
        // A fresh driver each time: the database handler remembers whether its last row existed.
        $session = app('session')->forgetDrivers()->driver();
        $session->setId(null);
        $session->start();
        $session->put(Auth::guard('web')->getName(), $user->getAuthIdentifier());
        $session->put('password_hash_web', $user->getAuthPassword());
        $session->save();

        $name = config('session.cookie');

        return rawurlencode(encrypt(CookieValuePrefix::create($name, app('encrypter')->getKey()).$session->getId(), false));
    }
}
