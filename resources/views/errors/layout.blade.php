{{--
    Error pages are self-contained (inline styles, no Vite, no database or session calls)
    so they still render when the thing that failed is the app itself.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · OtoCloud</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script>
        try {
            var t = sessionStorage.getItem('otocloud:data-bs-theme');
            if (t === 'auto' || ! t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            document.documentElement.dataset.theme = t;
        } catch (e) {}
    </script>
    <style>
        :root { --bg: #f5f6fa; --card: #fff; --text: #1f2937; --muted: #5c636a; --accent: #0a58ca; --accent-text: #fff; --border: #e5e7eb; color-scheme: light; }
        [data-theme=dark] { --bg: #16151c; --card: #201f27; --text: #f1f3f5; --muted: #adb5bd; --accent: #79adff; --accent-text: #0b1220; --border: #34333b; color-scheme: dark; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; background: var(--bg); color: var(--text); font: 16px/1.55 Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { width: 100%; max-width: 520px; background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 40px 32px; text-align: center; box-shadow: 0 10px 30px rgba(0, 0, 0, .06); }
        .brand { display: inline-flex; align-items: center; gap: 8px; color: var(--text); text-decoration: none; font-weight: 700; font-size: 18px; margin-bottom: 28px; }
        .brand-mark { display: inline-flex; width: 34px; height: 34px; align-items: center; justify-content: center; border-radius: 10px; background: var(--accent); color: var(--accent-text); }
        .code { font-size: 13px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--accent); margin: 0 0 8px; }
        h1 { font-size: 24px; line-height: 1.3; margin: 0 0 12px; }
        p { margin: 0 0 12px; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; margin-top: 24px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 18px; border-radius: 10px; border: 1px solid var(--border); background: transparent; color: var(--text); font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn-primary { background: var(--accent); border-color: var(--accent); color: var(--accent-text); }
        .btn:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
        .ref { margin-top: 20px; font-size: 13px; }
        .ref code { font: 600 13px/1 ui-monospace, SFMono-Regular, Consolas, monospace; color: var(--text); background: var(--bg); border: 1px solid var(--border); border-radius: 6px; padding: 3px 6px; user-select: all; }
    </style>
</head>
<body>
    <main data-error-page="@yield('code')" @hasSection('ref') data-error-ref="@yield('ref')" @endif>
        <a class="brand" href="{{ url('/') }}"><span class="brand-mark"><x-brand-mark size="20" /></span>OtoCloud</a>
        @hasSection('code')<p class="code">Error @yield('code')</p>@endif
        <h1>@yield('heading')</h1>
        @yield('body')
        <div class="actions">
            @section('actions')
                <button type="button" class="btn" onclick="history.length > 1 ? history.back() : location.assign('{{ url('/') }}')">Go back</button>
                <a class="btn btn-primary" href="{{ url('/') }}">OtoCloud home</a>
            @show
        </div>
        @hasSection('ref')
            <p class="ref">Reference <code>@yield('ref')</code> — quote it if you contact support.</p>
        @endif
    </main>
</body>
</html>
