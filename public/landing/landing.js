/* Gamma Dental Radiology Center - landing page behaviour + three.js scene (three r149, no bundler) */
(function () {
  'use strict';
  var root = document.documentElement;
  root.classList.add('ready');
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var clamp = function (v, a, b) { return v < a ? a : v > b ? b : v; };
  var smooth = function (a, b, v) { var t = clamp((v - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };

  /* ------------------------------------------------------------------ UI */
  var nav = $('#nav'), menu = $('#menu'), burger = $('#burger');
  if (burger) {
    burger.addEventListener('click', function () {
      var o = menu.classList.toggle('open');
      burger.setAttribute('aria-expanded', o ? 'true' : 'false');
    });
    $$('a', menu).forEach(function (a) {
      a.addEventListener('click', function () { menu.classList.remove('open'); burger.setAttribute('aria-expanded', 'false'); });
    });
  }
  var dd = $('#dd');
  if (dd) {
    var ddb = $('.dd__btn', dd);
    ddb.addEventListener('click', function (e) {
      e.stopPropagation();
      var o = dd.classList.toggle('open');
      ddb.setAttribute('aria-expanded', o ? 'true' : 'false');
    });
    document.addEventListener('click', function () { dd.classList.remove('open'); ddb.setAttribute('aria-expanded', 'false'); });
  }

  // reveal on scroll
  var revs = $$('.reveal');
  function showRev(el) {
    el.classList.add('in');
    setTimeout(function () { el.classList.add('done'); }, 1300);
  }
  if ('IntersectionObserver' in window && !reduce) {
    var rio = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { showRev(e.target); rio.unobserve(e.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    revs.forEach(function (el) { rio.observe(el); });
  } else { revs.forEach(function (el) { el.classList.add('in', 'done'); }); }

  // 3D tilt cards
  if (!reduce && window.matchMedia && matchMedia('(hover: hover)').matches) {
    $$('[data-tilt]').forEach(function (el) {
      var layers = el.classList.contains('layers');
      var tgt = layers ? el.parentElement : el, max = layers ? 18 : 9;
      tgt.addEventListener('pointermove', function (e) {
        var r = tgt.getBoundingClientRect();
        var x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
        el.style.setProperty('--rx', ((0.5 - y) * max).toFixed(2) + 'deg');
        el.style.setProperty('--ry', ((x - 0.5) * max * (layers ? -1 : 1)).toFixed(2) + 'deg');
        el.style.setProperty('--mx', (x * 100).toFixed(1) + '%');
        el.style.setProperty('--my', (y * 100).toFixed(1) + '%');
      });
      tgt.addEventListener('pointerleave', function () {
        el.style.setProperty('--rx', '0deg'); el.style.setProperty('--ry', '0deg');
      });
    });
  }

  // FAQ accordion
  $$('.faq__q').forEach(function (b) {
    b.addEventListener('click', function () {
      var item = b.parentElement, open = !item.classList.contains('open');
      $$('.faq__i.open').forEach(function (o) { o.classList.remove('open'); $('.faq__q', o).setAttribute('aria-expanded', 'false'); });
      if (open) { item.classList.add('open'); b.setAttribute('aria-expanded', 'true'); }
    });
  });

  // animated counters (only facts that are true by definition)
  var counts = $$('[data-count]');
  function runCount(el) {
    var to = +el.getAttribute('data-count'), t0 = performance.now(), d = 1300;
    (function f(t) {
      var p = clamp((t - t0) / d, 0, 1);
      el.textContent = Math.round(to * (1 - Math.pow(1 - p, 3)));
      if (p < 1) requestAnimationFrame(f);
    })(t0);
  }
  if ('IntersectionObserver' in window && !reduce) {
    counts.forEach(function (c) { c.textContent = '0'; });
    var cio = new IntersectionObserver(function (es) {
      es.forEach(function (e) { if (e.isIntersecting) { runCount(e.target); cio.unobserve(e.target); } });
    }, { threshold: 0.6 });
    counts.forEach(function (c) { cio.observe(c); });
  }

  /* ------------------------------------------------- scroll state (shared) */
  var heroEl = $('#hero'), viewEl = $('#viewer'), stepsEl = $('#steps');
  var stepLi = $$('.step', stepsEl), stepLine = $('#stepsLine'), stageLi = $$('#stages li'), meter = $('#meter');
  var S = { heroP: 0, heroVis: 1, viewP: 0, viewVis: 0 };
  var lastStage = -1, queued = false, onFrameHook = null;

  function readScroll() {
    queued = false;
    var vh = window.innerHeight;
    nav.classList.toggle('scrolled', window.scrollY > 10);

    var hr = heroEl.getBoundingClientRect();
    S.heroP = clamp(-hr.top / hr.height, 0, 1);
    S.heroVis = hr.bottom <= 0 ? 0 : 1 - smooth(0.5, 0.95, S.heroP);

    var vr = viewEl.getBoundingClientRect();
    if (reduce) { S.viewP = 0; S.viewVis = 0; }
    else {
      S.viewP = clamp(-vr.top / Math.max(1, vr.height - vh), 0, 1);
      S.viewVis = (vr.top > vh || vr.bottom < 0) ? 0 :
        Math.min(smooth(vh, vh * 0.35, vr.top), smooth(0, vh * 0.5, vr.bottom));
    }
    var st = S.viewP < 0.34 ? 0 : S.viewP < 0.67 ? 1 : 2;
    if (st !== lastStage) { stageLi.forEach(function (li, i) { li.classList.toggle('is-on', i === st); }); lastStage = st; }
    if (meter) meter.style.transform = 'scaleX(' + S.viewP.toFixed(3) + ')';

    var sr = stepsEl.getBoundingClientRect();
    var p = clamp((vh * 0.62 - sr.top) / (sr.height * 0.9), 0, 1);
    if (stepLine) stepLine.parentNode.style.setProperty('--p', p.toFixed(3));
    stepLi.forEach(function (li, i) { li.classList.toggle('lit', p >= i / (stepLi.length - 1) - 0.03); });

    if (onFrameHook) onFrameHook();
  }
  function queue() { if (!queued) { queued = true; requestAnimationFrame(readScroll); } }
  window.addEventListener('scroll', queue, { passive: true });
  window.addEventListener('resize', queue);
  readScroll();

  /* -------------------------------------------------------------- 3D scene */
  function initScene() {
    var T = window.THREE, canvas = $('#stage');
    if (!T || !canvas) { root.classList.add('no-webgl'); return; }

    var small = Math.min(window.innerWidth, window.innerHeight) < 600;
    var lowPower = small || (navigator.deviceMemory && navigator.deviceMemory <= 4) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 4);
    try { var tc = document.createElement('canvas'); if (!(tc.getContext('webgl2') || tc.getContext('webgl'))) throw 0; } catch (e0) { root.classList.add('no-webgl'); return; }
    var renderer;
    try {
      renderer = new T.WebGLRenderer({ canvas: canvas, alpha: true, antialias: !lowPower, powerPreference: 'high-performance' });
    } catch (e) { root.classList.add('no-webgl'); return; }
    if (!renderer.getContext()) { root.classList.add('no-webgl'); return; }
    var maxDpr = lowPower ? 1.5 : 2;
    renderer.setClearColor(0x000000, 0);

    var scene = new T.Scene();
    var camera = new T.PerspectiveCamera(40, 1, 0.1, 100);
    var world = new T.Group();   // positioned / scaled / rotated by scroll state
    scene.add(world);
    var model = new T.Group();   // spins
    world.add(model);

    var NEON = new T.Color(0x5cf2a0), GREEN = new T.Color(0x28b573);
    var uni = { uTime: { value: 0 }, uFill: { value: 0 }, uColor: { value: NEON } };

    var fillMat = new T.ShaderMaterial({
      uniforms: uni, transparent: true, depthWrite: false, side: T.DoubleSide, blending: T.AdditiveBlending,
      vertexShader: 'varying vec3 vN; varying vec3 vV; varying float vY;' +
        'void main(){ vec4 mv = modelViewMatrix*vec4(position,1.0); vN = normalize(normalMatrix*normal); vV = -mv.xyz; vY = (modelMatrix*vec4(position,1.0)).y; gl_Position = projectionMatrix*mv; }',
      fragmentShader: 'uniform float uTime; uniform float uFill; uniform vec3 uColor; varying vec3 vN; varying vec3 vV; varying float vY;' +
        'void main(){ float f = pow(1.0 - abs(dot(normalize(vN), normalize(vV))), 2.2);' +
        ' float scan = smoothstep(0.93, 1.0, sin(vY*7.0 - uTime*1.6));' +
        ' float a = f*0.85 + scan*0.5 + uFill*0.30;' +
        ' gl_FragColor = vec4(uColor*(0.35 + f*1.1 + scan*0.9 + uFill*0.25), a); }'
    });
    var lineMat = new T.LineBasicMaterial({ color: GREEN, transparent: true, opacity: 0.55, blending: T.AdditiveBlending, depthWrite: false });

    // tooth: lathe profile (root tip -> crown), radius ~0.6 max
    var prof = [[0.001, -1.15], [0.1, -1.0], [0.2, -0.62], [0.3, -0.2], [0.42, -0.02], [0.55, 0.12], [0.6, 0.35], [0.55, 0.56], [0.42, 0.68], [0.2, 0.71], [0.001, 0.64]]
      .map(function (p) { return new T.Vector2(p[0], p[1]); });
    var seg = lowPower ? 10 : 16;
    var toothGeo = new T.LatheGeometry(prof, seg);
    var edgeGeo = new T.EdgesGeometry(toothGeo, 12);

    // arch layout
    var widths = [0.5, 0.42, 0.5, 0.52, 0.52, 0.76, 0.7], heights = [1.0, 0.95, 1.18, 0.95, 0.92, 0.85, 0.8], depth = [0.8, 0.8, 1.0, 1.1, 1.1, 1.2, 1.15];
    var A = 2.5, B = 2.2;
    function ellipse(phi) { return { x: A * Math.sin(phi), z: B * Math.cos(phi) }; }
    var table = [], acc = 0, prev = ellipse(0);
    for (var ph = 0; ph <= 1.9; ph += 0.004) {
      var q = ellipse(ph); acc += Math.hypot(q.x - prev.x, q.z - prev.z); prev = q; table.push([acc, ph]);
    }
    function phiAt(s) { for (var i = 0; i < table.length; i++) if (table[i][0] >= s) return table[i][1]; return 1.9; }

    var teeth = [];
    function buildArch(upper) {
      var k = upper ? 1 : 0.93;
      for (var side = -1; side <= 1; side += 2) {
        var s = 0.02;
        for (var i = 0; i < 7; i++) {
          var w = widths[i]; s += w * 0.5;
          var phi = phiAt(s), p = ellipse(phi);
          var px = side * p.x * k, pz = p.z * k - 0.35;
          var tx = side * A * Math.cos(phi), tz = -B * Math.sin(phi);
          var g = new T.Group();
          var sx = w / 1.2 * 1.02;
          g.scale.set(sx, heights[i] * (upper ? -1 : 1) * 0.95, sx * depth[i] * 1.05);
          g.rotation.y = Math.atan2(-tz, tx);
          var base = new T.Vector3(px, upper ? 0.95 : -0.95, pz);
          g.position.copy(base);
          g.add(new T.Mesh(toothGeo, fillMat));
          g.add(new T.LineSegments(edgeGeo, lineMat));
          g.userData.base = base;
          g.userData.dir = new T.Vector3(px, upper ? 1.1 : -1.1, pz - 0.2).normalize();
          g.userData.spin = (Math.random() - 0.5) * 1.2;
          model.add(g); teeth.push(g);
          s += w * 0.5 + 0.015;
        }
      }
    }
    buildArch(true); buildArch(false);

    // CBCT-like point volume around the arches + sparse halo
    var N = lowPower ? 2600 : 7000;
    var pos = new Float32Array(N * 3);
    for (var n = 0; n < N; n++) {
      var x, y, z;
      if (n < N * 0.72) {
        var up = Math.random() < 0.5, side2 = Math.random() < 0.5 ? -1 : 1;
        var pp = ellipse(Math.random() * 1.55), ka = 1 + (Math.random() - 0.5) * 0.5;
        x = side2 * pp.x * ka + (Math.random() - 0.5) * 0.5;
        z = pp.z * ka - 0.35 + (Math.random() - 0.5) * 0.5;
        y = (up ? 1 : -1) * (1.0 + Math.random() * 1.5) + (Math.random() - 0.5) * 0.3;
      } else {
        var u = Math.random() * 6.283, v = Math.acos(2 * Math.random() - 1), rr = 4.6 + Math.random() * 0.5;
        x = rr * Math.sin(v) * Math.cos(u); y = rr * 0.7 * Math.cos(v); z = rr * Math.sin(v) * Math.sin(u);
      }
      pos[n * 3] = x; pos[n * 3 + 1] = y; pos[n * 3 + 2] = z;
    }
    var ptsGeo = new T.BufferGeometry();
    ptsGeo.setAttribute('position', new T.BufferAttribute(pos, 3));
    var ptsMat = new T.PointsMaterial({ color: NEON, size: lowPower ? 0.045 : 0.034, transparent: true, opacity: 0.6, blending: T.AdditiveBlending, depthWrite: false, sizeAttenuation: true });
    var points = new T.Points(ptsGeo, ptsMat);
    model.add(points);

    // scan plane
    var planeMat = new T.ShaderMaterial({
      uniforms: uni, transparent: true, depthWrite: false, side: T.DoubleSide, blending: T.AdditiveBlending,
      vertexShader: 'varying vec2 vUv; void main(){ vUv = uv; gl_Position = projectionMatrix*modelViewMatrix*vec4(position,1.0); }',
      fragmentShader: 'varying vec2 vUv; uniform vec3 uColor;' +
        'void main(){ vec2 c = vUv-0.5; float d = length(c)*2.0; float ring = smoothstep(1.0,0.96,d);' +
        ' vec2 g = abs(fract(vUv*18.0)-0.5); float grid = smoothstep(0.47,0.5,max(g.x,g.y));' +
        ' float edge = smoothstep(0.92,1.0,d)*ring;' +
        ' float a = (grid*0.16 + edge*0.8 + 0.035)*ring*(1.0-d*0.55);' +
        ' gl_FragColor = vec4(uColor, a); }'
    });
    var plane = new T.Mesh(new T.PlaneGeometry(9.6, 9.6), planeMat);
    plane.rotation.x = -Math.PI / 2;
    model.add(plane);

    /* sizing */
    var W = 1, H = 1;
    function resize() {
      W = Math.max(1, window.innerWidth); H = Math.max(1, window.innerHeight);
      renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, maxDpr));
      renderer.setSize(W, H, false);
      camera.aspect = W / H; camera.updateProjectionMatrix();
    }
    resize();
    var rto; window.addEventListener('resize', function () { clearTimeout(rto); rto = setTimeout(function () { resize(); draw(0); }, 120); });

    /* pointer parallax */
    var mx = 0, my = 0;
    if (!reduce) window.addEventListener('pointermove', function (e) {
      mx = (e.clientX / W) * 2 - 1; my = (e.clientY / H) * 2 - 1;
    }, { passive: true });

    /* animated state */
    var cur = { x: 0, y: 0, s: 1, rot: 0, tilt: 0.3, z: 11, ex: 0, fill: 0, ox: 0, oy: 0 };
    var clock = 0, spinAuto = 0;

    function targets() {
      var rtl = root.dir === 'rtl', sg = rtl ? -1 : 1, aspect = W / H, narrow = aspect < 0.95;
      var hero = S.heroVis >= S.viewVis;
      var t = {};
      if (hero) {
        var p = S.heroP;
        t.x = narrow ? 0 : sg * (aspect > 1.4 ? 3.0 : 2.3);
        t.y = narrow ? 2.55 : 0.1;
        t.s = narrow ? 0.45 : (aspect > 1.4 ? 0.8 : 0.68);
        t.rot = -0.5 + p * 2.6;
        t.tilt = 0.62 + p * 0.3;
        t.z = 11 - p * 3;
        t.ex = smooth(0.1, 0.95, p) * 1.0;
        t.fill = 0.15 + p * 0.5;
      } else {
        var v = S.viewP;
        t.x = narrow ? 0 : sg * 2.9;
        t.y = narrow ? 1.9 : 0;
        t.s = narrow ? 0.64 : (aspect > 1.4 ? 0.88 : 0.74);
        t.rot = 0.6 + v * Math.PI * 3.0;
        t.tilt = 0.5 - Math.sin(v * Math.PI) * 0.25;
        t.z = 10.6;
        t.ex = smooth(0.62, 0.8, v) * 1.0;
        t.fill = smooth(0.3, 0.45, v) * 0.9;
      }
      return t;
    }

    function draw(dt) {
      clock += dt; uni.uTime.value = clock;
      var tg = targets(), k = dt === 0 ? 1 : 1 - Math.exp(-dt * 5);
      cur.x += (tg.x - cur.x) * k; cur.y += (tg.y - cur.y) * k; cur.s += (tg.s - cur.s) * k;
      cur.rot += (tg.rot - cur.rot) * k; cur.tilt += (tg.tilt - cur.tilt) * k; cur.z += (tg.z - cur.z) * k;
      cur.ex += (tg.ex - cur.ex) * k; cur.fill += (tg.fill - cur.fill) * k;
      cur.ox += (mx - cur.ox) * k * 0.6; cur.oy += (my - cur.oy) * k * 0.6;
      spinAuto += dt * 0.12;

      world.position.set(cur.x, cur.y, 0);
      world.scale.setScalar(cur.s);
      camera.position.set(cur.ox * -0.5, cur.oy * 0.4, cur.z);
      camera.lookAt(cur.x * 0.35, cur.y * 0.25, 0);
      model.rotation.y = cur.rot + spinAuto + cur.ox * 0.35;
      model.rotation.x = cur.tilt + cur.oy * 0.12;
      uni.uFill.value = cur.fill;

      var e = cur.ex;
      for (var i = 0; i < teeth.length; i++) {
        var g = teeth[i], d = g.userData;
        g.position.set(d.base.x + d.dir.x * e * 1.4, d.base.y + d.dir.y * e * 1.3, d.base.z + d.dir.z * e * 1.4);
        g.rotation.z = d.spin * e * 0.4;
      }
      points.rotation.y = -clock * 0.03;
      ptsMat.opacity = 0.35 + cur.fill * 0.3 + (1 - Math.min(1, e)) * 0.15;
      plane.position.y = (S.heroVis >= S.viewVis)
        ? Math.sin(clock * 0.7) * 2.2
        : (0.5 - S.viewP * 6 % 1) * 4.6;
      renderer.render(scene, camera);
    }

    /* loop control: only animate when canvas is visible and tab is shown */
    var running = false, last = 0, vis = 0;
    function tick(t) {
      var dt = Math.min(0.05, (t - last) / 1000); last = t;
      vis = Math.max(S.heroVis, S.viewVis);
      canvas.style.opacity = vis.toFixed(3);
      if (document.hidden || vis < 0.01) { running = false; return; }
      draw(dt);
      requestAnimationFrame(tick);
    }
    function ensure() {
      vis = Math.max(S.heroVis, S.viewVis);
      canvas.style.opacity = vis.toFixed(3);
      if (reduce) { if (vis > 0.01) draw(0); return; }
      if (!running && !document.hidden && vis >= 0.01) { running = true; last = performance.now(); requestAnimationFrame(tick); }
    }
    onFrameHook = ensure;
    document.addEventListener('visibilitychange', ensure);
    window.addEventListener('gamma:lang', function () { if (reduce) draw(0); });
    canvas.addEventListener('webglcontextlost', function (e) { e.preventDefault(); running = false; });
    canvas.addEventListener('webglcontextrestored', ensure);

    if (reduce) cur.ex = 0;
    draw(0);
    ensure();
  }

  // lazy init after first paint / when idle
  function boot() {
    var go = function () { try { initScene(); } catch (e) { root.classList.add('no-webgl'); if (window.console) console.warn('Scene disabled:', e); } };
    if ('requestIdleCallback' in window) requestIdleCallback(go, { timeout: 1200 }); else setTimeout(go, 200);
  }
  if (document.readyState === 'complete') requestAnimationFrame(boot);
  else window.addEventListener('load', function () { requestAnimationFrame(boot); });
})();
