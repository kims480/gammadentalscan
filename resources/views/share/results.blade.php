<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Scan results {{ $rqNum }} - Gamma Dental Scan</title>
    <style>
        body { margin: 0; background: #f4f7f5; color: #16331f; font: 15px/1.5 system-ui, "Segoe UI", Arial, sans-serif; }
        header { background: #14281e; color: #fff; padding: 18px 16px; text-align: center; }
        header img { height: 44px; }
        main { max-width: 640px; margin: 24px auto; padding: 0 16px; }
        .file { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; background: #fff; border: 1px solid #e0e9e3; border-radius: 12px; padding: 12px 14px; margin-bottom: 10px; }
        .name { flex: 1 1 200px; font-weight: 600; word-break: break-word; }
        a.btn { text-decoration: none; padding: 7px 16px; border-radius: 8px; background: #1e6b3c; color: #fff; font-weight: 600; font-size: 14px; }
        a.btn.alt { background: #e8f3ec; color: #1e6b3c; }
        p.note { color: #62776a; font-size: 13px; }
    </style>
</head>
<body>
    <header><img src="{{ asset('landing/logo-light.svg') }}" alt="Gamma Dental Scan"></header>
    <main>
        <h2>Scan results <small>{{ $rqNum }}@if ($patientName) &middot; <bdi>{{ $patientName }}</bdi>@endif</small></h2>
        @forelse ($files as $file)
            <div class="file">
                <span class="name">{{ $file->file_name }}</span>
                @if ($file->view_link)
                    <a class="btn" href="{{ $file->view_link }}" target="_blank" rel="noopener noreferrer">Open</a>
                    <a class="btn alt" href="{{ $file->download_link }}" rel="noopener noreferrer">Download</a>
                @else
                    <span>Not available right now</span>
                @endif
            </div>
        @empty
            <p>These files are no longer available.</p>
        @endforelse
        <form class="file" method="post" action="{{ $rateUrl }}" style="display:block">
            <b>{{ $thanks ? 'Thank you for your rating!' : 'How was our service?' }}</b>
            <div style="margin:8px 0">
                @for ($i = 1; $i <= 5; $i++)
                    <label style="margin-right:10px"><input type="radio" name="stars" value="{{ $i }}" required {{ optional($rating)->stars === $i ? 'checked' : '' }}> {{ $i }} ★</label>
                @endfor
            </div>
            <textarea name="comment" maxlength="500" rows="2" style="width:100%;box-sizing:border-box" placeholder="Comment (optional)">{{ optional($rating)->comment }}</textarea>
            <button type="submit" class="btn" style="border:0;margin-top:8px;cursor:pointer;background:#1e6b3c;color:#fff;padding:7px 16px;border-radius:8px">Send rating</button>
        </form>
        <p class="note">This private link expires automatically. Please do not forward it to people who should not see these files.</p>
    </main>
</body>
</html>
