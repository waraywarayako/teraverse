<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TerraVerse local play test</title>
    <style>
        :root { color-scheme: light; font: 16px/1.5 system-ui, sans-serif; background: #f3f5ef; color: #172a24; }
        body { max-width: 860px; margin: 0 auto; padding: 2rem 1rem; }
        h1, h2 { line-height: 1.2; }
        .panel { background: white; border: 1px solid #cad6ce; border-radius: 12px; padding: 1.25rem; margin: 1rem 0; }
        .forms { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem; }
        label { display: block; margin: .75rem 0; font-weight: 600; }
        input { display: block; box-sizing: border-box; width: 100%; font: inherit; padding: .55rem; border: 1px solid #879e92; border-radius: 6px; }
        button { font: inherit; font-weight: 700; color: white; background: #235e45; border: 0; border-radius: 6px; padding: .6rem 1rem; cursor: pointer; }
        button:focus-visible, input:focus-visible { outline: 3px solid #d49b25; outline-offset: 2px; }
        .error { border: 1px solid #a93432; background: #fff0ef; padding: .75rem; border-radius: 6px; }
        .muted { color: #465c52; }
    </style>
</head>
<body>
    <main>
        <h1>TerraVerse local play test</h1>
        <p class="muted">This is a local account and economy test page. It uses a server session and CSRF-protected forms. No cash payment or withdrawal is available.</p>

        @if ($errors->any())
            <div class="error" role="alert">
                <strong>Could not complete the request.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($user === null)
            <div class="forms">
                <section class="panel" aria-labelledby="register-heading">
                    <h2 id="register-heading">Create a test account</h2>
                    <form method="post" action="{{ route('play.register') }}">
                        @csrf
                        <label>Name <input name="name" value="{{ old('name') }}" maxlength="80" autocomplete="name" required></label>
                        <label>Email <input name="email" type="email" value="{{ old('email') }}" autocomplete="email" required></label>
                        <label>Password <input name="password" type="password" minlength="12" autocomplete="new-password" required></label>
                        <label>Confirm password <input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></label>
                        <button type="submit">Register</button>
                    </form>
                </section>
                <section class="panel" aria-labelledby="login-heading">
                    <h2 id="login-heading">Sign in</h2>
                    <form method="post" action="{{ route('play.login') }}">
                        @csrf
                        <label>Email <input name="email" type="email" autocomplete="email" required></label>
                        <label>Password <input name="password" type="password" autocomplete="current-password" required></label>
                        <button type="submit">Sign in</button>
                    </form>
                </section>
            </div>
        @else
            <section class="panel">
                <h2>Welcome, {{ $user->name }}</h2>
                <p>Available starter TG: <strong>{{ number_format($availableTG) }}</strong></p>
                <p>Reserved starter TG: <strong>{{ number_format($reservedTG) }}</strong></p>
                <p>Reward-eligible TG: <strong>0</strong></p>
                <form method="post" action="{{ route('play.logout') }}">
                    @csrf
                    <button type="submit">Sign out</button>
                </form>
            </section>
        @endif
    </main>
</body>
</html>
