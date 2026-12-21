<?php

use App\Http\Middleware\AssignRequestId;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Route;

it('shows a friendly, self-contained 404 page', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('data-error-page="404"', false)
        ->assertSee('We couldn’t find that page')
        ->assertDontSee('/build/assets/', false); // no Vite: renders even when the app is broken
});

it('shows a friendly 403 page', function () {
    $lab = $this->createLab();
    $this->actingAs($this->adminOf($lab))->get(route('ops.labs'))
        ->assertForbidden()
        ->assertSee('You don’t have access to this page');
});

it('explains expired sessions, rate limits and maintenance', function () {
    expect(view('errors.419')->render())->toContain('Your session expired')->toContain('Reload the page')
        ->and(view('errors.429', ['exception' => new Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException(60)])->render())->toContain('wait a minute')
        ->and(view('errors.503')->render())->toContain('OtoCloud is being updated');
});

it('tags every response and log line with a request reference', function () {
    $response = $this->get('/');
    $ref = $response->headers->get('X-Request-Id');

    expect($ref)->toMatch('/^[A-Z0-9]{10}$/')
        ->and(Context::get('ref'))->toBe($ref);

    // A load balancer's id is kept when it looks safe, replaced when it doesn't.
    expect($this->get('/', ['X-Request-Id' => 'lb-1234-abcd'])->headers->get('X-Request-Id'))->toBe('lb-1234-abcd');
    expect($this->get('/', ['X-Request-Id' => '<script>'])->headers->get('X-Request-Id'))->toMatch('/^[A-Z0-9]{10}$/');
});

it('shows the reference on the 500 page without leaking details', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/__boom', fn () => throw new RuntimeException('database password is hunter2'));

    $response = $this->get('/__boom')->assertStatus(500);

    $ref = $response->headers->get('X-Request-Id');
    $response->assertSee('Something went wrong on our side')
        ->assertSee('data-error-ref="'.$ref.'"', false)
        ->assertDontSee('hunter2');
    expect(AssignRequestId::current())->toBe($ref);
});

it('marks debug mode for the client only when debug is on', function () {
    config(['app.debug' => false]);
    $this->get('/')->assertDontSee('data-app-debug', false);

    config(['app.debug' => true]);
    $this->get('/')->assertSee('data-app-debug', false);
});
