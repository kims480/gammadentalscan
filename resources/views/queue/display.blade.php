<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="5">
    <meta name="robots" content="noindex, nofollow">
    <title>Queue - Gamma Dental Scan</title>
    <style>
        body { margin: 0; min-height: 100vh; background: #14281e; color: #fff; font-family: system-ui, "Segoe UI", Arial, sans-serif; display: flex; flex-direction: column; }
        header { display: flex; justify-content: space-between; align-items: center; padding: 2vh 3vw; }
        header img { height: 8vh; }
        main { flex: 1; display: grid; grid-template-columns: 2fr 1fr; gap: 3vw; padding: 0 3vw 3vh; }
        h2 { margin: 0 0 2vh; color: #8fd3a6; font-size: 3.2vh; }
        .now { display: grid; gap: 2vh; }
        .call { background: #fff; color: #14281e; border-radius: 2vh; padding: 2vh 3vw; display: flex; justify-content: space-between; align-items: center; }
        .call b { font-size: 11vh; line-height: 1; }
        .call span { font-size: 4vh; color: #1e6b3c; }
        .call:first-child { background: #ffd54f; }
        ul { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 1.5vh; }
        li { background: rgba(255, 255, 255, .1); border-radius: 1.4vh; padding: 1.6vh; text-align: center; font-size: 4.4vh; font-weight: 700; }
    </style>
</head>
<body>
    <header><img src="{{ asset('landing/logo-light.svg') }}" alt="Gamma Dental Scan"><b style="font-size:4vh">{{ now(config('app.clinic_timezone'))->format('H:i') }}</b></header>
    <main>
        <section>
            <h2>@if(!empty($branch)){{ $branch->name }} &middot; {{ $branch->name_ar }} &mdash; @endif Now serving &middot; الآن</h2>
            <div class="now">
                @forelse ($current as $t)
                    <div class="call"><b>{{ $t->code }}</b><span>{{ $t->room }}</span></div>
                @empty
                    <p style="font-size:3.5vh">Please wait to be called.</p>
                @endforelse
            </div>
        </section>
        <section>
            <h2>Next &middot; التالي</h2>
            <ul>
                @foreach ($waiting as $t)
                    <li>{{ $t->code }}</li>
                @endforeach
            </ul>
        </section>
    </main>
</body>
</html>
