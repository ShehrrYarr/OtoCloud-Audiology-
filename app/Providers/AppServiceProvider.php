<?php

namespace App\Providers;

use App\Models\Patient;
use App\Policies\PatientPolicy;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Runs after Livewire registered its own; booted by Livewire as usual.
        $this->app->instance(\Livewire\Mechanisms\HandleRequests\HandleRequests::class, new \App\Support\BasePathLivewireRequests);

        // One tenant context per request/job (scoped = reset between Octane requests and queued jobs).
        $this->app->bind(\App\Reports\Pdf\PdfRenderer::class, fn ($app) => $app->make(
            \App\Offline\Laptop::is() ? \App\Reports\Pdf\EdgeRenderer::class : \App\Reports\Pdf\BrowsershotRenderer::class));
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(\App\Offline\ChangeLog::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(\App\Models\Doctor::class, \App\Policies\DoctorPolicy::class);

        \App\Offline\ChangeLog::listen();

        // Livewire's update requests (every click and autosave on a page) go to /livewire/update,
        // not the page's route. Re-run the page's role and lab checks there too, so a suspended
        // lab or a changed role stops working at once instead of at the next page load.
        // ResolveShop keeps the shop context (its slug in links) on those requests as well.
        \Livewire\Livewire::addPersistentMiddleware([
            \App\Http\Middleware\ResolveShop::class,
            \App\Http\Middleware\EnsureRole::class,
            \App\Http\Middleware\EnsureLabIsActive::class,
        ]);
    }
}
