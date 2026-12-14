/* =========================================================
   Stadium Pass — homepage behaviour (appearance only)
   1. Navbar state          2. Fixtures UI (countdown / filters / tilt / reveal)
   3. Scroll-to-kick-off 3D scene (Three.js + GSAP ScrollTrigger)
   Nothing here touches booking data or sends requests.
   ========================================================= */
(function () {
  'use strict';

  var doc = document, root = doc.documentElement;
  root.classList.add('js-home');

  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var coarse = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
  function $(s, c) { return (c || doc).querySelector(s); }
  function $$(s, c) { return Array.prototype.slice.call((c || doc).querySelectorAll(s)); }
  function clamp(x, a, b) { return Math.min(b, Math.max(a, x)); }
  function lerp(a, b, t) { return a + (b - a) * t; }
  function smooth(a, b, x) { var t = clamp((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); }

  /* ---------------------------------------------------------
     1. Navbar: transparent over the hero, dark once scrolled
     --------------------------------------------------------- */
  var header = $('.site-header');
  function navState() { if (header) header.classList.toggle('is-scrolled', window.scrollY > 40); }
  navState();
  window.addEventListener('scroll', navState, { passive: true });

  /* ---------------------------------------------------------
     2. Fixtures
     --------------------------------------------------------- */
  var cards = $$('.fx-card');

  // --- countdown + badge ---
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  function parseKick(s) {
    var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})$/.exec(s || '');
    return m ? new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5], +m[6]).getTime() : NaN;
  }
  cards.forEach(function (c) { c._kick = parseKick(c.getAttribute('data-kickoff')); });

  function tick() {
    var now = Date.now();
    cards.forEach(function (c) {
      var box = $('[data-countdown]', c), badge = $('[data-badge]', c);
      if (isNaN(c._kick)) { box.style.display = 'none'; return; }
      var d = c._kick - now;
      if (d <= 0) {
        box.innerHTML = '<div class="is-done">Kick-off time</div>';
        return;
      }
      var s = Math.floor(d / 1000), days = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600),
          m = Math.floor(s % 3600 / 60), sec = s % 60;
      box.innerHTML =
        '<div><b>' + pad(days) + '</b><small>Days</small></div>' +
        '<div><b>' + pad(h) + '</b><small>Hrs</small></div>' +
        '<div><b>' + pad(m) + '</b><small>Min</small></div>' +
        '<div><b>' + pad(sec) + '</b><small>Sec</small></div>';
      var soon = d < 48 * 3600 * 1000;
      badge.textContent = soon ? 'Starting soon' : 'Upcoming';
      badge.classList.toggle('is-soon', soon);
    });
  }
  if (cards.length) { tick(); setInterval(tick, 1000); }

  // --- filters (built from the cards already on the page) ---
  var bar = $('[data-filters]');
  if (bar && cards.length) {
    var teamSel = $('[data-filter="team"]', bar), dateSel = $('[data-filter="date"]', bar);
    var teams = {}, dates = {};
    cards.forEach(function (c) {
      teams[c.dataset.home] = 1; teams[c.dataset.away] = 1;
      dates[c.dataset.date] = c.querySelector('.fx-meta span').textContent.trim();
    });
    Object.keys(teams).sort().forEach(function (t) { var o = doc.createElement('option'); o.value = t; o.textContent = t; teamSel.appendChild(o); });
    Object.keys(dates).sort().forEach(function (d) { var o = doc.createElement('option'); o.value = d; o.textContent = dates[d]; dateSel.appendChild(o); });
    // Only worth showing when there is something to choose between.
    bar.hidden = cards.length < 2;

    var countEl = $('[data-count]', bar), noneEl = $('[data-none]');
    var apply = function () {
      var t = teamSel.value, d = dateSel.value, shown = 0, first = true;
      cards.forEach(function (c) {
        var ok = (!t || c.dataset.home === t || c.dataset.away === t) && (!d || c.dataset.date === d);
        c.hidden = !ok; c.style.display = ok ? '' : 'none';
        c.classList.remove('is-featured');
        if (ok) {
          shown++;
          if (first) { c.classList.add('is-featured'); first = false; }
          c.classList.add('is-in');
        }
      });
      countEl.textContent = shown + (shown === 1 ? ' fixture' : ' fixtures');
      if (noneEl) noneEl.hidden = shown !== 0;
    };
    teamSel.addEventListener('change', apply);
    dateSel.addEventListener('change', apply);
    $('[data-filter-reset]', bar).addEventListener('click', function () { teamSel.value = ''; dateSel.value = ''; apply(); });
    apply();
  }

  // --- 3D tilt + cursor glow ---
  if (!reduceMotion && !coarse) {
    cards.forEach(function (c) {
      var raf = 0, ev;
      c.addEventListener('pointermove', function (e) {
        ev = e;
        if (raf) return;
        raf = requestAnimationFrame(function () {
          raf = 0;
          var r = c.getBoundingClientRect(), x = (ev.clientX - r.left) / r.width, y = (ev.clientY - r.top) / r.height;
          c.style.setProperty('--mx', (x * 100).toFixed(1) + '%');
          c.style.setProperty('--my', (y * 100).toFixed(1) + '%');
          c.style.setProperty('--ry', ((x - .5) * 9).toFixed(2) + 'deg');
          c.style.setProperty('--rx', ((.5 - y) * 7).toFixed(2) + 'deg');
        });
      });
      c.addEventListener('pointerleave', function () { c.style.setProperty('--rx', '0deg'); c.style.setProperty('--ry', '0deg'); });
    });
  }

  // --- reveal as they enter the viewport ---
  var revealEls = $$('[data-reveal], .fx-card');
  if ('IntersectionObserver' in window) {
    var idx = 0;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        var el = en.target;
        el.style.transitionDelay = (idx++ % 3) * 90 + 'ms';
        el.classList.add('is-in');
        setTimeout(function () { el.style.transitionDelay = ''; el.classList.add('is-live'); idx = 0; }, 1100);
        io.unobserve(el);
      });
    }, { threshold: .12, rootMargin: '0px 0px -6% 0px' });
    revealEls.forEach(function (el) { io.observe(el); });
  } else {
    revealEls.forEach(function (el) { el.classList.add('is-in'); });
  }

  // --- CTA: glide down through the kick-off ---
  $$('[data-scroll-to]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var t = $(a.getAttribute('data-scroll-to'));
      if (!t) return;
      e.preventDefault();
      window.scrollTo({ top: t.getBoundingClientRect().top + window.scrollY, behavior: reduceMotion ? 'auto' : 'smooth' });
    });
  });

  /* ---------------------------------------------------------
     3. Hero: Cinematic 3D Architectural Stadium & Champions Showcase
     --------------------------------------------------------- */
  var hero = $('[data-hero]');
  if (!hero) return;
  if (root.classList.contains('video-hero')) return;

  function fallback(why) {
    root.classList.add('no-3d', 'no-scrub');
    if (window.console && why) console.info('[hero] static fallback:', why);
  }

  function webglOK() {
    try {
      var c = doc.createElement('canvas');
      return !!(window.WebGLRenderingContext && (c.getContext('webgl') || c.getContext('experimental-webgl')));
    } catch (e) { return false; }
  }

  function boot() {
    if (!window.THREE || !webglOK()) { fallback('WebGL/Three unavailable'); return; }
    try { initScene(); } catch (err) { fallback(err); }
  }
  if (doc.readyState === 'complete') boot(); else window.addEventListener('load', boot);

  function initScene() {
    var THREE = window.THREE;
    var canvas = $('#stage');
    var stage = $('.hero-stage', hero);
    var copy = $('[data-hero-copy]'), cue = $('[data-scroll-cue]');
    var flash = $('.hero-flash'), fade = $('.hero-fade'), speedFx = $('.hero-speed');
    var small = Math.min(window.innerWidth, window.innerHeight) < 700 || (navigator.deviceMemory && navigator.deviceMemory < 4);
    var scrubbing = !reduceMotion;
    if (!scrubbing) root.classList.add('no-scrub');

    var renderer = new THREE.WebGLRenderer({ canvas: canvas, antialias: !small, alpha: false, powerPreference: 'high-performance' });
    var maxDPR = small ? 1.25 : 1.75;
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, maxDPR));
    if ('sRGBEncoding' in THREE) renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.12;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.setClearColor(0x03070b, 1);

    var scene = new THREE.Scene();
    scene.fog = new THREE.FogExp2(0x040b0e, 0.0145);
    var camera = new THREE.PerspectiveCamera(46, 1, 0.1, 300);

    var disposables = [];
    function track(o) { disposables.push(o); return o; }
    function canvasTex(w, h, draw, repeat) {
      var c = doc.createElement('canvas'); c.width = w; c.height = h;
      draw(c.getContext('2d'), w, h);
      var t = track(new THREE.CanvasTexture(c));
      if ('sRGBEncoding' in THREE) t.encoding = THREE.sRGBEncoding;
      t.anisotropy = 4;
      if (repeat) { t.wrapS = t.wrapT = THREE.RepeatWrapping; t.repeat.set(repeat[0], repeat[1]); }
      return t;
    }
    var glow = canvasTex(128, 128, function (g, w, h) {
      var gr = g.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, w / 2);
      gr.addColorStop(0, 'rgba(255,255,255,1)');
      gr.addColorStop(0.28, 'rgba(255,255,255,.55)');
      gr.addColorStop(1, 'rgba(255,255,255,0)');
      g.fillStyle = gr; g.fillRect(0, 0, w, h);
    });

    /* ----- 1. High-Contrast Illuminated Stadium Pitch + 3D Goals ----- */
    var PW = 64, PL = 96;
    var pitchTex = canvasTex(1024, 1536, function (g, w, h) {
      var stripes = 18, sh = h / stripes;
      for (var i = 0; i < stripes; i++) {
        g.fillStyle = i % 2 ? '#0e4d2e' : '#13613b';
        g.fillRect(0, i * sh, w, sh + 1);
      }
      for (var n = 0; n < 7000; n++) {
        g.fillStyle = 'rgba(' + (Math.random() < .5 ? '0,0,0' : '160,255,210') + ',' + (Math.random() * .04).toFixed(3) + ')';
        g.fillRect(Math.random() * w, Math.random() * h, 2 + Math.random() * 4, 2 + Math.random() * 4);
      }
      var sx = w / PW, sz = h / PL, cx = w / 2, cy = h / 2;
      g.strokeStyle = 'rgba(232,255,244,.9)'; g.lineWidth = 5;
      g.strokeRect(cx - 28 * sx, cy - 44 * sz, 56 * sx, 88 * sz);
      g.beginPath(); g.moveTo(cx - 28 * sx, cy); g.lineTo(cx + 28 * sx, cy); g.stroke();
      g.beginPath(); g.ellipse(cx, cy, 8.8 * sx, 8.8 * sz, 0, 0, Math.PI * 2); g.stroke();
      g.fillStyle = '#00f5d4';
      g.beginPath(); g.ellipse(cx, cy, .42 * sx, .42 * sz, 0, 0, Math.PI * 2); g.fill();
      [-1, 1].forEach(function (d) {
        g.strokeRect(cx - 17 * sx, d < 0 ? cy - 44 * sz : cy + 44 * sz - 14 * sz, 34 * sx, 14 * sz);
        g.strokeRect(cx - 8.5 * sx, d < 0 ? cy - 44 * sz : cy + 44 * sz - 5.5 * sz, 17 * sx, 5.5 * sz);
      });
    });
    var pitch = new THREE.Mesh(
      track(new THREE.PlaneGeometry(PW, PL)),
      track(new THREE.MeshStandardMaterial({ map: pitchTex, roughness: .85, metalness: .05 }))
    );
    pitch.rotation.x = -Math.PI / 2; pitch.receiveShadow = true; scene.add(pitch);

    // 3D Glowing Goals at North & South ends
    var postMat = track(new THREE.MeshStandardMaterial({ color: 0xf8fafc, emissive: 0x00f5d4, emissiveIntensity: 0.25, metalness: 0.6, roughness: 0.25 }));
    var netMat = track(new THREE.MeshBasicMaterial({ color: 0x94f7de, wireframe: true, transparent: true, opacity: 0.35 }));
    [-1, 1].forEach(function (sign) {
      var gz = sign * 44.2;
      var goalGroup = new THREE.Group();
      var bar = new THREE.Mesh(track(new THREE.CylinderGeometry(0.11, 0.11, 7.6, 12)), postMat);
      bar.rotation.z = Math.PI / 2; bar.position.set(0, 2.5, gz); goalGroup.add(bar);
      [-3.8, 3.8].forEach(function (px) {
        var post = new THREE.Mesh(track(new THREE.CylinderGeometry(0.11, 0.11, 2.5, 12)), postMat);
        post.position.set(px, 1.25, gz); goalGroup.add(post);
      });
      var net = new THREE.Mesh(track(new THREE.BoxGeometry(7.5, 2.45, 1.8, 10, 4, 3)), netMat);
      net.position.set(0, 1.25, gz + sign * 0.95); goalGroup.add(net);
      scene.add(goalGroup);
    });

    /* ----- 2. Architectural 3-Tier 3D Stadium Bowl + Cantilevered Roof + LED Ribbon ----- */
    var SX = 1.0, SZ = 1.38;
    // Perimeter LED Sponsor Ribbon (negative X repeat so BackSide reads left-to-right)
    var ledTex = canvasTex(2048, 96, function (g, w, h) {
      g.fillStyle = '#040a14'; g.fillRect(0, 0, w, h);
      g.fillStyle = '#00f5d4'; g.fillRect(0, 0, w, 6); g.fillRect(0, h - 6, w, 6);
      g.font = 'bold 42px Arial, sans-serif'; g.textBaseline = 'middle';
      var labels = ['STADIUM PASS', 'EGYPTIAN PREMIER LEAGUE', 'TAZKARTI PRO', 'LIVE MATCHDAY'];
      for (var i = 0; i < 4; i++) {
        g.fillStyle = i % 2 === 0 ? '#00f5d4' : '#fbbf24';
        g.fillText(labels[i], 40 + i * 512, h / 2);
      }
    }, [-3, 1]);
    var ledGeo = track(new THREE.CylinderGeometry(33.5, 33.5, 1.15, 72, 1, true));
    var ledMesh = new THREE.Mesh(ledGeo, track(new THREE.MeshBasicMaterial({ map: ledTex, side: THREE.BackSide, toneMapped: false })));
    ledMesh.position.y = 0.65; ledMesh.scale.set(SX, 1, SZ); scene.add(ledMesh);

    // 3 Illuminated Seating Tiers (Instanced Seat Blocks for Architectural Depth)
    var tierSpecs = [
      { rx: 35.5, rz: 48.5, y0: 1.6, rows: 4, dy: 1.05, dr: 1.85, color: 0xfbbf24 }, // Gold VIP Ring
      { rx: 43.8, rz: 59.5, y0: 6.8, rows: 5, dy: 1.25, dr: 2.0,  color: 0x00f5d4 }, // Electric Mint Mid Bowl
      { rx: 55.0, rz: 74.5, y0: 14.2, rows: 4, dy: 1.4, dr: 2.1,  color: 0x38bdf8 }  // Sky Blue Upper Tier
    ];
    var totalBlocks = 0;
    var stepAngle = small ? 0.085 : 0.055;
    var stepsPerRing = Math.floor((Math.PI * 2) / stepAngle);
    tierSpecs.forEach(function (t) { totalBlocks += t.rows * stepsPerRing; });

    var blockGeo = track(new THREE.BoxGeometry(1.65, 0.72, 1.25));
    var blockMat = track(new THREE.MeshStandardMaterial({ roughness: 0.48, metalness: 0.25 }));
    var seatInst = new THREE.InstancedMesh(blockGeo, blockMat, totalBlocks);
    var dummy = new THREE.Object3D(), col = new THREE.Color(), idxInst = 0;

    tierSpecs.forEach(function (t) {
      for (var r = 0; r < t.rows; r++) {
        var rx = t.rx + r * t.dr, rz = t.rz + r * t.dr * 1.25, y = t.y0 + r * t.dy;
        for (var s = 0; s < stepsPerRing; s++) {
          var a = s * stepAngle;
          dummy.position.set(Math.cos(a) * rx, y, Math.sin(a) * rz);
          dummy.rotation.set(0, -a, 0);
          dummy.updateMatrix();
          seatInst.setMatrixAt(idxInst, dummy.matrix);
          var shade = 0.45 + (r / t.rows) * 0.45 + ((s % 3 === 0) ? 0.15 : 0);
          col.setHex(t.color).multiplyScalar(shade);
          seatInst.setColorAt(idxInst, col);
          idxInst++;
        }
      }
      // Glowing architectural riser ring under each tier
      var riser = new THREE.Mesh(
        track(new THREE.TorusGeometry(t.rx - 0.6, 0.22, 8, 96)),
        track(new THREE.MeshBasicMaterial({ color: t.color, transparent: true, opacity: 0.55 }))
      );
      riser.rotation.x = Math.PI / 2;
      riser.scale.set(1, t.rz / t.rx, 1);
      riser.position.y = t.y0 - 0.35;
      scene.add(riser);
    });
    seatInst.instanceMatrix.needsUpdate = true;
    if (seatInst.instanceColor) seatInst.instanceColor.needsUpdate = true;
    scene.add(seatInst);

    // Outer Steel Roof Canopy & Structural Ribs
    var canopy = new THREE.Mesh(
      track(new THREE.RingGeometry(44, 67, 84, 1)),
      track(new THREE.MeshStandardMaterial({ color: 0x0b1622, roughness: 0.6, metalness: 0.5, side: THREE.DoubleSide, transparent: true, opacity: 0.88 }))
    );
    canopy.rotation.x = Math.PI / 2;
    canopy.scale.set(1, 1.35, 1);
    canopy.position.y = 22.5;
    scene.add(canopy);

    var ribMat = track(new THREE.MeshStandardMaterial({ color: 0x1e293b, emissive: 0x00f5d4, emissiveIntensity: 0.12, metalness: 0.7, roughness: 0.35 }));
    for (var ra = 0; ra < Math.PI * 2; ra += Math.PI / 12) {
      var rib = new THREE.Mesh(track(new THREE.BoxGeometry(0.45, 0.55, 24)), ribMat);
      rib.position.set(Math.cos(ra) * 55, 22.1, Math.sin(ra) * 55 * 1.35);
      rib.rotation.y = -ra + Math.PI / 2;
      scene.add(rib);
    }

    // Crowd Flash Sparkles across the Bowl
    function crowdSparkles(n, colorHex, size) {
      var pos = new Float32Array(n * 3);
      for (var i = 0; i < n; i++) {
        var th = Math.random() * Math.PI * 2, t = Math.random();
        var rx = lerp(36, 62, t), rz = lerp(49, 83, t);
        pos[i * 3] = Math.cos(th) * rx;
        pos[i * 3 + 1] = lerp(2.0, 20.5, t);
        pos[i * 3 + 2] = Math.sin(th) * rz;
      }
      var g = track(new THREE.BufferGeometry()); g.setAttribute('position', new THREE.BufferAttribute(pos, 3));
      var m = track(new THREE.PointsMaterial({ map: glow, size: size, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, color: colorHex, opacity: .85 }));
      scene.add(new THREE.Points(g, m));
      return m;
    }
    var twinkleA = crowdSparkles(small ? 200 : 480, 0x00f5d4, 1.3);
    var twinkleB = crowdSparkles(small ? 180 : 420, 0xfbbf24, 1.1);

    /* ----- 3. Floodlight Towers & Volumetric Sweeping Beams ----- */
    var beams = [], glows = [];
    function floodlight(x, y, z, rim) {
      var g = new THREE.Group(); g.position.set(x, y, z);
      var panel = new THREE.Mesh(track(new THREE.BoxGeometry(8.5, 4.2, .5)), track(new THREE.MeshBasicMaterial({ color: 0xffffff, toneMapped: false })));
      panel.lookAt(0, 1, 0); g.add(panel);
      var sp = new THREE.Sprite(track(new THREE.SpriteMaterial({ map: glow, color: 0xc8fff2, transparent: true, blending: THREE.AdditiveBlending, depthWrite: false, opacity: .9, fog: false })));
      sp.scale.set(42, 42, 1); g.add(sp); glows.push(sp);
      scene.add(g);

      var target = new THREE.Vector3(0, 0.5, 0), L = target.distanceTo(g.position);
      var cg = track(new THREE.ConeGeometry(8.5, L, 28, 1, true)); cg.translate(0, -L / 2, 0); cg.rotateX(-Math.PI / 2);
      var cone = new THREE.Mesh(cg, track(new THREE.MeshBasicMaterial({ color: 0x7efce0, transparent: true, opacity: .055, blending: THREE.AdditiveBlending, depthWrite: false, side: THREE.DoubleSide, fog: false })));
      cone.position.copy(g.position); cone.lookAt(target); scene.add(cone); beams.push(cone);
      if (rim) {
        var s = new THREE.SpotLight(0xdceeff, 2.2, 0, .48, .75, 1);
        s.position.copy(g.position); s.target.position.set(0, 1.2, 0); scene.add(s, s.target); return s;
      }
    }
    var rimA = floodlight(-34, 30, -52, true), rimB = floodlight(34, 30, -52, true);
    floodlight(-36, 30, 48, false); floodlight(36, 30, 48, false);

    // Suspended Center Stadium Halo Jumbotron Ring
    var jumbotron = new THREE.Group();
    jumbotron.position.set(0, 18.5, 0);
    var jRing1 = new THREE.Mesh(track(new THREE.TorusGeometry(11.5, 0.25, 12, 72)), track(new THREE.MeshBasicMaterial({ color: 0x00f5d4, transparent: true, opacity: 0.75 })));
    jRing1.rotation.x = Math.PI / 2; jumbotron.add(jRing1);
    var jRing2 = new THREE.Mesh(track(new THREE.TorusGeometry(9.6, 0.16, 10, 72)), track(new THREE.MeshBasicMaterial({ color: 0xfbbf24, transparent: true, opacity: 0.8 })));
    jRing2.rotation.x = Math.PI / 2; jRing2.position.y = -0.6; jumbotron.add(jRing2);
    scene.add(jumbotron);

    var key = new THREE.SpotLight(0xfff7eb, 2.2, 0, .55, .8, 1);
    key.position.set(-5, 14, 10); key.target.position.set(0, 1.2, 0);
    key.castShadow = !small; key.shadow.mapSize.set(1024, 1024); key.shadow.bias = -.0004;
    scene.add(key, key.target);
    var hemi = new THREE.HemisphereLight(0x7be0c3, 0x08131d, .62); scene.add(hemi);
    var ballLight = new THREE.PointLight(0x00f5d4, 2.2, 11, 2); scene.add(ballLight);

    /* ----- 4. Hero Centerpiece: Levitating Championship Match Ball & Holographic Orbit Rings ----- */
    var arenaCenter = new THREE.Group();
    scene.add(arenaCenter);

    // Holographic Pedestal Rings at Kickoff Spot
    var holoRing1 = new THREE.Mesh(track(new THREE.RingGeometry(1.15, 1.32, 64)), track(new THREE.MeshBasicMaterial({ color: 0x00f5d4, side: THREE.DoubleSide, transparent: true, opacity: 0.85 })));
    holoRing1.rotation.x = -Math.PI / 2; holoRing1.position.y = 0.03; arenaCenter.add(holoRing1);
    var holoRing2 = new THREE.Mesh(track(new THREE.RingGeometry(1.65, 1.73, 64)), track(new THREE.MeshBasicMaterial({ color: 0xfbbf24, side: THREE.DoubleSide, transparent: true, opacity: 0.75 })));
    holoRing2.rotation.x = -Math.PI / 2; holoRing2.position.y = 0.035; arenaCenter.add(holoRing2);

    // Soft Atmospheric Light Pillar (vertical gradient fade, zero sharp box edges)
    var pillarTex = canvasTex(128, 256, function (g, w, h) {
      var gr = g.createLinearGradient(0, h, 0, 0);
      gr.addColorStop(0, 'rgba(0, 245, 212, 0.28)');
      gr.addColorStop(0.45, 'rgba(0, 245, 212, 0.12)');
      gr.addColorStop(1, 'rgba(0, 245, 212, 0)');
      g.fillStyle = gr; g.fillRect(0, 0, w, h);
    });
    var pillarGeo = track(new THREE.CylinderGeometry(1.35, 1.05, 5.2, 48, 1, true));
    pillarGeo.translate(0, 2.6, 0);
    var pillar = new THREE.Mesh(pillarGeo, track(new THREE.MeshBasicMaterial({ map: pillarTex, transparent: true, opacity: 0.75, blending: THREE.AdditiveBlending, side: THREE.DoubleSide, depthWrite: false })));
    arenaCenter.add(pillar);

    // Counter-Rotating 3D Gyroscopic Energy Rings around the Levitating Ball
    var gyro = new THREE.Group();
    gyro.position.set(0, 1.45, 0);
    var gMat1 = track(new THREE.MeshStandardMaterial({ color: 0x00f5d4, emissive: 0x00f5d4, emissiveIntensity: 0.9, metalness: 0.7, roughness: 0.2 }));
    var gMat2 = track(new THREE.MeshStandardMaterial({ color: 0xfbbf24, emissive: 0xf59e0b, emissiveIntensity: 0.8, metalness: 0.85, roughness: 0.18 }));
    var gyroA = new THREE.Mesh(track(new THREE.TorusGeometry(0.95, 0.022, 12, 84)), gMat1);
    var gyroB = new THREE.Mesh(track(new THREE.TorusGeometry(1.18, 0.018, 12, 84)), gMat2);
    var gyroC = new THREE.Mesh(track(new THREE.TorusGeometry(1.42, 0.014, 10, 84)), gMat1);
    gyroA.rotation.set(0.65, 0.2, 0);
    gyroB.rotation.set(-0.55, 0.9, 0.4);
    gyroC.rotation.set(1.15, -0.4, 0.6);
    gyro.add(gyroA, gyroB, gyroC);

    // Orbiting Championship Gold Diamonds
    var orbs = [];
    for (var oi = 0; oi < 6; oi++) {
      var orb = new THREE.Mesh(track(new THREE.OctahedronGeometry(0.075, 0)), gMat2);
      gyro.add(orb);
      orbs.push({ mesh: orb, angle: (oi / 6) * Math.PI * 2, r: 1.18 });
    }
    arenaCenter.add(gyro);

    // Championship Match Ball (Obsidian & Gold-Emerald Pro Texture)
    var BR = 0.42, BALL0 = new THREE.Vector3(0, 1.45, 0);
    var ballTex = (function () {
      var phi = (1 + Math.sqrt(5)) / 2, dirs = [];
      [[0, 1, phi], [0, -1, phi], [0, 1, -phi], [0, -1, -phi], [1, phi, 0], [-1, phi, 0], [1, -phi, 0], [-1, -phi, 0], [phi, 0, 1], [-phi, 0, 1], [phi, 0, -1], [-phi, 0, -1]].forEach(function (v) {
        var l = Math.hypot(v[0], v[1], v[2]); dirs.push([v[0] / l, v[1] / l, v[2] / l, 1]);
      });
      var verts = dirs.slice(), faces = [];
      for (var i = 0; i < 12; i++) for (var j = i + 1; j < 12; j++) for (var k = j + 1; k < 12; k++) {
        var a = verts[i], b = verts[j], c = verts[k];
        var dij = a[0] * b[0] + a[1] * b[1] + a[2] * b[2], dik = a[0] * c[0] + a[1] * c[1] + a[2] * c[2], djk = b[0] * c[0] + b[1] * c[1] + b[2] * c[2];
        if (Math.abs(dij - .4472) < .01 && Math.abs(dik - .4472) < .01 && Math.abs(djk - .4472) < .01) {
          var x = a[0] + b[0] + c[0], y = a[1] + b[1] + c[1], z = a[2] + b[2] + c[2], l = Math.hypot(x, y, z); faces.push([x / l, y / l, z / l, 0]);
        }
      }
      var pts = verts.concat(faces);
      return canvasTex(512, 256, function (g, w, h) {
        var img = g.createImageData(w, h), d = img.data;
        for (var py = 0; py < h; py++) {
          var lat = (.5 - (py + .5) / h) * Math.PI, cl = Math.cos(lat), sl = Math.sin(lat);
          for (var px = 0; px < w; px++) {
            var lon = ((px + .5) / w) * Math.PI * 2, vx = cl * Math.cos(lon), vy = sl, vz = cl * Math.sin(lon);
            var b1 = -2, b2 = -2, t1 = 0;
            for (var q = 0; q < pts.length; q++) {
              var dd = vx * pts[q][0] + vy * pts[q][1] + vz * pts[q][2];
              if (dd > b1) { b2 = b1; b1 = dd; t1 = pts[q][3]; } else if (dd > b2) b2 = dd;
            }
            var o = (py * w + px) * 4, seam = b1 - b2 < .024;
            if (t1 === 1) {
              // Dark carbon panels
              d[o] = 14; d[o + 1] = 22; d[o + 2] = 32;
            } else if (seam) {
              // Glowing emerald-gold seams
              d[o] = 0; d[o + 1] = 245; d[o + 2] = 212;
            } else {
              // Metallic pearl panels
              d[o] = 242; d[o + 1] = 248; d[o + 2] = 245;
            }
            d[o + 3] = 255;
          }
        }
        g.putImageData(img, 0, 0);
      });
    })();
    var ball = new THREE.Mesh(
      track(new THREE.SphereGeometry(BR, 42, 28)),
      track(new THREE.MeshStandardMaterial({ map: ballTex, roughness: 0.24, metalness: 0.35 }))
    );
    ball.castShadow = true; ball.position.copy(BALL0); scene.add(ball);

    // Comet Trail + Rising Golden/Emerald Sparks
    var TRAIL = small ? 28 : 52, trailPos = new Float32Array(TRAIL * 3), trailCol = new Float32Array(TRAIL * 3);
    var trailGeo = track(new THREE.BufferGeometry());
    trailGeo.setAttribute('position', new THREE.BufferAttribute(trailPos, 3));
    trailGeo.setAttribute('color', new THREE.BufferAttribute(trailCol, 3));
    var trail = new THREE.Points(trailGeo, track(new THREE.PointsMaterial({ map: glow, size: .95, vertexColors: true, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, fog: false })));
    trail.frustumCulled = false; scene.add(trail);

    var DUST = small ? 180 : 420, dustBase = new Float32Array(DUST * 3), dustPos = new Float32Array(DUST * 3);
    for (var d = 0; d < DUST; d++) {
      dustBase[d * 3] = (Math.random() - .5) * 26;
      dustBase[d * 3 + 1] = Math.random() * 11;
      dustBase[d * 3 + 2] = -14 + Math.random() * 28;
    }
    var dustGeo = track(new THREE.BufferGeometry()); dustGeo.setAttribute('position', new THREE.BufferAttribute(dustPos, 3));
    var dust = new THREE.Points(dustGeo, track(new THREE.PointsMaterial({ map: glow, size: .16, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending, opacity: .75, color: 0x5fffe0 })));
    dust.frustumCulled = false; scene.add(dust);

    /* ----- 5. Interactive Pointer Parallax + Scroll-Driven Stadium Flythrough ----- */
    var mouseX = 0, mouseY = 0, mxSm = 0, mySm = 0;
    if (!coarse) {
      window.addEventListener('pointermove', function (e) {
        mouseX = (e.clientX / (window.innerWidth || 1) - 0.5) * 2;
        mouseY = (e.clientY / (window.innerHeight || 1) - 0.5) * 2;
      }, { passive: true });
    }

    var P_LAUNCH = 0.28, P_END = 0.88;
    var cam0 = new THREE.Vector3(4.2, 2.75, 7.6), cam1 = new THREE.Vector3(-1.8, 3.6, 12.5), cam2 = new THREE.Vector3(0.4, 2.2, -32.0);
    var look0 = new THREE.Vector3(0, 1.45, 0), look1 = new THREE.Vector3(0, 1.5, -26.0);
    var tmpA = new THREE.Vector3(), camPos = new THREE.Vector3(), camLook = new THREE.Vector3(), ballPos = new THREE.Vector3(), ballEnd = new THREE.Vector3(0, 1.65, -43.5);

    function camAt(P, out) {
      var a = smooth(0, 0.32, P), b = smooth(0.32, 0.96, P);
      out.copy(cam0).lerp(cam1, a).lerp(cam2, b);
      return out;
    }
    function ballAt(P, out, time) {
      var hover = Math.sin(time * 2.1) * 0.14;
      if (P < P_LAUNCH) {
        var drop = smooth(0.14, P_LAUNCH, P);
        return out.set(0, lerp(1.45 + hover, 0.45, drop), 0);
      }
      var u = clamp((P - P_LAUNCH) / (P_END - P_LAUNCH), 0, 1);
      var s = Math.pow(u, 1.35);
      out.copy(BALL0).setY(0.45).lerp(ballEnd, s);
      out.y += Math.sin(Math.PI * Math.min(1, s)) * 4.2;
      out.x += Math.sin(s * Math.PI * 1.4) * 2.2;
      return out;
    }

    /* ----- sizing ----- */
    var W = 1, H = 1, fit = 1;
    function resize() {
      var r = stage.getBoundingClientRect(); W = Math.max(2, r.width | 0); H = Math.max(2, r.height | 0);
      renderer.setSize(W, H, false);
      camera.aspect = W / H;
      if (W / H > 1.25) camera.setViewOffset(W, H, -W * .16, 0, W, H); else camera.clearViewOffset();
      camera.updateProjectionMatrix();
      fit = W / H < 1 ? 1 + (1 - W / H) * .9 : 1;
    }
    resize();
    var ro = 'ResizeObserver' in window ? new ResizeObserver(resize) : null;
    if (ro) ro.observe(stage); else window.addEventListener('resize', resize);

    var target = 0, prog = 0, st = null;
    if (scrubbing && window.gsap && window.ScrollTrigger) {
      window.gsap.registerPlugin(window.ScrollTrigger);
      st = window.ScrollTrigger.create({ trigger: hero, start: 'top top', end: 'bottom bottom', onUpdate: function (self) { target = self.progress; } });
      window.gsap.from([$('.eyebrow', copy), $('.hero-title', copy), $('.hero-sub', copy), $('.hero-actions', copy)], { y: 34, opacity: 0, duration: 0.95, stagger: .11, ease: 'power3.out', delay: .1 });
    } else if (scrubbing) {
      var calc = function () { var r = hero.getBoundingClientRect(); target = clamp(-r.top / (r.height - innerHeight), 0, 1); };
      window.addEventListener('scroll', calc, { passive: true }); calc();
    }

    /* ----- render loop (stays alive for ambient levitation, gyro, & mouse parallax) ----- */
    var t0 = performance.now(), running = false, raf = 0, frames = 0, slow = 0, lastT = performance.now();
    function render(now) {
      raf = 0;
      var time = (now - t0) / 1000;
      prog += (target - prog) * (scrubbing ? .14 : 1);
      if (Math.abs(target - prog) < .0004) prog = target;
      var P = prog;

      mxSm += (mouseX - mxSm) * 0.08;
      mySm += (mouseY - mySm) * 0.08;

      // Animate LED banner offset
      ledTex.offset.x = (time * 0.03) % 1;

      // Levitating ball & gyroscope
      ballAt(P, ballPos, time);
      ball.position.copy(ballPos);
      var launchU = clamp((P - P_LAUNCH) / (P_END - P_LAUNCH), 0, 1);
      var speed = P > P_LAUNCH ? smooth(0, .25, launchU) : 0;
      ball.rotation.y = time * 0.65 + launchU * 10;
      ball.rotation.x = time * 0.25 + launchU * 18;

      gyro.position.y = ballPos.y;
      gyro.scale.setScalar(1 - smooth(0.18, 0.35, P) * 0.6);
      gyro.visible = P < 0.36;
      gyroA.rotation.z = time * 0.85;
      gyroB.rotation.x = -0.55 + time * 0.6;
      gyroC.rotation.y = time * -0.5;
      orbs.forEach(function (o, idx) {
        var ang = o.angle + time * 1.4;
        o.mesh.position.set(Math.cos(ang) * o.r, Math.sin(ang * 2) * 0.25, Math.sin(ang) * o.r);
        o.mesh.rotation.y = time * 2 + idx;
      });
      holoRing1.rotation.z = time * 0.4;
      holoRing2.rotation.z = -time * 0.35;
      pillar.material.opacity = lerp(0.72, 0.05, smooth(0.15, 0.35, P));
      jumbotron.rotation.y = time * 0.08;

      // Camera path + pointer parallax
      camAt(P, camPos);
      camLook.copy(look0).lerp(look1, smooth(0.22, 0.85, P));
      if (P > P_LAUNCH) camLook.lerp(ballPos, 0.55);
      var parX = mxSm * (1 - smooth(0, 0.35, P)) * 1.15;
      var parY = -mySm * (1 - smooth(0, 0.35, P)) * 0.55;
      camPos.sub(camLook).multiplyScalar(fit).add(camLook);
      camera.position.set(camPos.x + parX, camPos.y + parY, camPos.z);
      camera.lookAt(camLook);

      var fov = lerp(46, 64, smooth(P_LAUNCH, P_END, P));
      if (Math.abs(camera.fov - fov) > .01) { camera.fov = fov; camera.updateProjectionMatrix(); }

      // Dynamic lighting
      var li = smooth(0, 0.4, P);
      rimA.intensity = rimB.intensity = lerp(1.9, 3.1, li);
      key.intensity = lerp(1.9, 2.5, li);
      beams.forEach(function (c, i) {
        c.material.opacity = lerp(0.045, 0.085, li) * (0.9 + Math.sin(time * 1.5 + i) * 0.1);
      });
      glows.forEach(function (g, i) { g.material.opacity = lerp(0.8, 0.95, li) * (0.94 + Math.sin(time * 1.4 + i) * 0.06); });
      twinkleA.opacity = 0.58 + Math.sin(time * 2.2) * 0.32;
      twinkleB.opacity = 0.55 + Math.cos(time * 1.8) * 0.32;
      ballLight.position.copy(ballPos);
      ballLight.intensity = 1.8 + speed * 2.6;

      // Comet trail
      for (var i = 0; i < TRAIL; i++) {
        var Pi = P - i * 0.008;
        if (P > P_LAUNCH + 0.005 && Pi >= P_LAUNCH) {
          ballAt(Pi, tmpA, time);
          trailPos[i * 3] = tmpA.x; trailPos[i * 3 + 1] = tmpA.y; trailPos[i * 3 + 2] = tmpA.z;
          var f = (1 - i / TRAIL) * Math.min(1, speed * 3) * 0.95;
          trailCol[i * 3] = 0.1 * f; trailCol[i * 3 + 1] = 1.0 * f; trailCol[i * 3 + 2] = 0.72 * f;
        } else {
          trailPos[i * 3] = ballPos.x; trailPos[i * 3 + 1] = ballPos.y; trailPos[i * 3 + 2] = ballPos.z;
          trailCol[i * 3] = trailCol[i * 3 + 1] = trailCol[i * 3 + 2] = 0;
        }
      }
      trailGeo.attributes.position.needsUpdate = true; trailGeo.attributes.color.needsUpdate = true;

      // Dust particles
      for (var k = 0; k < DUST; k++) {
        dustPos[k * 3] = dustBase[k * 3] + Math.sin(time * 0.25 + k) * 0.65;
        dustPos[k * 3 + 1] = (dustBase[k * 3 + 1] + time * 0.14 * (1 + (k % 5) * 0.25)) % 11;
        dustPos[k * 3 + 2] = dustBase[k * 3 + 2] + Math.cos(time * 0.2 + k * 1.5) * 0.65;
      }
      dustGeo.attributes.position.needsUpdate = true;

      renderer.render(scene, camera);

      // DOM overlays
      var fadeCopy = 1 - smooth(0.03, 0.22, P);
      copy.style.opacity = fadeCopy.toFixed(3);
      copy.style.transform = (W > 860 ? 'translateY(calc(-50% - ' + (smooth(0, .22, P) * 50).toFixed(1) + 'px))' : 'translateY(' + (-smooth(0, .22, P) * 50).toFixed(1) + 'px)');
      copy.style.pointerEvents = fadeCopy < .2 ? 'none' : '';
      cue.style.opacity = (1 - smooth(0.01, 0.08, P)).toFixed(3);
      speedFx.style.opacity = (smooth(P_LAUNCH, P_LAUNCH + 0.12, P) * (1 - smooth(0.82, 0.9, P)) * 0.85).toFixed(3);
      speedFx.style.transform = 'scale(' + (1 + launchU * 0.45).toFixed(3) + ')';
      flash.style.opacity = (smooth(0.8, 0.89, P) * (1 - smooth(0.93, 0.99, P))).toFixed(3);
      fade.style.opacity = smooth(0.93, 1, P).toFixed(3);

      var dt = now - lastT; lastT = now; frames++;
      if (frames > 20 && frames < 140 && dt > 40) slow++;
      if (frames === 140 && slow > 55) { renderer.setPixelRatio(1); key.castShadow = false; resize(); }

      if (running) raf = requestAnimationFrame(render);
    }
    function start() { if (!running) { running = true; if (!raf) raf = requestAnimationFrame(render); } }
    function stop() { running = false; if (raf) cancelAnimationFrame(raf); raf = 0; }

    if ('IntersectionObserver' in window) {
      new IntersectionObserver(function (e) { e[0].isIntersecting ? start() : stop(); }, { threshold: 0 }).observe(hero);
    } else start();
    if (!scrubbing) { target = prog = 0; render(performance.now()); }
    doc.addEventListener('visibilitychange', function () { doc.hidden ? stop() : start(); });
    canvas.addEventListener('webglcontextlost', function (e) { e.preventDefault(); stop(); fallback('context lost'); });
    window.__heroRender = function (p) { target = prog = p; render(performance.now()); };

    window.addEventListener('pagehide', function () {
      stop(); if (st) st.kill(); if (ro) ro.disconnect();
      disposables.forEach(function (d) { if (d && d.dispose) d.dispose(); });
      renderer.dispose();
    }, { once: true });
  }
})();
