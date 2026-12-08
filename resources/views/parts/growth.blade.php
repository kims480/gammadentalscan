{{-- Offers, services with prices and ratings entered under Admin > Content & growth. Empty = nothing shown. --}}
@php
    try {
        $gOffers = \App\Models\Offer::current()->where('on_website', true)->where('audience', 'all')->orderBy('ends_on')->limit(6)->get();
        $gServices = \App\Models\Services::where('on_website', true)->where('available', true)->orderBy('sort')->orderBy('name')->limit(40)->get();
        $gCurrency = \App\Models\AppSetting::read('currency', 'EGP');
        $gRatings = \App\Models\Rating::where('published', true)->whereNotNull('comment')->orderByDesc('id')->limit(3)->get();
        $gCount = \App\Models\Rating::count();
        $gAverage = $gCount ? round((float) \App\Models\Rating::avg('stars'), 1) : 0;
    } catch (\Throwable $e) {
        $gOffers = $gServices = $gRatings = collect();
        $gCount = $gAverage = 0;
    }
@endphp

@if ($gOffers->count() || $gServices->count() || $gRatings->count())
<style>
    .g-ar { display: none; }
    html[lang="ar"] .g-ar { display: inline; }
    html[lang="ar"] .g-en.g-has-ar { display: none; }
    .g-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; }
    .g-offer { background: linear-gradient(135deg, #14281e, #1e6b3c); color: #fff; border-radius: 18px; padding: 22px; }
    .g-offer h3 { margin: 8px 0; color: #fff; }
    .g-offer p { color: #d7e9dd; margin: 0 0 10px; }
    .g-off { display: inline-block; background: #ffd54f; color: #1e1e1e; font-weight: 800; border-radius: 999px; padding: 3px 12px; }
    .g-until { font-size: 13px; opacity: .8; }
    .g-prices { list-style: none; margin: 28px 0 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
    .g-prices li { display: flex; gap: 14px; justify-content: space-between; align-items: baseline; background: #fff; color: #16331f; border-radius: 14px; padding: 14px 18px; box-shadow: 0 6px 18px rgba(20, 50, 35, .08); }
    .g-prices small { display: block; color: #62776a; }
    .g-price { white-space: nowrap; font-weight: 800; color: #1e6b3c; }
    .g-stars { color: #f5a623; letter-spacing: 2px; font-size: 18px; }
    .g-quote { background: #fff; color: #16331f; border-radius: 16px; padding: 20px; box-shadow: 0 6px 18px rgba(20, 50, 35, .08); }
</style>

@if ($gOffers->count())
<section class="sec sec--light" id="offers">
    <div class="wrap">
        <header class="sec__head"><h2><span class="g-en g-has-ar">Current offers</span><span class="g-ar">العروض الحالية</span></h2></header>
        <div class="g-grid">
            @foreach ($gOffers as $o)
                <article class="g-offer">
                    @if ($o->discount)<span class="g-off" dir="ltr">-{{ $o->discount }}%</span>@endif
                    <h3><span class="g-en {{ $o->title_ar ? 'g-has-ar' : '' }}">{{ $o->title }}</span>@if ($o->title_ar)<span class="g-ar">{{ $o->title_ar }}</span>@endif</h3>
                    <p><span class="g-en {{ $o->description_ar ? 'g-has-ar' : '' }}">{{ $o->description }}</span>@if ($o->description_ar)<span class="g-ar">{{ $o->description_ar }}</span>@endif</p>
                    <span class="g-until" dir="ltr">{{ $o->starts_on->format('d M') }} - {{ $o->ends_on->format('d M Y') }}</span>
                </article>
            @endforeach
        </div>
    </div>
</section>
@endif

@if ($gServices->count())
<section class="sec sec--mint" id="prices">
    <div class="wrap">
        <header class="sec__head"><h2><span class="g-en g-has-ar">Our services</span><span class="g-ar">خدماتنا</span></h2></header>
        <ul class="g-prices">
            @foreach ($gServices as $s)
                <li>
                    <span>
                        <b><span class="g-en {{ $s->name_ar ? 'g-has-ar' : '' }}">{{ $s->name }}</span>@if ($s->name_ar)<span class="g-ar">{{ $s->name_ar }}</span>@endif</b>
                        @if ($s->description || $s->description_ar)
                            <small><span class="g-en {{ $s->description_ar ? 'g-has-ar' : '' }}">{{ $s->description }}</span>@if ($s->description_ar)<span class="g-ar">{{ $s->description_ar }}</span>@endif</small>
                        @endif
                    </span>
                    @if ($s->show_price && $s->price !== null)
                        <span class="g-price" dir="ltr">{{ rtrim(rtrim(number_format($s->price, 3), '0'), '.') }} {{ $gCurrency }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</section>
@endif

@if ($gRatings->count())
<section class="sec sec--light" id="ratings">
    <div class="wrap">
        <header class="sec__head">
            <h2><span class="g-en g-has-ar">What people say</span><span class="g-ar">آراء المتعاملين</span></h2>
            <p><span class="g-stars">{{ str_repeat('★', (int) round($gAverage)) }}</span> <b dir="ltr">{{ $gAverage }} / 5</b></p>
        </header>
        <div class="g-grid">
            @foreach ($gRatings as $r)
                <blockquote class="g-quote">
                    <span class="g-stars">{{ str_repeat('★', $r->stars) }}</span>
                    <p>{{ $r->comment }}</p>
                    <small>{{ $r->source === 'doctor' ? 'Dentist' : 'Patient' }}</small>
                </blockquote>
            @endforeach
        </div>
    </div>
</section>
@endif
@endif
