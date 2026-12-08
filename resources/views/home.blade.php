@extends('layouts.landing')

@push('head')
    @include('parts.seo-jsonld')
@endpush

@section('content')
    {{-- SVG icon sprite --}}
    <svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
        <defs>
            <symbol id="i-2d" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 15c1.5-4.5 8.5-4.5 10 0M9 11.5h.01M15 11.5h.01"/></symbol>
            <symbol id="i-3d" viewBox="0 0 24 24"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/></symbol>
            <symbol id="i-print" viewBox="0 0 24 24"><path d="M4 20h16M6 20v-3h12v3M12 17V9M8 9h8M7 5h10"/></symbol>
            <symbol id="i-implant" viewBox="0 0 24 24"><path d="M12 2v4M7 6h10M8 9.5h8M9 13h6M10 16.5h4M12 17v5"/></symbol>
            <symbol id="i-tmj" viewBox="0 0 24 24"><path d="M3 7c4 0 6 2 6 6s2 6 8 6"/><circle cx="17" cy="8" r="3"/></symbol>
            <symbol id="i-cam" viewBox="0 0 24 24"><path d="M3 8h4l2-3h6l2 3h4v11H3z"/><circle cx="12" cy="13" r="3.5"/></symbol>
            <symbol id="i-check" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></symbol>
            <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
            <symbol id="i-down" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></symbol>
            <symbol id="i-cloud" viewBox="0 0 24 24"><path d="M7 18a4 4 0 010-8 5.5 5.5 0 0110.6 1.2A3.4 3.4 0 0117 18z"/></symbol>
            <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
            <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 5-3 8-7 10-4-2-7-5-7-10V6z"/><path d="M9 12l2.2 2.2L15.5 10"/></symbol>
            <symbol id="i-users" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.5 2.7-6 6-6s6 2.5 6 6M16 5.2a3.2 3.2 0 010 5.6M18 14.4c2 .8 3.3 2.8 3.3 5.6"/></symbol>
        </defs>
    </svg>

    <header class="nav" id="nav">
        <div class="wrap nav__in">
            <a class="brand" href="{{ url('/') }}" aria-label="Gamma Dental Radiology Center">
                <img src="/landing/logo-light.svg" width="140" height="50" alt="Gamma Dental Radiology Center">
            </a>

            <nav class="nav__links" id="menu" aria-label="Primary">
                <a href="#about" data-i18n="nav.about">About</a>
                <a href="#services" data-i18n="nav.services">Services</a>
                <a href="#viewer" data-i18n="nav.viewer">3D Viewer</a>
                <a href="#how" data-i18n="nav.how">How it works</a>
                <a href="#faq" data-i18n="nav.faq">FAQ</a>
                @guest
                    <div class="nav__auth nav__auth--mobile is-guest">
                        <a class="btn btn--ghost" href="{{ url('/dashboard/signin') }}" data-i18n="nav.login">Login</a>
                        <a class="btn btn--primary" href="{{ url('/dashboard/register') }}" data-i18n="nav.register">Register</a>
                    </div>
                @endguest
            </nav>

            <div class="nav__tools">
                <button class="lang" id="lang" type="button" aria-label="Switch language / تغيير اللغة">
                    <span class="lang__en">العربية</span><span class="lang__ar">English</span>
                </button>

                <div class="nav__auth nav__auth--desktop @guest is-guest @endguest">
                    @auth
                        <div class="dd" id="dd">
                            <button class="btn btn--ghost dd__btn" type="button" aria-haspopup="true" aria-expanded="false">
                                <span class="dd__name">{{ Auth::user()->name }}</span>
                                <svg class="ic" width="14" height="14"><use href="#i-down"/></svg>
                            </button>
                            <div class="dd__menu" role="menu">
                                <a href="{{ url('/dashboard') }}" role="menuitem" data-i18n="nav.dashboard">Dashboard</a>
                                <a href="{{ route('logout') }}" role="menuitem" data-i18n="nav.logout"
                                    onclick="event.preventDefault();document.getElementById('logout-form').submit();">Logout</a>
                                <form id="logout-form" action="{{ route('logout') }}" method="POST" hidden>@csrf</form>
                            </div>
                        </div>
                    @else
                        <a class="btn btn--ghost" href="{{ url('/dashboard/signin') }}" data-i18n="nav.login">Login</a>
                        <a class="btn btn--primary" href="{{ url('/dashboard/register') }}" data-i18n="nav.register">Register</a>
                    @endauth
                </div>

                <button class="burger" id="burger" type="button" aria-label="Menu" aria-expanded="false" aria-controls="menu">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>
    </header>

    <canvas id="stage" aria-hidden="true"></canvas>

    <main id="main">
        {{-- HERO --}}
        <section class="hero" id="hero">
            <div class="hero__bg" aria-hidden="true"></div>
            <div class="wrap hero__in">
                <div class="hero__copy">
                    <p class="eyebrow reveal" data-i18n="hero.eyebrow">Dental &amp; Maxillofacial Radiology</p>
                    <h1 class="reveal" data-d="1">
                        <span data-i18n="hero.title1">See every detail.</span>
                        <span class="grad" data-i18n="hero.title2">Plan with confidence.</span>
                    </h1>
                    <p class="lead reveal" data-d="2" data-i18n="hero.lead">Gamma Dental Radiology Center delivers precise 2D and 3D CBCT imaging for dentists in Egypt and the Middle East. Request a scan online and receive your results the same way.</p>
                    <div class="cta reveal" data-d="3">
                        <a class="btn btn--primary btn--lg" href="{{ url('/dashboard') }}">
                            <span data-i18n="cta.request">Request a scan</span>
                            <svg class="ic flip" width="18" height="18"><use href="#i-arrow"/></svg>
                        </a>
                        <a class="btn btn--ghost btn--lg"
                            href="{{ auth()->check() ? url('/dashboard') : url('/dashboard/signin') }}"
                            data-i18n="cta.doctor">Doctor login</a>
                    </div>
                    <ul class="chips reveal" data-d="4">
                        <li data-i18n="chip.2d">2D Imaging</li>
                        <li data-i18n="chip.3d">3D CBCT</li>
                        <li data-i18n="chip.print">3D Printing</li>
                        <li data-i18n="chip.portal">Online Portal</li>
                    </ul>
                </div>
            </div>
            <a class="scroll-hint" href="#about" aria-label="Scroll">
                <span class="scroll-hint__mouse"><i></i></span>
                <span data-i18n="hero.scroll">Scroll to explore</span>
            </a>
        </section>

        {{-- ABOUT --}}
        <section class="sec sec--light" id="about">
            <div class="wrap about">
                <div class="about__copy">
                    <p class="eyebrow eyebrow--dark reveal" data-i18n="about.eyebrow">About the centre</p>
                    <h2 class="reveal" data-d="1" data-i18n="about.title">Radiology built around the dentist's workflow</h2>
                    <p class="reveal" data-d="2" data-i18n="about.p1">We are a specialised dental and maxillofacial radiology centre. Our focus is simple: deliver the most accurate scans, in a format that is ready for diagnosis and treatment planning.</p>
                    <p class="reveal" data-d="3" data-i18n="about.p2">From a single panoramic image to a full 3D volume for implant planning, every request goes through our online portal, so your team always knows where a case stands.</p>
                    <ul class="ticks reveal" data-d="4">
                        <li><svg class="ic" width="20" height="20"><use href="#i-check"/></svg><span data-i18n="about.t1">Clear, diagnosis-ready imaging</span></li>
                        <li><svg class="ic" width="20" height="20"><use href="#i-check"/></svg><span data-i18n="about.t2">Requests and results handled online</span></li>
                        <li><svg class="ic" width="20" height="20"><use href="#i-check"/></svg><span data-i18n="about.t3">Soft copy, cloud link or hard copy</span></li>
                    </ul>
                </div>

                <div class="about__art reveal" data-d="2" aria-hidden="true">
                    <div class="layers" data-tilt>
                        <div class="layers__plane l1"><span>2D</span></div>
                        <div class="layers__plane l2"><span>CBCT</span></div>
                        <div class="layers__plane l3"><span>3D</span></div>
                        <div class="layers__beam"></div>
                    </div>
                </div>
            </div>
        </section>

        {{-- SERVICES --}}
        <section class="sec sec--mint" id="services">
            <div class="wrap">
                <header class="sec__head">
                    <p class="eyebrow eyebrow--dark reveal" data-i18n="svc.eyebrow">What we do</p>
                    <h2 class="reveal" data-d="1" data-i18n="svc.title">Imaging services for every clinical need</h2>
                    <p class="reveal" data-d="2" data-i18n="svc.lead">Choose the scan that matches your case: impaction, endodontic and orthodontic treatment, implants, lesions and joint evaluation.</p>
                </header>

                <div class="grid">
                    <article class="card reveal" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-2d"/></svg></span>
                        <h3 data-i18n="svc.1.t">2D Digital Imaging</h3>
                        <p data-i18n="svc.1.d">Digital panoramic, lateral and PA cephalometric views, cephalometric analysis, Water's (sinus) view and hand-wrist.</p>
                    </article>
                    <article class="card reveal" data-d="1" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-3d"/></svg></span>
                        <h3 data-i18n="svc.2.t">3D CBCT Imaging</h3>
                        <p data-i18n="svc.2.d">Cone-beam volumes for impaction, endodontic and treatment assessment, lesion evaluation and orthodontics.</p>
                    </article>
                    <article class="card reveal" data-d="2" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-print"/></svg></span>
                        <h3 data-i18n="svc.3.t">3D Printing</h3>
                        <p data-i18n="svc.3.d">Physical models and surgical guides printed from your patient's scan data.</p>
                    </article>
                    <article class="card reveal" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-implant"/></svg></span>
                        <h3 data-i18n="svc.4.t">Guided Surgery &amp; Implants</h3>
                        <p data-i18n="svc.4.d">Planning support for implant placement and guided surgical procedures.</p>
                    </article>
                    <article class="card reveal" data-d="1" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-tmj"/></svg></span>
                        <h3 data-i18n="svc.5.t">TMJ Imaging</h3>
                        <p data-i18n="svc.5.d">Dedicated temporomandibular joint views to support diagnosis of jaw-joint conditions.</p>
                    </article>
                    <article class="card reveal" data-d="2" data-tilt>
                        <span class="card__ic"><svg class="ic" width="28" height="28"><use href="#i-cam"/></svg></span>
                        <h3 data-i18n="svc.6.t">Clinical Photography</h3>
                        <p data-i18n="svc.6.d">Standardised extra-oral and intra-oral photographs for records and case planning.</p>
                    </article>
                </div>
            </div>
        </section>

        @include('parts.growth')

        {{-- SCAN VIEWER (sticky, scroll-driven 3D) --}}
        <section class="viewer" id="viewer">
            <div class="viewer__pin">
                <div class="wrap viewer__in">
                    <div class="viewer__copy">
                        <p class="eyebrow" data-i18n="view.eyebrow">Scan viewer</p>
                        <h2 data-i18n="view.title">Scroll to rotate the scan</h2>
                        <ol class="stages" id="stages">
                            <li class="is-on"><b>01</b><span><strong data-i18n="view.s1.t">Capture</strong><em data-i18n="view.s1.d">A cone-beam volume is acquired in a single rotation.</em></span></li>
                            <li><b>02</b><span><strong data-i18n="view.s2.t">Reconstruct</strong><em data-i18n="view.s2.d">Slices become a solid 3D model of teeth and bone.</em></span></li>
                            <li><b>03</b><span><strong data-i18n="view.s3.t">Analyse &amp; plan</strong><em data-i18n="view.s3.d">Separate each structure to plan implants, guides and treatment.</em></span></li>
                        </ol>
                        <div class="meter" aria-hidden="true"><i id="meter"></i></div>
                    </div>
                </div>
                <p class="viewer__note" data-i18n="view.note">Illustrative model</p>
            </div>
        </section>

        {{-- HOW IT WORKS --}}
        <section class="sec sec--light" id="how">
            <div class="wrap">
                <header class="sec__head">
                    <p class="eyebrow eyebrow--dark reveal" data-i18n="how.eyebrow">How it works</p>
                    <h2 class="reveal" data-d="1" data-i18n="how.title">From request to results in four steps</h2>
                </header>
                <ol class="steps" id="steps">
                    <span class="steps__line" aria-hidden="true"><i id="stepsLine"></i></span>
                    <li class="step reveal">
                        <span class="step__n">1</span>
                        <h3 data-i18n="how.1.t">Register</h3>
                        <p data-i18n="how.1.d">Create your doctor account on the online portal.</p>
                    </li>
                    <li class="step reveal" data-d="1">
                        <span class="step__n">2</span>
                        <h3 data-i18n="how.2.t">Submit a request</h3>
                        <p data-i18n="how.2.d">Enter the patient details, the purpose and the scans you need.</p>
                    </li>
                    <li class="step reveal" data-d="2">
                        <span class="step__n">3</span>
                        <h3 data-i18n="how.3.t">We scan &amp; process</h3>
                        <p data-i18n="how.3.d">Our team performs the imaging and prepares your results.</p>
                    </li>
                    <li class="step reveal" data-d="3">
                        <span class="step__n">4</span>
                        <h3 data-i18n="how.4.t">Receive results</h3>
                        <p data-i18n="how.4.d">Follow the status online and get your results by cloud link, soft copy or hard copy.</p>
                    </li>
                </ol>
            </div>
        </section>

        {{-- TECHNOLOGY / WHY US --}}
        <section class="sec sec--dark" id="tech">
            <div class="wrap">
                <header class="sec__head">
                    <p class="eyebrow reveal" data-i18n="tech.eyebrow">Why Gamma</p>
                    <h2 class="reveal" data-d="1" data-i18n="tech.title">Technology and service you can rely on</h2>
                </header>

                <div class="counters">
                    <div class="counter reveal"><b><span data-count="24">24</span>/7</b><span data-i18n="tech.c1">Online portal access</span></div>
                    <div class="counter reveal" data-d="1"><b><span data-count="3">3</span>D</b><span data-i18n="tech.c2">CBCT volumetric imaging</span></div>
                    <div class="counter reveal" data-d="2"><b><span data-count="2">2</span>D</b><span data-i18n="tech.c3">Digital 2D radiography</span></div>
                    <div class="counter reveal" data-d="3"><b><span data-count="6">6</span></b><span data-i18n="tech.c4">Imaging service lines</span></div>
                </div>

                <div class="feat">
                    <div class="feat__i reveal" data-tilt>
                        <svg class="ic" width="26" height="26"><use href="#i-cloud"/></svg>
                        <h3 data-i18n="tech.f1.t">Results in the cloud</h3>
                        <p data-i18n="tech.f1.d">Access your scans through secure online links, wherever you work.</p>
                    </div>
                    <div class="feat__i reveal" data-d="1" data-tilt>
                        <svg class="ic" width="26" height="26"><use href="#i-clock"/></svg>
                        <h3 data-i18n="tech.f2.t">Live request status</h3>
                        <p data-i18n="tech.f2.d">Track every request from submission to delivery in your dashboard.</p>
                    </div>
                    <div class="feat__i reveal" data-d="2" data-tilt>
                        <svg class="ic" width="26" height="26"><use href="#i-shield"/></svg>
                        <h3 data-i18n="tech.f3.t">Private by design</h3>
                        <p data-i18n="tech.f3.d">Patient data is kept inside your account and handled by our admin team only.</p>
                    </div>
                    <div class="feat__i reveal" data-d="3" data-tilt>
                        <svg class="ic" width="26" height="26"><use href="#i-users"/></svg>
                        <h3 data-i18n="tech.f4.t">Built for dentists</h3>
                        <p data-i18n="tech.f4.d">Scan types and purposes follow the way dental teams actually work.</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- FAQ --}}
        <section class="sec sec--light" id="faq">
            <div class="wrap wrap--narrow">
                <header class="sec__head">
                    <p class="eyebrow eyebrow--dark reveal" data-i18n="faq.eyebrow">FAQ</p>
                    <h2 class="reveal" data-d="1" data-i18n="faq.title">Frequently asked questions</h2>
                </header>
                <div class="faq" id="faqList">
                    <div class="faq__i reveal">
                        <button type="button" class="faq__q" aria-expanded="false"><span data-i18n="faq.1.q">Who can request a scan?</span><i aria-hidden="true"></i></button>
                        <div class="faq__a"><p data-i18n="faq.1.a">Dentists and doctors with a registered account on our online portal.</p></div>
                    </div>
                    <div class="faq__i reveal">
                        <button type="button" class="faq__q" aria-expanded="false"><span data-i18n="faq.2.q">How do I submit a request?</span><i aria-hidden="true"></i></button>
                        <div class="faq__a"><p data-i18n="faq.2.a">Log in to the portal, create a new request, enter the patient data and choose the purpose and the scans you need.</p></div>
                    </div>
                    <div class="faq__i reveal">
                        <button type="button" class="faq__q" aria-expanded="false"><span data-i18n="faq.3.q">Which scans are available?</span><i aria-hidden="true"></i></button>
                        <div class="faq__a"><p data-i18n="faq.3.a">2D imaging (panoramic, cephalometric, Water's view, hand-wrist, TMJ), 3D CBCT, 3D printing and clinical photography.</p></div>
                    </div>
                    <div class="faq__i reveal">
                        <button type="button" class="faq__q" aria-expanded="false"><span data-i18n="faq.4.q">How do I receive the results?</span><i aria-hidden="true"></i></button>
                        <div class="faq__a"><p data-i18n="faq.4.a">Results are delivered online through the portal as a cloud link, and as a soft copy or hard copy when requested.</p></div>
                    </div>
                    <div class="faq__i reveal">
                        <button type="button" class="faq__q" aria-expanded="false"><span data-i18n="faq.5.q">Can I follow the status of my request?</span><i aria-hidden="true"></i></button>
                        <div class="faq__a"><p data-i18n="faq.5.a">Yes. Every request shows its current status in your dashboard until the results are ready.</p></div>
                    </div>
                </div>
            </div>
        </section>

        {{-- CTA --}}
        <section class="cta-band">
            <div class="wrap cta-band__in">
                <div>
                    <h2 data-i18n="band.title">Ready to send your next case?</h2>
                    <p data-i18n="band.lead">Create your doctor account or log in to start a scan request.</p>
                </div>
                <div class="cta">
                    <a class="btn btn--white btn--lg" href="{{ url('/dashboard') }}">
                        <span data-i18n="cta.request">Request a scan</span>
                        <svg class="ic flip" width="18" height="18"><use href="#i-arrow"/></svg>
                    </a>
                    @guest
                        <a class="btn btn--outline btn--lg" href="{{ url('/dashboard/register') }}" data-i18n="nav.register">Register</a>
                    @endguest
                </div>
            </div>
        </section>
    </main>

    <footer class="foot">
        <div class="wrap foot__in">
            <div class="foot__brand">
                <img src="/landing/logo-light.svg" width="140" height="50" alt="Gamma Dental Radiology Center" loading="lazy">
                <p data-i18n="foot.tag">Dental and maxillofacial radiology for dentists in Egypt and the Middle East.</p>
            </div>
            <nav class="foot__nav" aria-label="Footer">
                <a href="#about" data-i18n="nav.about">About</a>
                <a href="#services" data-i18n="nav.services">Services</a>
                <a href="#how" data-i18n="nav.how">How it works</a>
                <a href="#faq" data-i18n="nav.faq">FAQ</a>
                <a href="{{ url('/dashboard/signin') }}" data-i18n="nav.login">Login</a>
            </nav>
        </div>
        <div class="wrap foot__copy"><span dir="ltr">&copy; 2026 Gamma Dental Scan.</span> <span data-i18n="foot.rights">All rights reserved.</span></div>
    </footer>
@endsection
