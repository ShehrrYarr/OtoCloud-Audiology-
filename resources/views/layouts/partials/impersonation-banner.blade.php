@if (session()->has(\App\Services\AuditLogger::IMPERSONATOR_SESSION_KEY) && \Illuminate\Support\Facades\Route::has('impersonation.stop'))
    <div class="alert alert-info d-flex align-items-center gap-2 py-2 mb-4" role="status">
        <i class="ri-spy-line fs-5"></i>
        <span class="flex-grow-1">You're signed in as <strong>{{ auth()->user()->name }}</strong> for support.</span>
        <form method="POST" action="{{ route('impersonation.stop') }}">
            @csrf
            <button class="btn btn-sm btn-info">Return to Super Admin</button>
        </form>
    </div>
@endif
