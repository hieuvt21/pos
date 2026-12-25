/* eslint-disable */
// Vẽ thú nuôi bằng vector (nguyên bản, không dùng ảnh). Chuyển từ bản vẽ đã chốt (ban-ve/Pet.dc.html).
// Trả về danh sách hình {d, f, k, w, o, t} trong khung 120×120. Thêm loài mới = thêm một mục ở PAL + phần vẽ riêng.
export function petArt(props) {
  var sp = props.species || 'meo';
  var st = Number(props.stage == null ? 2 : props.stage);
  if (!(st >= 0 && st <= 3)) st = 2;
  var mood = props.mood || 'khoe';
  var size = props.size == null ? 240 : props.size;

  function E(cx, cy, rx, ry) {
    return 'M' + (cx - rx) + ' ' + cy + 'a' + rx + ' ' + ry + ' 0 1 0 ' + (2 * rx) + ' 0a' + rx + ' ' + ry + ' 0 1 0 ' + (-2 * rx) + ' 0Z';
  }
  function star(cx, cy, r) {
    var q = 'Q' + cx + ' ' + cy + ' ';
    return 'M' + cx + ' ' + (cy - r) + q + (cx + r) + ' ' + cy + q + cx + ' ' + (cy + r) + q + (cx - r) + ' ' + cy + q + cx + ' ' + (cy - r) + 'Z';
  }
  function mix(hex, to, t) {
    var a = parseInt(hex.slice(1), 16), b = parseInt(to.slice(1), 16);
    var ch = function (x, sh) { return (x >> sh) & 255; };
    var r = Math.round(ch(a, 16) * (1 - t) + ch(b, 16) * t);
    var g = Math.round(ch(a, 8) * (1 - t) + ch(b, 8) * t);
    var bl = Math.round(ch(a, 0) * (1 - t) + ch(b, 0) * t);
    return '#' + (16777216 + r * 65536 + g * 256 + bl).toString(16).slice(1);
  }

  // Bảng màu từng loài. Thêm loài mới = thêm một mục ở đây + phần vẽ riêng bên dưới.
  var PAL = {
    meo: { body: '#F4A95E', line: '#B8692B', dark: '#DE8A3C', belly: '#FFF0DA', inner: '#F6B3AE', extra: '#B8692B', spot: '#DE8A3C' },
    tho: { body: '#FBF6F0', line: '#BFAE9C', dark: '#E8DDD0', belly: '#FFFFFF', inner: '#F6B8C4', extra: '#E07B93', spot: '#E07B93' },
    cun: { body: '#F3D6A8', line: '#B98A52', dark: '#E2BC84', belly: '#FFF6E6', inner: '#A8703E', extra: '#7A4A26', patch: '#D3A06A', spot: '#A8703E' },
    nhim: { body: '#EDD2A8', line: '#A9794C', dark: '#D9B583', belly: '#FBEBD3', inner: '#8C5B3A', extra: '#6A4127', spot: '#8C5B3A' },
    cu: { body: '#9C93C9', line: '#615A8F', dark: '#7E75B0', belly: '#E9E4F6', inner: '#FFF6E6', extra: '#F2A541', beakK: '#C77C1E', feet: '#F2A541', spot: '#7E75B0' },
    rua: { body: '#A6D88C', line: '#5E9A4A', dark: '#8CC572', belly: '#EAF6D9', inner: '#B8925A', extra: '#7E5F35', shellL: '#D9B87F', spot: '#8CC572' },
    canhcut: { body: '#3F5470', line: '#263548', dark: '#2F4058', belly: '#FFFFFF', inner: '#FFFFFF', extra: '#F2A541', beakK: '#C77C1E', feet: '#F2A541', spot: '#3F5470' },
    soc: { body: '#C98552', line: '#8A5530', dark: '#B06D3D', belly: '#F7E3C6', inner: '#E8B48A', extra: '#7A4A26', tail: '#B8703F', nut: '#B07A45', spot: '#8A5530' },
    gautruc: { body: '#FBFAF6', line: '#8F8F88', dark: '#2E2E2E', belly: '#FFFFFF', inner: '#2E2E2E', extra: '#2E2E2E', spot: '#2E2E2E' },
    cao: { body: '#E8773F', line: '#A94E22', dark: '#C95F2C', belly: '#FFF6EE', inner: '#4A2E24', extra: '#FFF6EE', feet: '#4A2E24', spot: '#C95F2C' },
    raica: { body: '#8E6247', line: '#5C3D2A', dark: '#76503A', belly: '#E9D3BA', inner: '#F6E8D8', extra: '#6FB7D9', shellK: '#3F86A8', spot: '#76503A' },
    rong: { body: '#86D3AC', line: '#3E9A6E', dark: '#5FB88D', belly: '#E9F8DC', inner: '#F2CF62', extra: '#C9A23A', wing: '#5DB98C', spot: '#5FB88D' },
    heo: { body: '#F8BFC8', line: '#C77786', dark: '#EE9FAD', belly: '#FFE6EA', inner: '#E98597', extra: '#C25E72', snout: '#F49CAC', spot: '#EE9FAD' },
    voi: { body: '#A9B8CF', line: '#66779A', dark: '#8C9DBA', belly: '#E4EAF4', inner: '#F2B7C2', extra: '#FFFDF6', spot: '#8C9DBA' },
    ho: { body: '#F5A142', line: '#B5651A', dark: '#3A2B27', belly: '#FFF6E8', inner: '#F6B3AE', extra: '#FFFFFF', spot: '#E0842A' },
    khi: { body: '#A87652', line: '#6E4729', dark: '#8C5E3C', belly: '#F4DDC2', inner: '#F2C9A8', extra: '#F4DDC2', face: '#F6E0C6', spot: '#8C5E3C' },
    ech: { body: '#8FD16A', line: '#4C8E37', dark: '#6DB64C', belly: '#E9F7C9', inner: '#F2A0A8', extra: '#4C8E37', spot: '#5FA544' },
    hamster: { body: '#F2C48D', line: '#B98245', dark: '#E3A964', belly: '#FFF8EE', inner: '#F6B6AE', extra: '#FFF8EE', spot: '#E3A964' },
    cuu: { body: '#FBF6EA', line: '#B8AB92', dark: '#5B4A44', belly: '#FFFFFF', inner: '#F6B8C4', extra: '#EDE4D0', face: '#F3E3CC', spot: '#D9CDB4' },
    bo: { body: '#FFFFFF', line: '#9A9590', dark: '#3A3634', belly: '#FFFFFF', inner: '#F6B8C4', extra: '#F2A9B8', horn: '#F2E2B6', spot: '#3A3634' },
    ngua: { body: '#C98A5A', line: '#8A5530', dark: '#6A3E22', belly: '#F2D9BC', inner: '#E8B48A', extra: '#F2D9BC', spot: '#8A5530' },
    huou: { body: '#F6CF6A', line: '#B88A2A', dark: '#C9823A', belly: '#FFF3D0', inner: '#F2B7A0', extra: '#8A5A2A', spot: '#C9823A' },
    sutu: { body: '#F6C25A', line: '#B8822A', dark: '#D9792A', belly: '#FFF2D6', inner: '#F6B3AE', extra: '#C96A22', spot: '#D9792A' },
    koala: { body: '#A9AEB8', line: '#6E7480', dark: '#3E3A3C', belly: '#E9ECF0', inner: '#F2F3F6', extra: '#E9ECF0', spot: '#8A909C' },
    vit: { body: '#F9D65C', line: '#C9A227', dark: '#EFC13B', belly: '#FFF6D0', inner: '#F29A38', extra: '#C9711E', feet: '#F29A38', spot: '#E9B52E' }
  };
  var MISC = { egg: '#FFF8EC', eggK: '#D6C3A2', nest: '#C99A62', nestB: '#B98A55', nestK: '#8A6236', petal: '#F6A3BE', petalC: '#FBC4D5', petalK: '#D9789B', blush: '#F28E9A' };
  if (!PAL[sp]) sp = 'meo';
  var base = PAL[sp];
  var fade = mood === 'om' ? ['#C9C8BF', 0.45] : mood === 'chet' ? ['#EEF1F5', 0.72] : null;
  var c = {}, m = {};
  Object.keys(base).forEach(function (k) { c[k] = fade ? mix(base[k], fade[0], fade[1]) : base[k]; });
  Object.keys(MISC).forEach(function (k) { m[k] = fade ? mix(MISC[k], fade[0], fade[1]) : MISC[k]; });
  var ink = fade ? mix('#3A2B27', fade[0], fade[1] * 0.6) : '#3A2B27';
  var gop = mood === 'chet' ? 0.62 : 1;
  var s = [1, 0.64, 0.82, 1][st];
  var tf = s === 1 ? '' : 'translate(' + (60 - 60 * s).toFixed(2) + ' ' + (104 - 104 * s).toFixed(2) + ') scale(' + s + ')';
  var out = [], under = [], over = [];
  function mk(d, f, k, w, o, t) { return { d: d, f: f || 'none', k: k || 'none', w: w || 0, o: (o == null ? 1 : o) * gop, t: t }; }
  function add(d, f, k, w, o) { out.push(mk(d, f, k, w, o, tf)); }
  function addFree(d, f, k, w, o) { out.push(mk(d, f, k, w, o, '')); }

  function eyes(x1, x2, y, k, kind) {
    var panda = sp === 'gautruc' && st > 0;
    var line = panda ? '#FFFFFF' : ink;
    [x1, x2].forEach(function (x, i) {
      if (kind === 'open' && panda) {
        add(E(x, y, 3.6 * k, 4.2 * k), '#FFFFFF');
        add(E(x + 0.5 * k, y + 0.6 * k, 2.1 * k, 2.6 * k), ink);
      } else if (kind === 'open') {
        add(E(x, y, 3.8 * k, 4.6 * k), ink);
        add(E(x + 1.3 * k, y - 1.7 * k, 1.3 * k, 1.3 * k), '#FFFFFF');
      } else if (kind === 'half') {
        add('M' + (x - 4 * k) + ' ' + (y + 1) + 'q' + (4 * k) + ' ' + (1.8 * k) + ' ' + (8 * k) + ' 0', 'none', line, 2.4);
        add('M' + (x - 4 * k) + ' ' + (y - 2) + 'h' + (8 * k), 'none', line, 1.4, 0.45);
      } else if (kind === 'squint') {
        var dir = i === 0 ? 1 : -1;
        add('M' + (x - 3 * k * dir) + ' ' + (y - 3 * k) + 'l' + (6 * k * dir) + ' ' + (3 * k) + 'l' + (-6 * k * dir) + ' ' + (3 * k), 'none', line, 2.4);
      } else {
        add('M' + (x - 4 * k) + ' ' + y + 'q' + (4 * k) + ' ' + (3.5 * k) + ' ' + (8 * k) + ' 0', 'none', line, 2.4);
      }
    });
  }
  function mouth(y, kind, cat) {
    if (kind === 'khoe') add(cat ? 'M56 ' + y + 'q2 2.6 4 0q2 2.6 4 0' : 'M56 ' + y + 'q4 4 8 0', 'none', ink, 2.2);
    else if (kind === 'met') add('M57 ' + (y + 1.5) + 'h6', 'none', ink, 2.2);
    else if (kind === 'om') add('M55 ' + (y + 2) + 'q2.5 -2.2 5 0q2.5 2.2 5 0', 'none', ink, 2);
    else add('M58 ' + (y + 1) + 'q2 1.6 4 0', 'none', ink, 2);
  }
  function blush(x1, x2, y, rx) {
    var o = { khoe: 0.55, met: 0.3, ngu: 0.45 }[mood];
    if (!o) return;
    add(E(x1, y, rx, rx * 0.58), m.blush, null, 0, o);
    add(E(x2, y, rx, rx * 0.58), m.blush, null, 0, o);
  }
  function tailStroke(d) { add(d, 'none', c.line, 10); add(d, 'none', c.body, 6); }
  var eyeKind = { khoe: 'open', met: 'half', om: 'squint', chet: 'closed', ngu: 'closed' }[mood] || 'open';
  var shadow = E(60, 107, st === 0 ? 30 : 26 * s, 3.6);
  var BODY = 'M30 80C30 56 44 46 60 46C76 46 90 56 90 80C90 96 78 103 60 103C42 103 30 96 30 80Z';

  if (st === 0) {
    // Trứng trong ổ: ổ đứng yên, trứng lắc lư. Đốm trên trứng mang màu của loài tháng đó.
    under.push(mk(E(60, 98, 32, 8), m.nestB, m.nestK, 2, 1, ''));
    add('M43 82C43 63 51 50 60 50C69 50 77 63 77 82C77 95 70 102 60 102C50 102 43 95 43 82Z', m.egg, m.eggK, 2.2);
    add(E(51, 64, 3.6, 3), c.spot, null, 0, 0.55);
    add(E(69, 69, 4.2, 3.4), c.spot, null, 0, 0.55);
    add(E(55, 93, 3.4, 2.6), c.spot, null, 0, 0.55);
    add(E(70, 89, 2.6, 2.2), c.spot, null, 0, 0.55);
    eyes(53.5, 66.5, 79, 0.75, mood === 'khoe' ? 'closed' : eyeKind);
    blush(48, 72, 86, 3.4);
    mouth(86, mood === 'khoe' ? 'ngu' : mood, false);
    over.push(mk('M27 97C30 108 90 108 93 97C84 103 36 103 27 97Z', m.nest, m.nestK, 2, 1, ''));
    ['M35 100l8 3', 'M49 104l8 -2', 'M65 104l9 -2', 'M80 101l6 -3'].forEach(function (d) { over.push(mk(d, 'none', m.nestK, 1.4, 0.8, '')); });
  } else {
    // Phần phía sau thân
    if (sp === 'meo') {
      tailStroke('M84 94C100 96 106 80 98 68');
      add('M37 62L38 39L54 49Z', c.body, c.line, 2.2);
      add('M83 62L82 39L66 49Z', c.body, c.line, 2.2);
      add('M40.5 55L41 45L49 50Z', c.inner);
      add('M79.5 55L79 45L71 50Z', c.inner);
    } else if (sp === 'tho') {
      add(E(90, 93, 7, 6.5), c.belly, c.line, 2);
      add('M46 52C40 30 40 14 47 12C54 14 54 32 52 52Z', c.body, c.line, 2.2);
      add('M74 52C80 30 80 14 73 12C66 14 66 32 68 52Z', c.body, c.line, 2.2);
      add('M47.5 48C44 32 45 20 47.5 18C50 20 50.5 34 50 48Z', c.inner);
      add('M72.5 48C76 32 75 20 72.5 18C70 20 69.5 34 70 48Z', c.inner);
    } else if (sp === 'cun') {
      tailStroke('M86 90C96 90 102 82 100 72');
    } else if (sp === 'nhim') {
      var pts = [], n = 9, a0 = 186, a1 = 354;
      for (var i = 0; i <= 2 * n; i++) {
        var a = (a0 + (a1 - a0) * i / (2 * n)) * Math.PI / 180;
        var r = i % 2 ? 47 : 31;
        pts.push((60 + r * Math.cos(a)).toFixed(1) + ' ' + (84 + r * Math.sin(a)).toFixed(1));
      }
      add('M' + pts.join('L') + 'L60 92Z', c.inner, c.extra, 2);
      add(E(42, 55, 5, 4.5), c.dark, c.line, 1.8);
      add(E(78, 55, 5, 4.5), c.dark, c.line, 1.8);
    } else if (sp === 'cu') {
      add('M36 58L33 38L50 50Z', c.body, c.line, 2.2);
      add('M84 58L87 38L70 50Z', c.body, c.line, 2.2);
    } else if (sp === 'rua') {
      add('M86 97L96 99L87 103Z', c.body, c.line, 1.6);
    } else if (sp === 'soc') {
      add('M80 99C102 101 114 84 108 64C104 50 88 44 81 55C90 57 95 64 92 73C89 82 80 86 80 99Z', c.tail, c.line, 2.2);
      add('M88 92C100 90 106 80 103 68', 'none', c.inner, 3, 0.8);
      add('M39 55C34 45 37 37 44 39C49 41 50 48 48 54Z', c.body, c.line, 2);
      add('M81 55C86 45 83 37 76 39C71 41 70 48 72 54Z', c.body, c.line, 2);
      add(E(43.5, 47, 2.2, 3.4), c.inner);
      add(E(76.5, 47, 2.2, 3.4), c.inner);
    } else if (sp === 'gautruc') {
      add(E(39, 52, 8.5, 8.5), c.dark);
      add(E(81, 52, 8.5, 8.5), c.dark);
    } else if (sp === 'cao') {
      add('M82 98C100 102 112 90 109 72C107 62 99 58 94 62C99 70 98 80 92 86C88 90 84 92 82 98Z', c.body, c.line, 2.2);
      add('M109 72C107 62 99 58 94 62C97 65 98 69 99 73C102 74 106 74 109 72Z', '#FFFFFF', c.line, 1.6);
      add('M35 64L36 34L55 50Z', c.body, c.line, 2.2);
      add('M85 64L84 34L65 50Z', c.body, c.line, 2.2);
      add('M35.6 44L36 34L43 40Z', c.inner);
      add('M84.4 44L84 34L77 40Z', c.inner);
    } else if (sp === 'raica') {
      tailStroke('M84 96C98 100 108 96 110 88');
      add(E(38, 57, 5, 5), c.dark, c.line, 1.8);
      add(E(82, 57, 5, 5), c.dark, c.line, 1.8);
    } else if (sp === 'heo') {
      add('M86 92c8 -2 10 -9 5 -10c-4 -1 -5 5 0 6c4 1 7 -2 7 -5', 'none', c.line, 2.2);
      add('M38 58L34 40L52 49Z', c.body, c.line, 2.2);
      add('M82 58L86 40L68 49Z', c.body, c.line, 2.2);
      add('M40 53L38 45L47 49Z', c.inner);
      add('M80 53L82 45L73 49Z', c.inner);
    } else if (sp === 'voi') {
      add('M86 94C94 96 98 92 98 86', 'none', c.line, 2.2);
      add('M98 86l2 -3M98 86l3 1', 'none', c.line, 1.6);
      add('M40 56C26 48 14 56 16 72C18 84 30 88 38 80Z', c.body, c.line, 2.2);
      add('M80 56C94 48 106 56 104 72C102 84 90 88 82 80Z', c.body, c.line, 2.2);
      add('M37 61C28 57 21 62 22 72C23 79 30 82 35 77Z', c.inner, null, 0, 0.8);
      add('M83 61C92 57 99 62 98 72C97 79 90 82 85 77Z', c.inner, null, 0, 0.8);
    } else if (sp === 'ho') {
      tailStroke('M84 94C98 96 106 88 104 74');
      ['M103 84l-6 1', 'M104 78l-6 0'].forEach(function (d) { add(d, 'none', c.dark, 2.2); });
      add(E(40, 52, 7.5, 7.5), c.body, c.line, 2.2);
      add(E(80, 52, 7.5, 7.5), c.body, c.line, 2.2);
      add(E(40, 52.5, 4, 4), c.dark);
      add(E(80, 52.5, 4, 4), c.dark);
    } else if (sp === 'khi') {
      add('M84 96C100 98 108 86 102 76C98 70 92 74 95 79', 'none', c.line, 7);
      add('M84 96C100 98 108 86 102 76C98 70 92 74 95 79', 'none', c.body, 3.6);
      add(E(30, 70, 8.5, 9), c.body, c.line, 2.2);
      add(E(90, 70, 8.5, 9), c.body, c.line, 2.2);
      add(E(30.5, 70, 5, 5.6), c.inner);
      add(E(89.5, 70, 5, 5.6), c.inner);
    } else if (sp === 'ech') {
      add(E(46, 50, 10, 9.5), c.body, c.line, 2.2);
      add(E(74, 50, 10, 9.5), c.body, c.line, 2.2);
    } else if (sp === 'hamster') {
      add(E(42, 52, 6.5, 6), c.body, c.line, 2.2);
      add(E(78, 52, 6.5, 6), c.body, c.line, 2.2);
      add(E(42, 52.5, 3.6, 3.2), c.inner);
      add(E(78, 52.5, 3.6, 3.2), c.inner);
    } else if (sp === 'cuu') {
      var wl = [];
      for (var wi = 0; wi < 14; wi++) { var wa = wi / 14 * Math.PI * 2; wl.push([60 + Math.cos(wa) * 32, 78 + Math.sin(wa) * 27]); }
      wl.forEach(function (v) { add(E(v[0], v[1], 8.5, 8.5), c.body, c.line, 2); });
      add(E(33, 66, 7, 3.6), c.dark); add(E(87, 66, 7, 3.6), c.dark);
    } else if (sp === 'bo') {
      add('M86 94C94 96 98 90 96 82', 'none', c.line, 2); add(E(96, 81, 2.4, 3), c.dark);
      add('M44 52C42 44 44 40 48 40C48 44 48 48 50 50Z', c.horn, '#B8A27A', 1.6);
      add('M76 52C78 44 76 40 72 40C72 44 72 48 70 50Z', c.horn, '#B8A27A', 1.6);
      add(E(31, 62, 8, 4.4), c.body, c.line, 2); add(E(89, 62, 8, 4.4), c.body, c.line, 2);
      add(E(31.5, 62, 4.6, 2.2), c.inner); add(E(88.5, 62, 4.6, 2.2), c.inner);
    } else if (sp === 'ngua') {
      tailStroke('M84 94C98 98 106 92 104 80');
      add('M104 80C110 84 110 94 104 98C106 92 104 86 100 84Z', c.dark, c.dark, 1);
      add('M41 56L39 38L52 48Z', c.body, c.line, 2.2); add('M79 56L81 38L68 48Z', c.body, c.line, 2.2);
      add('M42.5 51L41.5 43L48 47.6Z', c.inner); add('M77.5 51L78.5 43L72 47.6Z', c.inner);
    } else if (sp === 'huou') {
      add('M86 94C94 94 98 90 97 82', 'none', c.line, 2); add(E(97, 81, 2, 2.6), c.extra);
      add('M50 50V36M70 50V36', 'none', c.dark, 3.4);
      add(E(50, 35, 3.4, 3.4), c.extra); add(E(70, 35, 3.4, 3.4), c.extra);
      add(E(33, 58, 7.5, 4), c.body, c.line, 2); add(E(87, 58, 7.5, 4), c.body, c.line, 2);
      add(E(33.5, 58, 4.4, 2), c.inner); add(E(86.5, 58, 4.4, 2), c.inner);
    } else if (sp === 'sutu') {
      tailStroke('M84 96C98 98 106 92 104 82'); add(E(104, 80, 3.6, 4), c.extra, c.extra, 1);
      var mn = [];
      for (var mi = 0; mi < 16; mi++) { var ma = mi / 16 * Math.PI * 2; mn.push((60 + Math.cos(ma) * 34).toFixed(1) + ' ' + (72 + Math.sin(ma) * 30).toFixed(1)); }
      mn.forEach(function (v) { var xy = v.split(' '); add(E(+xy[0], +xy[1], 9, 9), c.dark, c.extra, 1.6); });
      add(E(43, 51, 6, 6), c.body, c.line, 2); add(E(77, 51, 6, 6), c.body, c.line, 2);
      add(E(43, 51.5, 3.2, 3.2), c.inner); add(E(77, 51.5, 3.2, 3.2), c.inner);
    } else if (sp === 'koala') {
      add(E(33, 54, 13, 12), c.body, c.line, 2.2); add(E(87, 54, 13, 12), c.body, c.line, 2.2);
      add(E(33, 55, 8, 7.4), c.inner); add(E(87, 55, 8, 7.4), c.inner);
    } else if (sp === 'vit') {
      add('M86 90L97 84L93 95Z', c.body, c.line, 2);
    } else if (sp === 'rong') {
      tailStroke('M84 95C100 99 110 90 107 76');
      add('M104 79L107 66L112 78Z', c.inner, c.line, 1.6);
      add('M38 68C26 62 18 52 15 41C21 45 25 45 28 43C28 49 31 52 34 52C33 57 35 61 39 61Z', c.wing, c.line, 2);
      add('M82 68C94 62 102 52 105 41C99 45 95 45 92 43C92 49 89 52 86 52C87 57 85 61 81 61Z', c.wing, c.line, 2);
      add('M45 53L42 37L52 47Z', c.inner, c.extra, 1.8);
      add('M75 53L78 37L68 47Z', c.inner, c.extra, 1.8);
    }

    // Thân
    if (sp === 'rua') add(BODY, c.inner, c.extra, 2.4);
    else add(BODY, c.body, c.line, 2.4);
    if (sp !== 'canhcut' && sp !== 'cao' && sp !== 'rua' && sp !== 'khi' && sp !== 'hamster' && sp !== 'bo' && sp !== 'cuu') add(E(60, 89, 17, 11), c.belly);

    // Phần phía trước thân
    if (sp === 'meo') ['M55 50v6', 'M60 48.5v7', 'M65 50v6'].forEach(function (d) { add(d, 'none', c.dark, 2.4); });
    if (sp === 'cun') {
      add(E(72, 71, 8, 8), c.patch);
      add('M42 49C32 48 25 58 27 72C28 79 35 80 38 74C41 67 44 58 46 52Z', c.inner, c.extra, 2);
      add('M78 49C88 48 95 58 93 72C92 79 85 80 82 74C79 67 76 58 74 52Z', c.inner, c.extra, 2);
    }
    if (sp === 'cu') {
      add('M31 76C23 84 25 96 34 99C37 91 37 83 31 76Z', c.dark, c.line, 2);
      add('M89 76C97 84 95 96 86 99C83 91 83 83 89 76Z', c.dark, c.line, 2);
      ['M52 90q3 2.6 6 0', 'M62 90q3 2.6 6 0', 'M57 96q3 2.6 6 0'].forEach(function (d) { add(d, 'none', c.dark, 1.6); });
      add(E(48, 72, 9.5, 9.5), c.inner, c.line, 1.6);
      add(E(72, 72, 9.5, 9.5), c.inner, c.line, 1.6);
    }
    if (sp === 'rua') {
      add('M51 92L60 88L69 92L69 98L60 102L51 98Z', c.shellL, c.extra, 1.6);
      add('M35 82C40 89 44 93 50 95', 'none', c.extra, 1.6);
      add('M85 82C80 89 76 93 70 95', 'none', c.extra, 1.6);
      add('M44 51C47 55 49 56 52 57', 'none', c.extra, 1.4, 0.7);
      add('M76 51C73 55 71 56 68 57', 'none', c.extra, 1.4, 0.7);
      add(E(60, 71, 21, 17), c.body, c.line, 2.2);
    }
    if (sp === 'canhcut') {
      add('M60 58C50 54 37 60 37 75C37 92 47 101 60 101C73 101 83 92 83 75C83 60 70 54 60 58Z', c.belly);
      add('M31 72C21 80 21 92 27 97C32 91 34 82 31 72Z', c.dark, c.line, 2);
      add('M89 72C99 80 99 92 93 97C88 91 86 82 89 72Z', c.dark, c.line, 2);
    }
    if (sp === 'gautruc') {
      add('M41 76C38 68 44 62 51 65C56 67 56 76 51 79C47 81 43 80 41 76Z', c.dark);
      add('M79 76C82 68 76 62 69 65C64 67 64 76 69 79C73 81 77 80 79 76Z', c.dark);
      add(E(33, 87, 6, 9), c.dark);
      add(E(87, 87, 6, 9), c.dark);
    }
    if (sp === 'cao') add('M34 76C42 72 52 74 60 81C68 74 78 72 86 76C84 92 72 101 60 101C48 101 36 92 34 76Z', c.extra);
    if (sp === 'raica') {
      add('M38 74C38 64 48 60 60 60C72 60 82 64 82 74C82 84 72 88 60 88C48 88 38 84 38 74Z', c.belly, null, 0, 0.9);
      add(E(60, 80, 9, 6), c.inner);
    }
    if (sp === 'rong') { add('M49 86h22', 'none', c.dark, 1.4, 0.7); add('M51 92h18', 'none', c.dark, 1.4, 0.7); }
    if (sp === 'vit') {
      add('M31 78C24 84 27 94 34 95C36 89 35 83 31 78Z', c.dark, c.line, 2);
      add('M89 78C96 84 93 94 86 95C84 89 85 83 89 78Z', c.dark, c.line, 2);
      add('M58 47C56 41 58 38 61 38', 'none', c.line, 2.2);
      add('M62 47C63 42 66 40 68 41', 'none', c.line, 2.2);
    }
    if (sp === 'heo') {
      add(E(48, 64, 3, 2), c.dark, null, 0, 0.6);
    }
    if (sp === 'ho') {
      ['M60 48v7', 'M53 49.5l1.5 5', 'M67 49.5l-1.5 5', 'M31 70h7', 'M30.5 76h6', 'M89 70h-7', 'M89.5 76h-6', 'M36 92l6 -2', 'M84 92l-6 -2'].forEach(function (d) { add(d, 'none', c.dark, 2.6); });
      add('M44 80C44 73 52 71 60 74C68 71 76 73 76 80C76 86 68 88 60 86C52 88 44 86 44 80Z', c.extra);
    }
    if (sp === 'khi') {
      add(E(60, 91, 15, 10), c.belly);
      add('M60 62C54 56 40 58 40 70C40 80 48 87 60 87C72 87 80 80 80 70C80 58 66 56 60 62Z', c.face, c.line, 1.2);
    }
    if (sp === 'ech') {
      [[40, 70], [80, 70], [44, 92], [77, 93]].forEach(function (v, i) { add(E(v[0], v[1], i < 2 ? 3 : 3.6, i < 2 ? 2.4 : 2.8), c.spot, null, 0, 0.7); });
    }
    if (sp === 'hamster') {
      add('M60 58C48 58 36 66 36 80C36 94 46 101 60 101C74 101 84 94 84 80C84 66 72 58 60 58Z', c.belly);
      add(E(40, 80, 9, 7.5), c.belly, c.line, 1.2);
      add(E(80, 80, 9, 7.5), c.belly, c.line, 1.2);
      add(E(54, 90, 3.6, 3), c.dark);
      add(E(66, 90, 3.6, 3), c.dark);
    }
    if (sp === 'cuu') add('M60 54C50 54 43 61 43 72C43 82 50 88 60 88C70 88 77 82 77 72C77 61 70 54 60 54Z', c.face, c.line, 1.4);
    if (sp === 'bo') { add('M34 70C40 62 50 64 48 74C46 82 36 82 34 70Z', c.dark); add('M78 86C84 82 90 88 86 96C82 100 74 96 78 86Z', c.dark); add(E(46, 96, 4, 3), c.dark); }
    if (sp === 'ngua') { add('M48 52C50 44 56 40 60 42C64 40 70 44 72 52C68 48 64 50 60 52C56 50 52 48 48 52Z', c.dark); add('M56 46C58 54 62 56 66 52', 'none', c.dark, 3); }
    if (sp === 'huou') { [[40, 90, 4], [80, 92, 4.4], [70, 58, 3.6], [44, 62, 3.2], [60, 98, 3]].forEach(function (v) { add(E(v[0], v[1], v[2], v[2] * 0.85), c.dark, null, 0, 0.85); }); }
    if (sp === 'koala') add(E(60, 92, 13, 9), c.belly);
    var feet = c.feet || c.dark;
    add(E(47, 102, 7, 3.6), feet, c.line, 1.6);
    add(E(73, 102, 7, 3.6), feet, c.line, 1.6);
    // Đồ cầm trên tay
    if (sp === 'soc') {
      add(E(60, 95, 5.5, 6), c.nut, c.extra, 1.4);
      add('M53.5 91C54 86 66 86 66.5 91Z', c.extra);
      add('M60 86.5v-2.5', 'none', c.extra, 1.6);
      add(E(53, 92, 3.5, 3), c.dark);
      add(E(67, 92, 3.5, 3), c.dark);
    }
    if (sp === 'raica') {
      add('M53 97C53 90 67 90 67 97Z', c.extra, c.shellK, 1.4);
      ['M60 91v6', 'M56 92l1.5 5', 'M64 92l-1.5 5'].forEach(function (d) { add(d, 'none', c.shellK, 1); });
      add(E(52.5, 95, 3.5, 3), c.dark);
      add(E(67.5, 95, 3.5, 3), c.dark);
    }

    // Mặt
    if (sp === 'ech') eyes(46, 74, 50, st === 1 ? 1.18 : 1, eyeKind);
    else eyes(48, 72, sp === 'khi' ? 71 : 72, st === 1 ? 1.18 : 1, eyeKind);
    blush(42, 78, 81, 4.2);
    var beak = sp === 'cu' || sp === 'canhcut' || sp === 'vit';
    if (sp === 'cu' || sp === 'canhcut') add(sp === 'cu' ? 'M56.5 80L63.5 80L60 86Z' : 'M56 79L64 79L60 84.5Z', c.extra, c.beakK, 1.2);
    if (sp === 'vit') add('M51 78C51 74.5 69 74.5 69 78C69 82 65 84.5 60 84.5C55 84.5 51 82 51 78Z', c.inner, c.extra, 1.4);
    if (sp === 'meo') add('M58.5 77h3l-1.5 1.9Z', '#E07B83', '#E07B83', 1);
    if (sp === 'tho') add('M58 77h4l-2 2.4Z', c.extra, c.extra, 1);
    if (sp === 'nhim' || sp === 'cun' || sp === 'gautruc' || sp === 'cao') add(E(60, 77.5, 3.2, 2.4), sp === 'gautruc' ? c.dark : ink);
    if (sp === 'raica') add('M57 76.5h6l-3 3Z', ink, ink, 1);
    if (sp === 'rong') { add(E(57, 77.5, 0.9, 0.9), c.line); add(E(63, 77.5, 0.9, 0.9), c.line); }
    if (sp === 'heo') { add(E(60, 79, 8, 5.6), c.snout, c.line, 1.8); add(E(57, 79, 1.3, 1.9), c.extra); add(E(63, 79, 1.3, 1.9), c.extra); }
    if (sp === 'voi') {
      add('M54 74C54 84 54 92 50 97C48 100 51 102 54 100C60 94 62 86 64 74Z', c.body, c.line, 2.2);
      ['M55 82h7', 'M54.5 88h6'].forEach(function (d) { add(d, 'none', c.line, 1.2, 0.6); });
      add('M44 84C42 88 42 91 44 93', 'none', c.extra, 3.4);
      add('M76 84C78 88 78 91 76 93', 'none', c.extra, 3.4);
    }
    if (sp === 'ho') add('M57.5 76.5h5l-2.5 2.6Z', '#E07B83', '#E07B83', 1);
    if (sp === 'cuu') add('M57.5 77h5l-2.5 2.4Z', '#B87A82', '#B87A82', 1);
    if (sp === 'bo' || sp === 'ngua') { add(E(60, 80, 11, 6.4), c.extra, c.line, 1.4); add(E(56, 79.4, 1.3, 1.6), c.line); add(E(64, 79.4, 1.3, 1.6), c.line); }
    if (sp === 'huou') add(E(60, 79, 9, 5.4), c.belly, c.line, 1.2);
    if (sp === 'sutu') { add(E(60, 79, 9, 6), c.belly); add('M57 76.5h6l-3 3Z', '#7A4A3A', '#7A4A3A', 1); }
    if (sp === 'koala') add(E(60, 77.5, 5, 6), c.dark);
    if (sp === 'khi') add('M57 77h6', 'none', c.line, 1.6);
    if (sp === 'hamster') add('M58.5 76.5h3l-1.5 1.9Z', '#E07B83', '#E07B83', 1);
    if (sp === 'ech') {
      if (mood === 'khoe') add('M44 76q16 10 32 0', 'none', ink, 2.2);
      else mouth(79, mood, false);
    } else if (sp === 'heo' || sp === 'bo' || sp === 'ngua') mouth(sp === 'heo' ? 86 : 88, mood, false);
    else if (sp === 'koala') mouth(85, mood, false);
    else if (sp === 'voi') { /* vòi che miệng */ }
    else if (!beak) mouth(81, mood, sp === 'meo' || sp === 'ho' || sp === 'hamster');
    if (sp === 'ho' || sp === 'hamster') ['M36 78h-8', 'M36 82l-7 2', 'M84 78h8', 'M84 82l7 2'].forEach(function (d) { add(d, 'none', c.line, 1.3, 0.6); });
    if (sp === 'meo') ['M35 78h-8', 'M35 82l-7 2', 'M85 78h8', 'M85 82l7 2'].forEach(function (d) { add(d, 'none', c.line, 1.4, 0.7); });
    if (sp === 'raica') ['M49 80h-9', 'M71 80h9'].forEach(function (d) { add(d, 'none', c.line, 1.2, 0.6); });

    // Giai đoạn
    if (st === 1) {
      add('M36 98L41 91L46 97L51 90L56 96L60 89L64 96L69 90L74 97L79 91L84 98C83 107 37 107 36 98Z', m.egg, m.eggK, 2);
      add(E(47, 101, 2.6, 2), c.spot, null, 0, 0.5);
      add(E(72, 102, 3, 2.2), c.spot, null, 0, 0.5);
    }
    if (st === 3) {
      add('M60 48C52 45 47 38 47 31C54 32 58 39 60 48Z', m.petal, m.petalK, 1.6);
      add('M60 48C68 45 73 38 73 31C66 32 62 39 60 48Z', m.petal, m.petalK, 1.6);
      add('M60 48C55 41 55 32 60 26C65 32 65 41 60 48Z', m.petalC, m.petalK, 1.6);
    }
  }

  // Tình trạng
  if (mood === 'met') add('M90 54C90 54 85 61 85 64a5 5 0 0 0 10 0C95 61 90 54 90 54Z', '#A6D8F4', '#5FA8D6', 1.4);
  if (mood === 'om') add('M47 40h26a4 4 0 0 1 4 4v5a4 4 0 0 1 -4 4h-26a4 4 0 0 1 -4 -4v-5a4 4 0 0 1 4 -4Z', '#BFE3F8', '#6FAED6', 1.8);
  if (mood === 'chet') add(E(60, st === 0 ? 42 : sp === 'tho' ? 7 : 30, 13, 3.6), 'none', '#E2B84F', 2.4, 1.4);
  if (mood === 'ngu') { add('M88 38h7l-7 8h7', 'none', '#6C7FA0', 2.2); add('M99 26h5l-5 6h5', 'none', '#6C7FA0', 1.8); }
  if (st === 3 && mood === 'khoe') {
    addFree(star(16, 46, 6), '#F2C14E');
    addFree(star(108, 28, 5), '#F2C14E');
    addFree(star(103, 58, 3.2), '#F2C14E');
  }

  var NAMES = { cuu: 'Cừu non', bo: 'Bò sữa', ngua: 'Ngựa con', huou: 'Hươu cao cổ', sutu: 'Sư tử con', koala: 'Koala', heo: 'Heo con', voi: 'Voi con', ho: 'Hổ con', khi: 'Khỉ con', ech: 'Ếch', hamster: 'Chuột hamster', meo: 'Mèo', tho: 'Thỏ', cun: 'Cún', nhim: 'Nhím', cu: 'Cú', rua: 'Rùa', canhcut: 'Chim cánh cụt', soc: 'Sóc', gautruc: 'Gấu trúc', cao: 'Cáo', raica: 'Rái cá', rong: 'Rồng con', vit: 'Vịt con' };
  var stName = ['Trứng', 'Thú con', 'Thú nhỡ', 'Trưởng thành'][st];
  var mdName = { khoe: 'khỏe', met: 'mệt', om: 'ốm', chet: 'đã chết', ngu: 'đang ngủ' }[mood] || '';
  var anim = props.jump ? 'pa-jump' : props.still ? '' : st === 0 && mood === 'khoe' ? 'pa-wobble' : 'pa-' + mood;
  return {
    px: size + 'px',
    label: (st === 0 ? stName : NAMES[sp] + ', ' + stName) + ', ' + mdName,
    shadow: shadow,
    anim: anim,
    delay: props.delay || '0s',
    under: under,
    shapes: out,
    over: over
  };
}

/**
 * Hai quả bóng bay sinh nhật (25/12/2026, #163) trong khung 120×120, vẽ sau thân thú; phần bóng nằm trên mép khung (y âm) nên svg cần overflow visible.
 * Thu nhỏ theo giai đoạn giống thân thú (quanh điểm chân 60, 104) để dây luôn buộc vào thân; trứng (giai đoạn 0) thì dây buộc xuống tổ.
 * `fit` (thẻ thú trang Chấm công): bóng thu nhỏ quanh chỗ buộc dây để đỉnh bóng không vượt quá mép trên khung (y ≥ -4), không đè thẻ phía trên.
 * Trả về { shapes, origin }: origin là chỗ buộc dây (tâm đung đưa).
 */
export function balloonShapes(stage, fit) {
  var egg = stage === 0;
  var s = [1, 0.64, 0.82, 1][stage] || 1;
  var oy = egg ? 100 : 50;
  var tx = 60 + 17 * s, ty = 104 - (104 - oy) * s; // chỗ buộc dây sau khi thu theo giai đoạn
  var top = 104 - 146 * s; // đỉnh bóng sau khi thu theo giai đoạn
  var k = fit && top < -4 ? (ty + 4) / (ty - top) : 1;
  var tf = s === 1 ? '' : 'translate(' + (60 - 60 * s).toFixed(2) + ' ' + (104 - 104 * s).toFixed(2) + ') scale(' + s + ')';
  if (k < 1) tf = 'translate(' + (tx - tx * k).toFixed(2) + ' ' + (ty - ty * k).toFixed(2) + ') scale(' + k.toFixed(3) + ') ' + tf;
  tf = tf.trim() || undefined;
  var oval = function (cx, cy, rx, ry) { return 'M' + (cx - rx) + ' ' + cy + 'a' + rx + ' ' + ry + ' 0 1 0 ' + 2 * rx + ' 0a' + rx + ' ' + ry + ' 0 1 0 ' + -2 * rx + ' 0Z'; };
  var list = [
    { d: egg ? 'M70 100 Q70 30 66 -14' : 'M70 48 Q70 16 66 -14', f: 'none', k: '#8A8A8A', w: 1.2, o: 1 },
    { d: oval(66, -28, 11, 14), f: '#FFC83D', k: '#C99A1E', w: 1.6, o: 1 },
    { d: 'M63 -14h6l-3 4Z', f: '#C99A1E', k: 'none', w: 0, o: 1 },
    { d: egg ? 'M84 100 Q92 40 96 -6' : 'M84 52 Q92 20 96 -6', f: 'none', k: '#8A8A8A', w: 1.2, o: 1 },
    { d: oval(96, -22, 13, 16), f: '#FF5C7A', k: '#C23A55', w: 1.6, o: 1 },
    { d: oval(91, -28, 3.6, 5), f: '#FFF', k: 'none', w: 0, o: 0.6 },
    { d: 'M93 -6h6l-3 4Z', f: '#C23A55', k: 'none', w: 0, o: 1 }
  ];
  list.forEach(function (b) { b.t = tf; });
  return { shapes: list, origin: tx.toFixed(1) + 'px ' + ty.toFixed(1) + 'px' };
}
