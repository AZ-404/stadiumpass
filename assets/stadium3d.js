/**
 * Stadium Pass — Interactive 3D Stadium Seat Engine (Three.js)
 * Features:
 *  - Open-air football stadium built in real metres with golden-hour sunlight & shadows
 *  - Surrounding green park, curved access roads, and instanced trees
 *  - Multi-tier architectural bowl + cantilevered steel roof trusses + VIP glass boxes w/ leather armchairs
 *  - Every seat rendered via InstancedMesh knowing its stand/section, row, and number
 *  - Raycast hover/click: stand highlighting (orange) + floating tooltip, smooth drone descent,
 *    individual 3D seat picking (available / orange selected / grey booked), and 1st-person Seat POV
 */
(function (global) {
  'use strict';

  function createStadium3D(opts) {
    var THREE = global.THREE;
    var host = typeof opts.container === 'string' ? document.getElementById(opts.container) : opts.container;
    if (!host || !THREE) {
      if (host) host.innerHTML = '<div style="padding:2rem;text-align:center;color:#94a3b8;">3D stadium requires WebGL. Use the seat grid below.</div>';
      return null;
    }

    var mode = opts.mode || 'booking'; // 'booking' | 'viewer'
    var sectionsData = opts.sections || []; // [{ name, price, seats: [{seat_id, row_label, seat_number, is_booked}] }]
    var onSeatToggle = opts.onSeatToggle || function () {};
    var onStandHover = opts.onStandHover || function () {};
    var onCameraChange = opts.onCameraChange || function () {};

    // Renderer setup
    var renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
    renderer.setPixelRatio(Math.min(global.devicePixelRatio || 1, 2));
    renderer.setSize(host.clientWidth || 900, host.clientHeight || 520);
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    if ('sRGBEncoding' in THREE) renderer.outputEncoding = THREE.sRGBEncoding;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.08;

    host.innerHTML = '';
    host.appendChild(renderer.domElement);
    renderer.domElement.style.display = 'block';
    renderer.domElement.style.width = '100%';
    renderer.domElement.style.height = '100%';
    renderer.domElement.style.cursor = 'grab';

    var scene = new THREE.Scene();
    scene.background = new THREE.Color(0x9bc4e2);
    scene.fog = new THREE.FogExp2(0x9ec5df, 0.0021);

    var camera = new THREE.PerspectiveCamera(45, (host.clientWidth || 900) / (host.clientHeight || 520), 0.3, 950);

    // Golden-hour daylight lighting (warm sun casting roof truss shadows across pitch)
    var hemi = new THREE.HemisphereLight(0xdff2ff, 0x2f4d2d, 0.72);
    scene.add(hemi);

    var sun = new THREE.DirectionalLight(0xffe4b8, 2.45);
    sun.position.set(115, 118, 88);
    sun.castShadow = true;
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.camera.near = 20;
    sun.shadow.camera.far = 420;
    sun.shadow.camera.left = -150;
    sun.shadow.camera.right = 150;
    sun.shadow.camera.top = 150;
    sun.shadow.camera.bottom = -150;
    sun.shadow.bias = -0.0005;
    scene.add(sun);

    var fill = new THREE.DirectionalLight(0xbbe0ff, 0.55);
    fill.position.set(-100, 75, -95);
    scene.add(fill);

    // Helper canvas texture generator
    function makeTex(w, h, draw, repeat) {
      var c = document.createElement('canvas');
      c.width = w; c.height = h;
      draw(c.getContext('2d'), w, h);
      var tex = new THREE.CanvasTexture(c);
      if ('sRGBEncoding' in THREE) tex.encoding = THREE.sRGBEncoding;
      tex.anisotropy = 4;
      if (repeat) { tex.wrapS = tex.wrapT = THREE.RepeatWrapping; tex.repeat.set(repeat[0], repeat[1]); }
      return tex;
    }

    /* ----------------------------------------------------------
       1. Surrounding Lush Green Park, Curved Roads & Instanced Trees
       ---------------------------------------------------------- */
    var parkTex = makeTex(512, 512, function (g, w, h) {
      g.fillStyle = '#4e7d3b';
      g.fillRect(0, 0, w, h);
      for (var i = 0; i < 6000; i++) {
        g.fillStyle = Math.random() < 0.5 ? 'rgba(130,190,85,0.14)' : 'rgba(25,55,20,0.14)';
        g.fillRect(Math.random() * w, Math.random() * h, 3 + Math.random() * 6, 3 + Math.random() * 6);
      }
    }, [10, 10]);
    var park = new THREE.Mesh(
      new THREE.PlaneGeometry(900, 900),
      new THREE.MeshStandardMaterial({ map: parkTex, roughness: 0.95 })
    );
    park.rotation.x = -Math.PI / 2;
    park.position.y = -0.25;
    park.receiveShadow = true;
    scene.add(park);

    // Outer stadium concrete plaza ring & radial access roads
    var plazaMat = new THREE.MeshStandardMaterial({ color: 0xd6dce2, roughness: 0.85 });
    var plaza = new THREE.Mesh(new THREE.RingGeometry(82, 118, 96), plazaMat);
    plaza.rotation.x = -Math.PI / 2;
    plaza.scale.set(1.16, 1.0, 1);
    plaza.position.y = -0.08;
    plaza.receiveShadow = true;
    scene.add(plaza);

    var roadMat = new THREE.MeshStandardMaterial({ color: 0x3f4752, roughness: 0.9 });
    var outerLoop = new THREE.Mesh(new THREE.RingGeometry(185, 196, 96), roadMat);
    outerLoop.rotation.x = -Math.PI / 2;
    outerLoop.position.y = -0.15;
    outerLoop.receiveShadow = true;
    scene.add(outerLoop);

    for (var rd = 0; rd < 5; rd++) {
      var ra = (rd / 5) * Math.PI * 2 + 0.3;
      var road = new THREE.Mesh(new THREE.BoxGeometry(9, 0.14, 150), roadMat);
      road.position.set(Math.cos(ra) * 165, -0.14, Math.sin(ra) * 165);
      road.rotation.y = -ra + Math.PI / 2;
      road.receiveShadow = true;
      scene.add(road);
    }

    // Instanced Park Trees (trunks + lush canopies)
    var TREE_COUNT = 260;
    var trunkMesh = new THREE.InstancedMesh(
      new THREE.CylinderGeometry(0.65, 0.9, 5, 7),
      new THREE.MeshStandardMaterial({ color: 0x5b422d, roughness: 0.95 }),
      TREE_COUNT
    );
    var crownMesh = new THREE.InstancedMesh(
      new THREE.DodecahedronGeometry(3.8, 1),
      new THREE.MeshStandardMaterial({ roughness: 0.85 }),
      TREE_COUNT
    );
    crownMesh.castShadow = true;
    crownMesh.receiveShadow = true;
    var td = new THREE.Object3D(), tcol = new THREE.Color(), tIdx = 0;
    for (var ti = 0; ti < 420 && tIdx < TREE_COUNT; ti++) {
      var ang = Math.random() * Math.PI * 2;
      var dist = 128 + Math.random() * 145;
      var tx = Math.cos(ang) * dist * 1.1;
      var tz = Math.sin(ang) * dist;
      if (Math.hypot(tx / 1.16, tz) < 126) continue;
      var sc = 0.75 + Math.random() * 0.85;
      td.position.set(tx, 2.2 * sc, tz);
      td.rotation.set(0, Math.random() * Math.PI, 0);
      td.scale.set(sc, sc, sc);
      td.updateMatrix();
      trunkMesh.setMatrixAt(tIdx, td.matrix);
      td.position.set(tx, 5.8 * sc, tz);
      td.scale.set(sc * 1.1, sc * (0.95 + Math.random() * 0.35), sc * 1.1);
      td.updateMatrix();
      crownMesh.setMatrixAt(tIdx, td.matrix);
      tcol.setHSL(0.27 + (Math.random() - 0.5) * 0.06, 0.48, 0.24 + Math.random() * 0.14);
      crownMesh.setColorAt(tIdx, tcol);
      tIdx++;
    }
    trunkMesh.count = tIdx; crownMesh.count = tIdx;
    trunkMesh.instanceMatrix.needsUpdate = true;
    crownMesh.instanceMatrix.needsUpdate = true;
    if (crownMesh.instanceColor) crownMesh.instanceColor.needsUpdate = true;
    scene.add(trunkMesh, crownMesh);

    /* ----------------------------------------------------------
       2. Real-Metres FIFA Pitch (105m x 68m) + 3D Goals & Apron
       ---------------------------------------------------------- */
    var PW = 105, PH = 68;
    var pitchTex = makeTex(1024, 768, function (g, w, h) {
      var stripes = 18, sw = w / stripes;
      for (var i = 0; i < stripes; i++) {
        g.fillStyle = i % 2 ? '#2c7d36' : '#358e3f';
        g.fillRect(i * sw, 0, sw + 1, h);
      }
      var mx = w / 118, my = h / 80, ox = (w - PW * mx) / 2, oy = (h - PH * my) / 2;
      g.strokeStyle = 'rgba(255,255,255,0.92)';
      g.lineWidth = 4;
      g.strokeRect(ox, oy, PW * mx, PH * my);
      g.beginPath(); g.moveTo(w / 2, oy); g.lineTo(w / 2, oy + PH * my); g.stroke();
      g.beginPath(); g.ellipse(w / 2, h / 2, 9.15 * mx, 9.15 * my, 0, 0, Math.PI * 2); g.stroke();
      g.fillStyle = '#fff';
      g.beginPath(); g.arc(w / 2, h / 2, 4, 0, Math.PI * 2); g.fill();
      [-1, 1].forEach(function (side) {
        var xBox = side < 0 ? ox : ox + PW * mx - 16.5 * mx;
        g.strokeRect(xBox, h / 2 - 20.16 * my, 16.5 * mx, 40.32 * my);
        var x6 = side < 0 ? ox : ox + PW * mx - 5.5 * mx;
        g.strokeRect(x6, h / 2 - 9.16 * my, 5.5 * mx, 18.32 * my);
      });
    });

    var turfBase = new THREE.Mesh(
      new THREE.PlaneGeometry(132, 96),
      new THREE.MeshStandardMaterial({ color: 0x296e33, roughness: 0.92 })
    );
    turfBase.rotation.x = -Math.PI / 2;
    turfBase.position.y = 0.0;
    turfBase.receiveShadow = true;
    scene.add(turfBase);

    var pitch = new THREE.Mesh(
      new THREE.PlaneGeometry(118, 80),
      new THREE.MeshStandardMaterial({ map: pitchTex, roughness: 0.88 })
    );
    pitch.rotation.x = -Math.PI / 2;
    pitch.position.y = 0.02;
    pitch.receiveShadow = true;
    scene.add(pitch);

    // 3D Goals on West (-52.5m) & East (+52.5m) goal lines
    var postMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.3, metalness: 0.4 });
    var netMat = new THREE.MeshBasicMaterial({ color: 0xf1f5f9, wireframe: true, transparent: true, opacity: 0.38 });
    [-1, 1].forEach(function (sign) {
      var gx = sign * 52.5;
      var bar = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 7.32, 10), postMat);
      bar.position.set(gx, 2.44, 0); bar.rotation.x = Math.PI / 2; bar.castShadow = true; scene.add(bar);
      [-3.66, 3.66].forEach(function (pz) {
        var post = new THREE.Mesh(new THREE.CylinderGeometry(0.09, 0.09, 2.44, 10), postMat);
        post.position.set(gx, 1.22, pz); post.castShadow = true; scene.add(post);
      });
      var net = new THREE.Mesh(new THREE.BoxGeometry(2.0, 2.4, 7.28, 3, 4, 10), netMat);
      net.position.set(gx + sign * 1.05, 1.2, 0); scene.add(net);
    });

    /* ----------------------------------------------------------
       3. Stadium Concrete Bowl, Roof Canopy, Trusses & VIP Boxes
       ---------------------------------------------------------- */
    // Oval stadium geometry helper: maps (u in 0..2PI, rOffset) -> {x, z}
    function bowlPoint(a, rOff) {
      var rx = 68 + rOff * 1.05;
      var rz = 48 + rOff * 0.98;
      return { x: Math.cos(a) * rx, z: Math.sin(a) * rz };
    }

    // Outer white stadium facade shell
    var facade = new THREE.Mesh(
      new THREE.CylinderGeometry(102, 106, 34, 84, 1, true),
      new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.72, side: THREE.DoubleSide })
    );
    facade.scale.set(1.06, 1, 0.84);
    facade.position.y = 17;
    facade.castShadow = true;
    facade.receiveShadow = true;
    scene.add(facade);

    // Concrete inner stepped bowl riser shells (gives solid architectural backing behind seats)
    var bowlMat = new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.85, side: THREE.DoubleSide });
    [
      { rIn: 65, rOut: 82, yIn: 1.5, yOut: 12 },
      { rIn: 81, rOut: 95, yIn: 13.5, yOut: 22 },
      { rIn: 94, rOut: 106, yIn: 23, yOut: 32 }
    ].forEach(function (tier) {
      var g = new THREE.CylinderGeometry(tier.rOut, tier.rIn, tier.yOut - tier.yIn, 84, 1, true);
      var m = new THREE.Mesh(g, bowlMat);
      m.scale.set(1.06, 1, 0.84);
      m.position.y = (tier.yIn + tier.yOut) / 2 - 0.5;
      m.receiveShadow = true;
      scene.add(m);
    });

    // Cantilevered Stadium Roof Canopy + Steel Trusses (casts realistic shadow lines!)
    var roofRing = new THREE.Mesh(
      new THREE.RingGeometry(74, 109, 88, 1),
      new THREE.MeshStandardMaterial({ color: 0xf1f5f9, roughness: 0.55, metalness: 0.2, side: THREE.DoubleSide, transparent: true, opacity: 0.92 })
    );
    roofRing.rotation.x = Math.PI / 2;
    roofRing.scale.set(1.07, 0.85, 1);
    roofRing.position.y = 35.5;
    roofRing.castShadow = true;
    scene.add(roofRing);

    var trussMat = new THREE.MeshStandardMaterial({ color: 0x475569, metalness: 0.65, roughness: 0.35 });
    for (var ta = 0; ta < Math.PI * 2; ta += Math.PI / 16) {
      var truss = new THREE.Mesh(new THREE.BoxGeometry(0.65, 0.9, 34), trussMat);
      truss.position.set(Math.cos(ta) * 91 * 1.07, 34.7, Math.sin(ta) * 91 * 0.85);
      truss.rotation.y = -ta + Math.PI / 2;
      truss.castShadow = true;
      scene.add(truss);
    }

    // Scoreboard / Jumbotron on West & East Roof Rim
    var sbMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, emissive: 0x00f5d4, emissiveIntensity: 0.25 });
    [-1, 1].forEach(function (side) {
      var sb = new THREE.Mesh(new THREE.BoxGeometry(2.2, 5.5, 18), sbMat);
      sb.position.set(side * 79, 30.5, 0);
      scene.add(sb);
    });

    /* ----------------------------------------------------------
       4. Glass-Fronted VIP Boxes Terrace (North Main Grandstand)
       ---------------------------------------------------------- */
    var vipFloor = new THREE.Mesh(
      new THREE.BoxGeometry(58, 1.2, 13),
      new THREE.MeshStandardMaterial({ color: 0x334155, roughness: 0.7 })
    );
    vipFloor.position.set(0, 13.0, -59.5);
    vipFloor.receiveShadow = true;
    scene.add(vipFloor);

    var vipBackWall = new THREE.Mesh(
      new THREE.BoxGeometry(58, 5.8, 1.2),
      new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.6 })
    );
    vipBackWall.position.set(0, 16.0, -66.2);
    scene.add(vipBackWall);

    var vipGlass = new THREE.Mesh(
      new THREE.PlaneGeometry(57, 1.15),
      new THREE.MeshStandardMaterial({ color: 0xbae6fd, transparent: true, opacity: 0.35, roughness: 0.08, metalness: 0.7, side: THREE.DoubleSide })
    );
    vipGlass.position.set(0, 14.1, -53.1);
    scene.add(vipGlass);

    /* ----------------------------------------------------------
       5. All Seats via InstancedMesh (DB Real Seats + Stadium Filler)
       ---------------------------------------------------------- */
    function classifySection(name) {
      var n = (name || '').toLowerCase();
      if (n.indexOf('vip') !== -1 || n.indexOf('premium') !== -1) return 'VIP';
      if (n.indexOf('south') !== -1) return 'South';
      if (n.indexOf('north') !== -1) return 'North';
      return 'East';
    }

    var seatRecords = [];
    var standBounds = { VIP: [], North: [], South: [], East: [] };

    sectionsData.forEach(function (sec) {
      var zone = classifySection(sec.name);
      var seats = sec.seats || [];
      var rowsMap = {}, rowOrder = [];
      seats.forEach(function (s) {
        if (!rowsMap[s.row_label]) { rowsMap[s.row_label] = []; rowOrder.push(s.row_label); }
        rowsMap[s.row_label].push(s);
      });

      rowOrder.forEach(function (rLabel, rIdx) {
        var rSeats = rowsMap[rLabel];
        var count = rSeats.length;
        rSeats.forEach(function (s, cIdx) {
          var t = count > 1 ? (cIdx / (count - 1)) - 0.5 : 0;
          var pos = new THREE.Vector3(), rotY = 0;

          if (zone === 'VIP') {
            // Two elevated rows of plush leather VIP armchairs inside the VIP Box terrace
            pos.set(t * 44, 13.7 + rIdx * 1.15, -55.8 - rIdx * 3.4);
            rotY = 0;
          } else if (zone === 'South') {
            pos.set(t * 54, 4.4 + rIdx * 1.35, 53.5 + rIdx * 2.4);
            rotY = Math.PI;
          } else if (zone === 'North') {
            pos.set(t * 54, 3.8 + rIdx * 1.35, -45.5 - rIdx * 2.1);
            rotY = 0;
          } else {
            pos.set(74 + rIdx * 2.3, 4.4 + rIdx * 1.35, t * 44);
            rotY = -Math.PI / 2;
          }

          var rec = {
            seatId: String(s.seat_id),
            sectionName: sec.name,
            zone: zone,
            price: parseFloat(sec.price || 0),
            rowLabel: s.row_label,
            seatNumber: s.seat_number,
            isBooked: !!s.is_booked,
            isSelected: !!s.is_selected,
            pos: pos,
            rotY: rotY,
            instanceIndex: seatRecords.length
          };
          seatRecords.push(rec);
          standBounds[zone].push(pos);
        });
      });
    });

    // Architectural decorative bowl seats (thousands of stadium seats filling all tiers!)
    var fillerSeats = [];
    var totalTiers = [
      { rOff: 0, rows: 10, y0: 2.4, dy: 0.92, dr: 1.55, color: 0xb91c1c },
      { rOff: 16, rows: 9, y0: 13.8, dy: 0.95, dr: 1.5, color: 0x991b1b },
      { rOff: 30, rows: 7, y0: 23.4, dy: 1.05, dr: 1.5, color: 0x1e3a8a }
    ];
    totalTiers.forEach(function (t, tNum) {
      for (var r = 0; r < t.rows; r++) {
        var rOff = t.rOff + r * t.dr;
        var y = t.y0 + r * t.dy;
        var step = 0.044;
        for (var a = 0; a < Math.PI * 2; a += step) {
          if (Math.abs((a % 0.39) - 0.195) < 0.014) continue;
          var pt = bowlPoint(a, rOff);
          // Carve out the entire VIP Box bay cleanly on North Grandstand
          if (pt.z < -49 && pt.z > -72 && Math.abs(pt.x) < 30 && y >= 10 && y <= 20) continue;

          var zone = 'East';
          if (pt.z > 32 && Math.abs(pt.x) < 44) zone = 'South';
          else if (pt.z < -32 && Math.abs(pt.x) < 44) zone = (tNum === 1 ? 'VIP' : 'North');
          else if (pt.x < -44) zone = 'North';

          var cHex = t.color;
          if ((Math.floor(a * 37) + r * 7) % 11 === 0) cHex = 0x1d4ed8;

          fillerSeats.push({
            pos: new THREE.Vector3(pt.x, y, pt.z),
            rotY: Math.atan2(-pt.x, -pt.z),
            baseColor: cHex,
            zone: zone
          });
        }
      }
    });

    // Sculpted Stadium Chair Geometry: Seat Cushion + Tilted Backrest (plus VIP Armrests!)
    var seatPanGeo = new THREE.BoxGeometry(1.38, 0.28, 1.05);
    var seatBackGeo = new THREE.BoxGeometry(1.38, 1.02, 0.24);
    var seatMat = new THREE.MeshStandardMaterial({ roughness: 0.42, metalness: 0.14 });
    var seatCount = Math.max(1, seatRecords.length);

    var interactiveMesh = new THREE.InstancedMesh(seatPanGeo, seatMat, seatCount);
    var interactiveBackMesh = new THREE.InstancedMesh(seatBackGeo, seatMat, seatCount);
    interactiveMesh.castShadow = true;
    interactiveMesh.receiveShadow = true;
    interactiveBackMesh.castShadow = true;
    interactiveBackMesh.receiveShadow = true;

    // VIP Leather Armrests
    var vipRecords = seatRecords.filter(function (r) { return r.zone === 'VIP'; });
    var armGeo = new THREE.BoxGeometry(0.18, 0.56, 1.02);
    var armMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.38, metalness: 0.25 });
    var armMesh = vipRecords.length > 0 ? new THREE.InstancedMesh(armGeo, armMat, vipRecords.length * 2) : null;

    // Filler Bowl Seats: Cushion + Backrest for crisp tiered look
    var fillerGeo = new THREE.BoxGeometry(1.12, 0.24, 0.86);
    var fillerBackGeo = new THREE.BoxGeometry(1.12, 0.72, 0.2);
    var fillerMat = new THREE.MeshStandardMaterial({ roughness: 0.65, metalness: 0.05 });
    var fillerMesh = new THREE.InstancedMesh(fillerGeo, fillerMat, fillerSeats.length);
    var fillerBackMesh = new THREE.InstancedMesh(fillerBackGeo, fillerMat, fillerSeats.length);
    fillerMesh.receiveShadow = true;
    fillerBackMesh.receiveShadow = true;

    var dummy = new THREE.Object3D();
    var dummyBack = new THREE.Object3D();
    var cTmp = new THREE.Color();

    fillerSeats.forEach(function (fs, i) {
      dummy.position.copy(fs.pos);
      dummy.rotation.set(0, fs.rotY, 0);
      dummy.updateMatrix();
      fillerMesh.setMatrixAt(i, dummy.matrix);

      // Backrest sits behind cushion along local -Z
      var backOff = new THREE.Vector3(0, 0.42, -0.35).applyAxisAngle(new THREE.Vector3(0, 1, 0), fs.rotY);
      dummyBack.position.copy(fs.pos).add(backOff);
      dummyBack.rotation.set(-0.14, fs.rotY, 0);
      dummyBack.updateMatrix();
      fillerBackMesh.setMatrixAt(i, dummyBack.matrix);

      cTmp.setHex(fs.baseColor);
      fillerMesh.setColorAt(i, cTmp);
      fillerBackMesh.setColorAt(i, cTmp);
    });
    fillerMesh.instanceMatrix.needsUpdate = true;
    fillerBackMesh.instanceMatrix.needsUpdate = true;
    if (fillerMesh.instanceColor) fillerMesh.instanceColor.needsUpdate = true;
    if (fillerBackMesh.instanceColor) fillerBackMesh.instanceColor.needsUpdate = true;
    scene.add(fillerMesh, fillerBackMesh);

    if (seatRecords.length > 0) {
      var armIdx = 0;
      seatRecords.forEach(function (rec, i) {
        var sx = rec.zone === 'VIP' ? 1.24 : 1.0;
        var sy = rec.zone === 'VIP' ? 1.2 : 1.0;
        dummy.position.copy(rec.pos);
        dummy.rotation.set(0, rec.rotY, 0);
        dummy.scale.set(sx, sy, sx);
        dummy.updateMatrix();
        interactiveMesh.setMatrixAt(i, dummy.matrix);

        var backOff = new THREE.Vector3(0, 0.56 * sy, -0.44 * sx).applyAxisAngle(new THREE.Vector3(0, 1, 0), rec.rotY);
        dummyBack.position.copy(rec.pos).add(backOff);
        dummyBack.rotation.set(-0.15, rec.rotY, 0);
        dummyBack.scale.set(sx, sy, 1.0);
        dummyBack.updateMatrix();
        interactiveBackMesh.setMatrixAt(i, dummyBack.matrix);

        if (armMesh && rec.zone === 'VIP') {
          [-0.86, 0.86].forEach(function (sideX) {
            var aOff = new THREE.Vector3(sideX, 0.34, 0).applyAxisAngle(new THREE.Vector3(0, 1, 0), rec.rotY);
            dummy.position.copy(rec.pos).add(aOff);
            dummy.rotation.set(0, rec.rotY, 0);
            dummy.scale.set(1, 1, 1);
            dummy.updateMatrix();
            armMesh.setMatrixAt(armIdx++, dummy.matrix);
          });
        }
      });
      interactiveMesh.instanceMatrix.needsUpdate = true;
      interactiveBackMesh.instanceMatrix.needsUpdate = true;
      scene.add(interactiveMesh, interactiveBackMesh);
      if (armMesh) {
        armMesh.instanceMatrix.needsUpdate = true;
        armMesh.castShadow = true;
        scene.add(armMesh);
      }
    }

    var hoveredSeatIdx = -1;
    var hoveredZone = null;

    function refreshSeatColors() {
      if (seatRecords.length === 0) return;
      seatRecords.forEach(function (rec, i) {
        if (rec.isSelected) {
          cTmp.setHex(0xff7b00);
        } else if (rec.isBooked) {
          cTmp.setHex(0x64748b);
        } else if (i === hoveredSeatIdx) {
          cTmp.setHex(0xffb703);
        } else if (hoveredZone && rec.zone === hoveredZone) {
          cTmp.setHex(0xf97316);
        } else if (rec.zone === 'VIP') {
          cTmp.setHex(0x1e293b);
        } else if (rec.zone === 'South') {
          cTmp.setHex(0xdc2626);
        } else {
          cTmp.setHex(0x2563eb);
        }
        interactiveMesh.setColorAt(i, cTmp);
        interactiveBackMesh.setColorAt(i, cTmp);
      });
      if (interactiveMesh.instanceColor) interactiveMesh.instanceColor.needsUpdate = true;
      if (interactiveBackMesh.instanceColor) interactiveBackMesh.instanceColor.needsUpdate = true;
    }

    function refreshFillerHighlight(zone) {
      fillerSeats.forEach(function (fs, i) {
        if (zone && fs.zone === zone) {
          cTmp.setHex(0xf97316);
        } else {
          cTmp.setHex(fs.baseColor);
        }
        fillerMesh.setColorAt(i, cTmp);
        fillerBackMesh.setColorAt(i, cTmp);
      });
      if (fillerMesh.instanceColor) fillerMesh.instanceColor.needsUpdate = true;
      if (fillerBackMesh.instanceColor) fillerBackMesh.instanceColor.needsUpdate = true;
    }

    refreshSeatColors();

    /* ----------------------------------------------------------
       6. Camera State, Presets, Drone Descent & Orbit Controls
       ---------------------------------------------------------- */
    var camState = {
      pos: new THREE.Vector3(0, 185, 195),
      look: new THREE.Vector3(0, 4, 0),
      targetPos: new THREE.Vector3(0, 185, 195),
      targetLook: new THREE.Vector3(0, 4, 0),
      isPresetFlying: true,
      yaw: 0,
      pitch: 0.72,
      dist: 268
    };

    function flyTo(pos, look, label) {
      camState.targetPos.copy(pos);
      camState.targetLook.copy(look);
      camState.isPresetFlying = true;
      onCameraChange(label || '');
    }

    function setPreset(presetName, customSeat) {
      if (presetName === 'aerial') {
        flyTo(new THREE.Vector3(0, 195, 185), new THREE.Vector3(0, 0, 0), 'Aerial Park View');
      } else if (presetName === 'inside') {
        flyTo(new THREE.Vector3(-46, 22, 34), new THREE.Vector3(18, 2, -6), '3D Stadium Inside');
      } else if (presetName === 'vip') {
        flyTo(new THREE.Vector3(0, 19.5, -36), new THREE.Vector3(0, 14.5, -62), 'VIP Box & Leather Armchairs');
      } else if (presetName === 'south') {
        flyTo(new THREE.Vector3(0, 26, 16), new THREE.Vector3(0, 6, 62), 'South Stand');
      } else if (presetName === 'north') {
        flyTo(new THREE.Vector3(0, 26, -12), new THREE.Vector3(0, 6, -56), 'North Stand');
      } else if (presetName === 'pov') {
        var targetRec = customSeat || seatRecords.find(function (r) { return r.isSelected; }) || seatRecords[0];
        if (targetRec) {
          // Place eye right at the seat height looking directly toward pitch center
          var eye = targetRec.pos.clone().add(new THREE.Vector3(0, 1.35, 0));
          var pitchLook = new THREE.Vector3(targetRec.pos.x * 0.25, 1.2, 0);
          flyTo(eye, pitchLook, 'View From ' + targetRec.sectionName + ' · Row ' + targetRec.rowLabel + ' Seat ' + targetRec.seatNumber);
        }
      }
    }

    function focusSeat(seatId) {
      var rec = seatRecords.find(function (r) { return r.seatId === String(seatId); });
      if (!rec) return;
      // Drone camera hovers in front of the exact seat facing the stand
      var dirToPitch = new THREE.Vector3(-rec.pos.x, 0, -rec.pos.z).normalize();
      var camP = rec.pos.clone().addScaledVector(dirToPitch, 18).add(new THREE.Vector3(0, 6.5, 0));
      flyTo(camP, rec.pos.clone(), rec.sectionName + ' · Row ' + rec.rowLabel + ' Seat ' + rec.seatNumber);
    }

    function focusStand(sectionName) {
      var z = classifySection(sectionName);
      if (z === 'VIP') setPreset('vip');
      else if (z === 'South') setPreset('south');
      else setPreset('north');
    }

    // Initial aerial entrance
    setPreset(opts.initialPreset || 'aerial');

    /* ----------------------------------------------------------
       7. Raycasting (Hover Stand / Click Stand / Click 3D Seat) & Orbit
       ---------------------------------------------------------- */
    var raycaster = new THREE.Raycaster();
    var pointer = new THREE.Vector2();
    var dragging = false, movedDist = 0, downX = 0, downY = 0, lastX = 0, lastY = 0;

    function updatePointer(e) {
      var rect = renderer.domElement.getBoundingClientRect();
      pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
      pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
    }

    renderer.domElement.addEventListener('pointerdown', function (e) {
      dragging = true;
      movedDist = 0;
      downX = lastX = e.clientX;
      downY = lastY = e.clientY;
      renderer.domElement.setPointerCapture(e.pointerId);
      renderer.domElement.style.cursor = 'grabbing';
    });

    renderer.domElement.addEventListener('pointermove', function (e) {
      if (dragging) {
        var dx = e.clientX - lastX;
        var dy = e.clientY - lastY;
        movedDist += Math.hypot(dx, dy);
        lastX = e.clientX;
        lastY = e.clientY;
        if (movedDist > 4) {
          camState.isPresetFlying = false;
          // Orbit around current targetLook
          var offset = camState.pos.clone().sub(camState.look);
          var r = Math.max(8, offset.length());
          var theta = Math.atan2(offset.x, offset.z) - dx * 0.0055;
          var phi = Math.acos(Math.max(-0.99, Math.min(0.99, offset.y / r))) - dy * 0.0045;
          phi = Math.max(0.14, Math.min(Math.PI / 2 - 0.03, phi));
          camState.pos.set(
            camState.look.x + r * Math.sin(phi) * Math.sin(theta),
            camState.look.y + r * Math.cos(phi),
            camState.look.z + r * Math.sin(phi) * Math.cos(theta)
          );
          camState.targetPos.copy(camState.pos);
        }
        return;
      }

      // Raycast hover when not dragging
      updatePointer(e);
      raycaster.setFromCamera(pointer, camera);

      var hitsSeat = seatRecords.length > 0 ? raycaster.intersectObjects([interactiveMesh, interactiveBackMesh], false) : [];
      if (hitsSeat.length > 0 && hitsSeat[0].instanceId !== undefined) {
        var idx = hitsSeat[0].instanceId;
        var rec = seatRecords[idx];
        if (hoveredSeatIdx !== idx || hoveredZone !== null) {
          hoveredSeatIdx = idx;
          hoveredZone = null;
          refreshFillerHighlight(null);
          refreshSeatColors();
        }
        renderer.domElement.style.cursor = rec.isBooked ? 'not-allowed' : 'pointer';
        onStandHover({
          type: 'seat',
          seat: rec,
          clientX: e.clientX,
          clientY: e.clientY
        });
        return;
      }

      if (hoveredSeatIdx !== -1) {
        hoveredSeatIdx = -1;
        refreshSeatColors();
      }

      var hitsBowl = raycaster.intersectObjects([fillerMesh, fillerBackMesh], false);
      if (hitsBowl.length > 0 && hitsBowl[0].instanceId !== undefined) {
        var fs = fillerSeats[hitsBowl[0].instanceId];
        if (hoveredZone !== fs.zone) {
          hoveredZone = fs.zone;
          refreshFillerHighlight(hoveredZone);
          refreshSeatColors();
        }
        var secMatch = sectionsData.find(function (s) { return classifySection(s.name) === fs.zone; });
        if (secMatch) {
          var availCount = (secMatch.seats || []).filter(function (x) { return !x.is_booked; }).length;
          renderer.domElement.style.cursor = 'pointer';
          onStandHover({
            type: 'stand',
            sectionName: secMatch.name,
            price: parseFloat(secMatch.price || 0),
            available: availCount,
            zone: fs.zone,
            clientX: e.clientX,
            clientY: e.clientY
          });
          return;
        }
      }

      if (hoveredZone !== null) {
        hoveredZone = null;
        refreshFillerHighlight(null);
        refreshSeatColors();
      }
      renderer.domElement.style.cursor = 'grab';
      onStandHover(null);
    });

    renderer.domElement.addEventListener('pointerup', function (e) {
      var wasClick = movedDist < 6;
      dragging = false;
      renderer.domElement.style.cursor = 'grab';
      if (!wasClick) return;

      updatePointer(e);
      raycaster.setFromCamera(pointer, camera);

      var hitsSeat = seatRecords.length > 0 ? raycaster.intersectObjects([interactiveMesh, interactiveBackMesh], false) : [];
      if (hitsSeat.length > 0 && hitsSeat[0].instanceId !== undefined) {
        var rec = seatRecords[hitsSeat[0].instanceId];
        if (mode === 'booking' && !rec.isBooked) {
          rec.isSelected = !rec.isSelected;
          refreshSeatColors();
          onSeatToggle(rec);
        } else if (mode === 'viewer') {
          setPreset('pov', rec);
        }
        return;
      }

      var hitsBowl = raycaster.intersectObjects([fillerMesh, fillerBackMesh], false);
      if (hitsBowl.length > 0 && hitsBowl[0].instanceId !== undefined) {
        var fs = fillerSeats[hitsBowl[0].instanceId];
        focusStand(fs.zone);
      }
    });

    renderer.domElement.addEventListener('pointerleave', function () {
      hoveredSeatIdx = -1;
      hoveredZone = null;
      refreshFillerHighlight(null);
      refreshSeatColors();
      onStandHover(null);
    });

    renderer.domElement.addEventListener('wheel', function (e) {
      e.preventDefault();
      camState.isPresetFlying = false;
      var offset = camState.pos.clone().sub(camState.look);
      var len = offset.length();
      var nextLen = Math.max(6, Math.min(360, len * (1 + e.deltaY * 0.001)));
      offset.setLength(nextLen);
      camState.pos.copy(camState.look).add(offset);
      camState.targetPos.copy(camState.pos);
    }, { passive: false });

    function onResize() {
      var w = host.clientWidth || 900, h = host.clientHeight || 520;
      camera.aspect = w / h;
      camera.updateProjectionMatrix();
      renderer.setSize(w, h);
    }
    global.addEventListener('resize', onResize);

    var rafId = 0;
    function animate() {
      rafId = requestAnimationFrame(animate);
      if (camState.isPresetFlying) {
        camState.pos.lerp(camState.targetPos, 0.075);
        camState.look.lerp(camState.targetLook, 0.085);
        if (camState.pos.distanceTo(camState.targetPos) < 0.08 && camState.look.distanceTo(camState.targetLook) < 0.08) {
          camState.isPresetFlying = false;
        }
      }
      camera.position.copy(camState.pos);
      camera.lookAt(camState.look);
      renderer.render(scene, camera);
    }
    animate();

    return {
      setPreset: setPreset,
      focusSeat: focusSeat,
      focusSeatPov: function (seatId) {
        var rec = seatRecords.find(function (r) { return r.seatId === String(seatId); });
        if (rec) setPreset('pov', rec);
      },
      focusStand: focusStand,
      setSeatSelected: function (seatId, selected) {
        var rec = seatRecords.find(function (r) { return r.seatId === String(seatId); });
        if (rec) {
          rec.isSelected = !!selected;
          refreshSeatColors();
        }
      },
      destroy: function () {
        cancelAnimationFrame(rafId);
        global.removeEventListener('resize', onResize);
        renderer.dispose();
      }
    };
  }

  global.Stadium3D = { create: createStadium3D };
})(window);
