/* eslint-disable */
// Vẽ cây may mắn (đào, mai, quất, lan hồ điệp, cúc mâm xôi, bưởi, kim tiền, trúc phú quý, hoa giấy, sung, lộc vừng, mẫu đơn, tùng, lựu, kim ngân, hoa hồng, cam, xương rồng) bằng vector. Chuyển từ bản vẽ đã chốt (ban-ve/CayTet.dc.html).
// Trả về các lớp hình {d, f, k, w, o} trong khung 120×120. Thêm cây mới = thêm một mục ở PAL + phần vẽ.
export function treeArt(props) {
  var tr = props.tree || 'dao';
  var st = Number(props.stage == null ? 4 : props.stage);
  if (!(st >= 0 && st <= 4)) st = 4;
  var size = props.size == null ? 240 : props.size;

  // Bảng màu từng cây. Thêm cây mới = thêm một mục ở đây + phần vẽ tán/hoa bên dưới.
  var PAL = {
    dao: { name: 'Đào', petal: '#F7A6BC', petalL: '#FFD3DF', petalK: '#D9668A', center: '#C83E66', bud: '#EE7C9C', calyx: '#7A3A2C', trunk: '#5E372A', trunkK: '#3A2018', trunkL: '#8A5A44', leaf: '#8CC65A', leafK: '#5A8F34', pot: '#F5F8FC', potK: '#4F6FA6', potD: '#DDE6F2', potP: '#3F64A8', tag: '#F7A6BC' },
    mai: { name: 'Mai', petal: '#FFD43F', petalL: '#FFEB9A', petalK: '#D99A0C', center: '#E8781A', bud: '#F5B92A', calyx: '#5E8E3A', trunk: '#6A4E3E', trunkK: '#40291D', trunkL: '#957461', leaf: '#9BCB5C', leafK: '#5F8F35', pot: '#C9362D', potK: '#82201A', potD: '#A82A22', potP: '#F2C14E', tag: '#FFD43F' },
    quat: { name: 'Quất', fruit: '#FF9B21', fruitK: '#C2650E', fruitL: '#FFC36B', green: '#C9E27A', trunk: '#6A4A35', trunkK: '#40291D', trunkL: '#957461', leaf: '#3E9150', leafK: '#26633A', leafL: '#63B067', leafH: '#8FD07A', pot: '#2F5E9E', potK: '#1C3C6A', potD: '#264E86', potP: '#F2C14E', tag: '#FF9B21' },
    lan: { name: 'Lan hồ điệp', petal: '#E86CB8', petalL: '#FBD0EA', petalK: '#A63680', vein: '#C24A9C', center: '#9C1F6E', lip: '#A3206F', bud: '#EAA2D0', leaf: '#3F8F4E', leafK: '#286036', leafL: '#7CC27A', stake: '#C9A46A', pot: '#FBFAF6', potK: '#B8902C', potD: '#ECE4D2', potP: '#D9A93A' },
    cuc: { name: 'Cúc mâm xôi', petal: '#FFCB2E', petalL: '#FFE58A', petalD: '#EFA816', petalK: '#C98A0A', center: '#E07A10', bud: '#C7D65A', budK: '#7E9A2E', leaf: '#4E9A3E', leafK: '#2F6A2A', leafL: '#74B656', leafH: '#A6D67A', pot: '#3E8A6A', potK: '#22563F', potD: '#2F7056', potP: '#F2C14E' },
    kimtien: { name: 'Kim tiền', leaf: '#3E8E4A', leafK: '#1D5229', pot: '#FBF7EC', potK: '#B8902C', potD: '#EDE3CC', potP: '#D9A93A' },
    truc: { name: 'Trúc phú quý', leaf: '#5FB255', leafK: '#2A6B31', pot: '#6FB3A4', potK: '#2F6E62', potD: '#5A9C8E', potP: '#F4F1EA' },
    hoagiay: { name: 'Hoa giấy', petal: '#C2188A', petalL: '#EC6BC0', petalK: '#7A0E56', vein: '#9A1270', center: '#FFF6DE', bud: '#E46BAA', calyx: '#6F8F3A', trunk: '#6A4A3A', trunkK: '#3E271C', trunkL: '#9A7562', leaf: '#6DB050', leafK: '#3F7A2C', pot: '#6B3A7A', potK: '#3F1F4A', potD: '#57306A', potP: '#F2C14E', bract: true },
    sung: { name: 'Sung', fruit: '#B8344E', fruitK: '#701A2C', fruitL: '#E9788E', green: '#A9C95C', trunk: '#7A6250', trunkK: '#45352A', trunkL: '#A68F7C', leaf: '#3F9450', leafK: '#25603A', leafL: '#5EAE62', leafH: '#9AD486', pot: '#8A5A2E', potK: '#4E3016', potD: '#734A24', potP: '#F2C14E' },
    locvung: { name: 'Lộc vừng', petal: '#E0303F', petalL: '#FF8A8F', petalK: '#9E1424', center: '#F7D25C', bud: '#E85A66', calyx: '#5F8A3A', trunk: '#5A4433', trunkK: '#35261B', trunkL: '#8A705C', leaf: '#4FA24A', leafK: '#2E6B2C', pot: '#2F6B55', potK: '#1C4536', potD: '#275A47', potP: '#E9C46A', tassel: true },
    maudon: { name: 'Mẫu đơn', petal: '#F06C9B', petalL: '#FFC2D8', petalD: '#C93C72', petalK: '#A82E5E', center: '#F7D25C', bud: '#F28BB0', calyx: '#5F8A3A', trunk: '#6A5040', trunkK: '#3F2C22', trunkL: '#957A66', leaf: '#5DA84E', leafK: '#36702F', pot: '#FBF8F2', potK: '#B33A3A', potD: '#EFE6DA', potP: '#C8423C', peony: true },
    tung: { name: 'Tùng', leaf: '#2F7A4A', leafK: '#1B4D2E', leafL: '#4E9B5F', leafH: '#8CCB8A', trunk: '#7A5A44', trunkK: '#45301F', trunkL: '#A8866C', pot: '#3D4A5C', potK: '#232C38', potD: '#334052', potP: '#C9A45A' },
    luu: { name: 'Lựu', fruit: '#D93A3A', fruitK: '#8E1C22', fruitL: '#FF9C8E', green: '#B8D26A', trunk: '#6A4A35', trunkK: '#40291D', trunkL: '#957461', leaf: '#4C9A3E', leafK: '#2C6528', leafL: '#6CB458', leafH: '#A2D683', pot: '#E8D7B5', potK: '#8A6A3A', potD: '#D6C29A', potP: '#B8442E', crown: true },
    kimngan: { name: 'Kim ngân', leaf: '#4E9E4A', leafK: '#2C6528', leafL: '#7CC46A', leafH: '#B4E29A', trunk: '#9A7A52', trunkK: '#5E4428', trunkL: '#C9A87C', pot: '#F2C14E', potK: '#A8781A', potD: '#DDA932', potP: '#C8261F' },
    hoahong: { name: 'Hoa hồng', petal: '#E8435A', petalL: '#FF94A2', petalD: '#B8243C', petalK: '#8E1A2C', center: '#8E1A2C', bud: '#E8435A', calyx: '#4F8A3A', trunk: '#5E7A3A', trunkK: '#3B5426', trunkL: '#86A65A', leaf: '#4F8A3A', leafK: '#2F5E24', pot: '#FFFFFF', potK: '#B8B2C2', potD: '#ECE8F2', potP: '#E8435A', rose: true },
    cam: { name: 'Cam', fruit: '#FF8A1E', fruitK: '#C25A0A', fruitL: '#FFC27A', green: '#A9CC5A', trunk: '#6A4A35', trunkK: '#40291D', trunkL: '#957461', leaf: '#3E8E48', leafK: '#245F30', leafL: '#5FAE5E', leafH: '#9AD486', pot: '#7A4A9E', potK: '#4A2A66', potD: '#653C86', potP: '#F2C14E', bigFruit: true },
    xuongrong: { name: 'Xương rồng', petal: '#FF6FA8', petalL: '#FFC2DA', petalK: '#C23A78', center: '#FFE27A', bud: '#FF8FBF', leaf: '#5FAE5E', leafK: '#2F6E3A', pot: '#E58A5A', potK: '#9E4E2A', potD: '#CC7448', potP: '#FFF3E0' },
    buoi: { name: 'Bưởi', fruit: '#E2D24A', fruitK: '#8C861C', fruitL: '#F7EFA6', green: '#B9D86E', trunk: '#6A4A35', trunkK: '#40291D', trunkL: '#957461', leaf: '#3A8A4A', leafK: '#235F33', leafL: '#5CA866', leafH: '#8CCB78', pot: '#C4703F', potK: '#7A3E1E', potD: '#A85A30', potP: '#F3D9A8' }
  };
  if (!PAL[tr]) tr = 'dao';
  var c = PAL[tr];
  var STAGES = { dao: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], mai: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], quat: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'], lan: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], cuc: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], buoi: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'], kimtien: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'], truc: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'], hoagiay: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], sung: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'], locvung: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], maudon: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], tung: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'], luu: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'], kimngan: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra chồi lộc', 'Sum suê'], hoahong: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'], cam: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra quả xanh', 'Trĩu quả'], xuongrong: ['Hạt giống', 'Nảy mầm', 'Cây non', 'Ra nụ', 'Nở rộ'] };

  function f1(n) { return Math.round(n * 10) / 10; }
  function E(cx, cy, rx, ry) { return 'M' + f1(cx - rx) + ' ' + f1(cy) + 'a' + f1(rx) + ' ' + f1(ry) + ' 0 1 0 ' + f1(2 * rx) + ' 0a' + f1(rx) + ' ' + f1(ry) + ' 0 1 0 ' + f1(-2 * rx) + ' 0Z'; }
  function star(cx, cy, r) { var q = 'Q' + cx + ' ' + cy + ' '; return 'M' + cx + ' ' + (cy - r) + q + (cx + r) + ' ' + cy + q + cx + ' ' + (cy + r) + q + (cx - r) + ' ' + cy + q + cx + ' ' + (cy - r) + 'Z'; }
  function crPts(p, per) {
    var res = [], n = p.length;
    for (var i = 0; i < n - 1; i++) {
      var p0 = p[Math.max(i - 1, 0)], p1 = p[i], p2 = p[i + 1], p3 = p[Math.min(i + 2, n - 1)];
      for (var j = 0; j < per; j++) {
        var t = j / per, t2 = t * t, t3 = t2 * t;
        res.push([0, 1].map(function (k) { return 0.5 * (2 * p1[k] + (p2[k] - p0[k]) * t + (2 * p0[k] - 5 * p1[k] + 4 * p2[k] - p3[k]) * t2 + (3 * p1[k] - p0[k] - 3 * p2[k] + p3[k]) * t3); }));
      }
    }
    res.push(p[n - 1].slice());
    return res;
  }
  // Cành/thân mềm, thon dần: w0 ở gốc, w1 ở ngọn
  function tube(ctrl, w0, w1) {
    var pts = crPts(ctrl, 6), L = [], R = [], n = pts.length;
    for (var i = 0; i < n; i++) {
      var a = pts[Math.max(i - 1, 0)], b = pts[Math.min(i + 1, n - 1)];
      var dx = b[0] - a[0], dy = b[1] - a[1], ln = Math.sqrt(dx * dx + dy * dy) || 1, w = w0 + (w1 - w0) * i / (n - 1);
      L.push([pts[i][0] + dy / ln * w, pts[i][1] - dx / ln * w]);
      R.push([pts[i][0] - dy / ln * w, pts[i][1] + dx / ln * w]);
    }
    var path = function (A) { return A.map(function (v) { return f1(v[0]) + ' ' + f1(v[1]); }).join('L'); };
    return { pts: pts, d: 'M' + path(L.concat(R.slice().reverse())) + 'Z', side: 'M' + path(L) };
  }
  function leafShape(bx, by, a, len, w) {
    a = a * Math.PI / 180;
    var ux = Math.cos(a), uy = Math.sin(a), nx = -uy, ny = ux;
    var P = function (u, v) { return f1(bx + ux * u + nx * v) + ' ' + f1(by + uy * u + ny * v); };
    return 'M' + P(0, 0) + 'Q' + P(len * 0.45, w * 1.3) + ' ' + P(len, 0) + 'Q' + P(len * 0.45, -w * 1.3) + ' ' + P(0, 0) + 'Z';
  }
  // Số giả ngẫu nhiên cố định theo loài cây, để mỗi lần vẽ đều giống nhau
  var seed = { dao: 7, mai: 13, quat: 29, lan: 41, cuc: 53, buoi: 67, kimtien: 71, truc: 83, hoagiay: 97, sung: 101, locvung: 107, maudon: 113, tung: 127, luu: 131, kimngan: 137, hoahong: 139, cam: 149, xuongrong: 151 }[tr] || 11;
  function rnd() { seed = (seed * 9301 + 49297) % 233280; return seed / 233280; }
  function mk(d, f, k, w, o) { return { d: d, f: f || 'none', k: k || 'none', w: w || 0, o: o == null ? 1 : o }; }

  var back = [], tree = [], pot = [], front = [], petals = [], petals2 = [];
  function T(d, f, k, w, o) { tree.push(mk(d, f, k, w, o)); }

  // Nền: bóng dưới chậu (nở rộ không còn hào quang tròn sau cây, thay bằng đốm lấp lánh quanh tán: `sparks` cuối hàm)
  back.push(mk(E(60, 110, 30, 3), '#2B2A28', null, 0, 0.1));

  // Chậu gốm
  pot.push(mk('M32 81C32 93 37 102 44 106H76C83 102 88 93 88 81Z', c.pot, c.potK, 1.8));
  pot.push(mk('M80 84C80 94 77 100 72 104H76C82 100 86 93 86.4 84Z', c.potD, null, 0, 0.9));
  pot.push(mk('M47 106H73L71.6 110H48.4Z', c.potD, c.potK, 1.6));
  if (tr === 'dao') {
    pot.push(mk('M35.6 89H84.4M37.4 96H82.6', 'none', c.potP, 1.3, 0.8));
    [[46, 92.6, 1], [60, 92.6, -1], [74, 92.6, 1]].forEach(function (v) { pot.push(mk('M' + (v[0] - 4) + ' 92.6c0 -2.4 2.4 -3 3.6 -1.6c1 1.2 0 2.6 -1.2 2c' + (v[2] > 0 ? '2.6 1.6 5.4 0.6 5.4 -1.6' : '2.6 1.6 5.4 0.6 5.4 -1.6'), 'none', c.potP, 1.3)); });
    pot.push(mk('M44 101q4 -2.4 8 0q4 2.4 8 0q4 -2.4 8 0', 'none', c.potP, 1.2, 0.8));
  } else if (tr === 'lan') {
    // Chậu sứ trắng viền vàng
    pot.push(mk('M35.6 88.6H84.4M36.6 91.4H83.4M39.4 100H80.6', 'none', c.potP, 1.2));
    [46, 60, 74].forEach(function (x) { pot.push(mk('M' + x + ' 93.4l2.2 2.4l-2.2 2.4l-2.2 -2.4Z', c.potP)); });
  } else if (tr === 'buoi') {
    // Chậu đất nung, hoa văn chữ chi
    pot.push(mk('M35.6 89H84.4M38 99H82', 'none', c.potP, 1.3, 0.85));
    pot.push(mk('M38.4 95l3.6 -3l3.6 3l3.6 -3l3.6 3l3.6 -3l3.6 3l3.6 -3l3.6 3l3.6 -3l3.6 3l3.6 -3', 'none', c.potP, 1.2, 0.85));
  } else if (tr === 'kimtien') {
    // Chậu sứ ngà, hoa văn đồng xu vàng
    pot.push(mk('M35.6 88.6H84.4M38.4 99.6H81.6', 'none', c.potP, 1.2));
    [44, 52, 60, 68, 76].forEach(function (x) { pot.push(mk(E(x, 94, 2.6, 2.6), '#F2C14E', '#B07A12', 0.8)); pot.push(mk('M' + (x - 0.8) + ' 93.2h1.6v1.6h-1.6Z', '#B07A12')); });
  } else if (tr === 'truc') {
    // Chậu men ngọc, sóng trắng
    pot.push(mk('M35.6 89H84.4', 'none', c.potP, 1.2, 0.9));
    pot.push(mk('M38 95q3.6 -3 7.2 0q3.6 3 7.2 0q3.6 -3 7.2 0q3.6 3 7.2 0q3.6 -3 7.2 0q3.6 3 7.2 0', 'none', c.potP, 1.3, 0.9));
  } else if (tr === 'kimngan') {
    // Chậu men vàng, chữ Phúc cách điệu đỏ
    pot.push(mk('M35.6 89H84.4M37.4 97.4H82.6', 'none', c.potP, 1.2));
    pot.push(mk('M56 91.4h8v4.8h-8ZM58 93.8h4M60 91.4v4.8', 'none', c.potP, 1));
  } else if (tr === 'hoahong') {
    // Chậu trắng, nơ hồng
    pot.push(mk('M35.6 89H84.4', 'none', c.potP, 1.2));
    pot.push(mk('M60 93.6l-5 -2.6v5.2ZM60 93.6l5 -2.6v5.2Z', c.potP, c.potP, 0.6));
  } else if (tr === 'cam') {
    pot.push(mk('M35.6 89H84.4M37.4 97.4H82.6', 'none', c.potP, 1.2, 0.9));
    [46, 60, 74].forEach(function (x) { pot.push(mk(E(x, 93.4, 1.6, 1.6), c.potP)); });
  } else if (tr === 'xuongrong') {
    pot.push(mk('M37 92h46M38 96h44', 'none', c.potP, 1.6, 0.9));
  } else if (tr === 'locvung') {
    // Chậu men xanh rêu, viền vàng, hoa văn mây
    pot.push(mk('M35.6 89H84.4M37.4 97.4H82.6', 'none', c.potP, 1.2, 0.9));
    [46, 60, 74].forEach(function (x) { pot.push(mk('M' + (x - 4) + ' 94q1 -2.6 3 -1.4q1 -2.4 3 -0.6q2 -1 2 1.6', 'none', c.potP, 1.1, 0.9)); });
  } else if (tr === 'maudon') {
    // Chậu sứ trắng vẽ hoa đỏ
    pot.push(mk('M35.6 88.8H84.4M37.8 98.6H82.2', 'none', c.potP, 1.2));
    [46, 74].forEach(function (x) { for (var q = 0; q < 5; q++) { var qa = q * 1.2566; pot.push(mk(E(x + Math.cos(qa) * 1.6, 93.6 + Math.sin(qa) * 1.6, 1.4, 1.4), c.potP)); } pot.push(mk(E(x, 93.6, 0.8, 0.8), '#F2C14E')); });
    pot.push(mk('M52 93.6q4 -3 8 0q4 3 8 0', 'none', c.potP, 1.1));
  } else if (tr === 'tung') {
    // Chậu men chàm chữ nhật nhẹ, viền vàng
    pot.push(mk('M35.6 89H84.4', 'none', c.potP, 1.3));
    pot.push(mk('M40 92.4h40v4.4h-40Z', 'none', c.potP, 1, 0.8));
    [48, 60, 72].forEach(function (x) { pot.push(mk('M' + (x - 2) + ' 94.6h4', 'none', c.potP, 1)); });
  } else if (tr === 'luu') {
    // Chậu gốm nâu nhạt, vẽ quả lựu
    pot.push(mk('M35.6 89H84.4M37.4 97.4H82.6', 'none', c.potP, 1.1, 0.9));
    [48, 60, 72].forEach(function (x) { pot.push(mk(E(x, 93.4, 2.2, 2.2), c.potP)); pot.push(mk('M' + (x - 1) + ' 91.4l1 -1.4l1 1.4', 'none', c.potP, 0.8)); });
  } else if (tr === 'hoagiay') {
    // Chậu men tím mận, chấm vàng
    pot.push(mk('M35.6 89H84.4M37.4 97H82.6', 'none', c.potP, 1.2, 0.9));
    [42, 48, 54, 60, 66, 72, 78].forEach(function (x) { pot.push(mk(E(x, 93, 1.2, 1.2), c.potP)); });
  } else {
    pot.push(mk('M35.6 89H84.4M37.4 97H82.6', 'none', c.potP, 1.6));
    [46, 60, 74].forEach(function (x) { pot.push(mk('M' + (x - 3.4) + ' 93a3.4 2.6 0 1 0 6.8 0a3.4 2.6 0 1 0 -6.8 0Z', 'none', c.potP, 1.3)); });
  }
  pot.push(mk(E(60, 81, 30, 5), c.pot, c.potK, 1.8));
  pot.push(mk(E(60, 81.2, 26.4, 3.4), '#6E4A32', '#4A2F1F', 1));
  pot.push(mk('M38 80.4C46 78.6 74 78.6 82 80.4', 'none', '#8A6246', 1.2, 0.8));
  if (st >= 2 && tr === 'lan') {
    front.push(mk('M50 81.6C52 78.4 56 77.6 60 77.6C64 77.6 68 78.4 70 81.6C66 83 54 83 50 81.6Z', '#86A04E', '#5C7334', 0.8));
    front.push(mk('M53.6 80.2l2 -0.8M58.6 79.2l2.4 0.2M64 79.6l2 0.8', 'none', '#B98A5E', 1.2, 0.9));
  } else if (st >= 2 && tr !== 'cuc' && tr !== 'truc') front.push(mk('M50 81.6C52 78.4 56 77.6 60 77.6C64 77.6 68 78.4 70 81.6C66 83 54 83 50 81.6Z', '#6E4A32', '#4A2F1F', 0.8));
  if (st === 4) {
    // Thiếp đỏ dán chậu
    front.push(mk('M60 86.6L66 92.6L60 98.6L54 92.6Z', '#D7332B', '#F2C14E', 1.4));
    front.push(mk(E(60, 92.6, 2, 2), '#F2C14E'));
  }

  // Thẻ gỗ cắm đất (hạt giống, nảy mầm): cho biết là cây gì
  function tag() {
    front.push(mk('M75 81V66', 'none', '#8A6246', 2));
    front.push(mk('M69.6 58.6h10.8a1.6 1.6 0 0 1 1.6 1.6v6.8a1.6 1.6 0 0 1 -1.6 1.6h-10.8a1.6 1.6 0 0 1 -1.6 -1.6v-6.8a1.6 1.6 0 0 1 1.6 -1.6Z', '#F3E2C4', '#A07A55', 1.2));
    if (c.fruit) {
      front.push(mk(E(75, 64, 2.8, 2.8), c.fruit, c.fruitK, 0.9));
      front.push(mk('M75 61.2q1.6 -1.8 3.2 -1', 'none', c.leaf, 1.2));
    } else if (!c.petal) {
      front.push(mk(leafShape(72.6, 66, -50, 6, 2.2), c.leaf, c.leafK, 0.7));
      front.push(mk(leafShape(77.4, 66, -130, 5, 1.9), c.leaf, c.leafK, 0.7));
    } else {
      for (var k = 0; k < 5; k++) { var a = (k * 72 - 90) * Math.PI / 180; front.push(mk(E(75 + Math.cos(a) * 1.8, 63.6 + Math.sin(a) * 1.8, 1.5, 1.5), c.petal, c.petalK, 0.5)); }
      front.push(mk(E(75, 63.6, 0.9, 0.9), c.center));
    }
  }

  function flower(cx, cy, r, rot) {
    if (c.bract) { bract(cx, cy, r * 1.05, rot); return; }
    if (c.tassel) { tassel(cx, cy, r); return; }
    if (c.rose) { rose(cx, cy, r * 1.1, rot); return; }
    if (c.peony) { peony(cx, cy, r * 1.25, rot); return; }
    for (var k = 0; k < 5; k++) {
      var a = (rot + k * 72) * Math.PI / 180;
      T(E(cx + Math.cos(a) * r * 0.5, cy + Math.sin(a) * r * 0.5, r * 0.52, r * 0.52), c.petal, c.petalK, 0.7);
    }
    T(E(cx - r * 0.18, cy - r * 0.22, r * 0.42, r * 0.36), c.petalL, null, 0, 0.7);
    for (var j = 0; j < 5; j++) {
      var b = (rot + 36 + j * 72) * Math.PI / 180;
      T('M' + f1(cx) + ' ' + f1(cy) + 'L' + f1(cx + Math.cos(b) * r * 0.5) + ' ' + f1(cy + Math.sin(b) * r * 0.5), 'none', c.center, 0.7, 0.9);
    }
    T(E(cx, cy, r * 0.22, r * 0.22), c.center);
  }
  function bud(cx, cy, a) {
    T(leafShape(cx, cy, a + 180, 2.6, 1.1), c.calyx);
    T(E(cx + Math.cos(a * Math.PI / 180) * 1.4, cy + Math.sin(a * Math.PI / 180) * 1.4, 1.8, 1.8), c.bud, c.petalK, 0.6);
  }
  function lixi(x, y) {
    T('M' + x + ' ' + y + 'v4', 'none', '#E8B23A', 0.9);
    T('M' + f1(x - 2.8) + ' ' + (y + 4) + 'h5.6v7.6h-5.6Z', '#D7332B', '#9E1F1A', 0.9);
    T('M' + f1(x - 2.8) + ' ' + (y + 4) + 'l2.8 2.4l2.8 -2.4', 'none', '#9E1F1A', 0.7);
    T(E(x, y + 8.4, 1.3, 1.3), '#F7C948');
  }
  // Điểm trên cành theo tỉ lệ t (0 gốc, 1 ngọn)
  function along(br, t) { var p = crPts(br, 6); return p[Math.min(p.length - 1, Math.round(t * (p.length - 1)))]; }

  if (st === 0) {
    // Hạt giống nằm trên mô đất
    front.push(mk('M49 81.6C51 78 56 77 60 77C64 77 69 78 71 81.6C66 83 54 83 49 81.6Z', '#5A3A26'));
    front.push(mk(E(60, 76.6, 3.4, 4.2), '#B07A42', '#6E4524', 1.2));
    front.push(mk('M58.6 74.4q1 -1 2 -0.4', 'none', '#E7C08A', 1.1));
    tag();
    back.push(mk(star(48, 66, 3), '#F7C948'));
    back.push(mk(star(54, 58, 2), '#F7C948'));
  } else if (st === 1) {
    // Mầm hai lá
    T('M60 82C59 76 61 71 60 66', 'none', '#5A8F34', 2.4);
    front.push(mk('M53 81.6C55 79.6 58 79.2 60 79.2C62 79.2 65 79.6 67 81.6C64 82.6 56 82.6 53 81.6Z', '#5A3A26'));
    T(leafShape(60, 66.4, -150, 11, 3.6), c.leaf || '#8CC65A', c.leafK || '#5A8F34', 1.1);
    T(leafShape(60, 66.4, -30, 11, 3.6), c.leaf || '#8CC65A', c.leafK || '#5A8F34', 1.1);
    T('M54 63.4L58.4 65.6M66 63.4L61.6 65.6', 'none', c.leafK || '#5A8F34', 0.8, 0.6);
    tag();
  } else if (tr === 'kimtien') {
    drawKimTien();
  } else if (tr === 'truc') {
    drawTruc();
  } else if (tr === 'tung') {
    drawTung();
  } else if (tr === 'kimngan') {
    drawKimNgan();
  } else if (tr === 'xuongrong') {
    drawXuongRong();
  } else if (tr === 'sung' && st >= 3) {
    drawSung();
  } else if (tr === 'quat' || tr === 'luu' || tr === 'cam' || (tr === 'buoi' && st >= 3)) {
    drawQuat();
  } else if (tr === 'lan') {
    drawLan();
  } else if (tr === 'cuc') {
    drawCuc();
  } else {
    drawBlossom();
  }

  function drawBlossom() {
    var big = st >= 3;
    var trunk = big ? [[60, 81], [55, 72], [62, 62], [57, 52], [60, 42]] : [[60, 81], [58, 72], [61, 62], [59, 52]];
    var branches = big ? [
      [[57, 67], [46, 61], [35, 58], [24, 51]],
      [[58, 55], [49, 45], [41, 37], [35, 28]],
      [[61, 62], [72, 56], [84, 54], [96, 47]],
      [[60, 49], [70, 40], [79, 32], [85, 23]],
      [[60, 42], [57, 33], [61, 23], [59, 14]],
      [[41, 59], [36, 66], [30, 69]],
      [[82, 54], [88, 61], [94, 63]],
      [[46, 42], [50, 33], [49, 26]],
      [[75, 36], [69, 28], [68, 21]]
    ] : [
      [[59, 66], [50, 60], [43, 56]],
      [[60, 60], [69, 54], [76, 50]],
      [[59, 54], [55, 46], [52, 40]],
      [[59, 52], [64, 45], [66, 40]]
    ];
    var tw = big ? 6.2 : 2.8;
    var tk = tube(trunk, tw, big ? 2.6 : 1.2);
    // Cành nhỏ vẽ trước, cành lớn sau, thân đè lên gốc cành
    branches.slice().reverse().forEach(function (br, ri) {
      var i = branches.length - 1 - ri, w0 = big ? (i < 5 ? 2.8 : 1.5) : 1.4;
      var t = tube(br, w0, 0.6);
      T(t.d, c.trunk, c.trunkK, 1.2);
      if (big && i < 5) T(t.side, 'none', c.trunkL, 0.9, 0.6);
    });
    T(tk.d, c.trunk, c.trunkK, 1.6);
    T(tk.side, 'none', c.trunkL, 1.4, 0.7);
    if (big) T('M58 76q2 -2 1 -5M60 66q-2 -2 0 -5', 'none', c.trunkK, 0.9, 0.6);
    if (!big) {
      // Cây non: lá non dọc cành
      branches.forEach(function (br) {
        [0.5, 1].forEach(function (t, j) { var p = along(br, t); T(leafShape(p[0], p[1], -90 + (rnd() - 0.5) * 120, 7, 2.4), c.leaf, c.leafK, 0.9); });
      });
      var top = trunk[trunk.length - 1];
      T(leafShape(top[0], top[1], -100, 7, 2.4), c.leaf, c.leafK, 0.9);
      return;
    }
    // Hoa, nụ, lá trên các cành
    var spots = [];
    branches.forEach(function (br, i) {
      var ts = i < 5 ? [0.3, 0.5, 0.7, 0.88, 1] : [0.5, 1];
      ts.forEach(function (t) { var p = along(br, t); spots.push([p[0] + (rnd() - 0.5) * 4, p[1] + (rnd() - 0.5) * 4]); });
    });
    spots.forEach(function (p, i) {
      var r = rnd();
      if (c.peony || c.tassel || c.rose) {
        T(leafShape(p[0], p[1], rnd() * 360, c.peony ? 7.4 : 6.6, c.peony ? 3.2 : 2.6), c.leaf, c.leafK, 0.6);
        if ((c.peony || c.rose) && i % 2) return;
      }
      if (c.bract) {
        for (var lv = 0; lv < 2; lv++) T(leafShape(p[0], p[1], rnd() * 360, 6.4, 2.6), lv ? c.leaf : c.leafK, c.leafK, 0.6);
      }
      if (st === 4) {
        if (r < 0.14) bud(p[0], p[1], -90 + (rnd() - 0.5) * 80);
        else flower(p[0], p[1], 4.8 + rnd() * 1.4, rnd() * 72);
        if (p[1] > 40 && rnd() < 0.3) { var a = rnd() * 360 * Math.PI / 180; flower(p[0] + Math.cos(a) * 5.4, p[1] + Math.sin(a) * 5.4, 3.8 + rnd() * 1.2, rnd() * 72); }
      } else {
        if (r < 0.2) flower(p[0], p[1], 4.8, rnd() * 72);
        else bud(p[0], p[1], -90 + (rnd() - 0.5) * 80);
        if (rnd() < 0.5) T(leafShape(p[0], p[1], (rnd() * 360), 5.4, 1.8), c.leaf, c.leafK, 0.7);
      }
    });
    if (st === 4) {
      [[35, 58.6], [86, 54.6], [70, 40.6]].forEach(function (v) { lixi(v[0], v[1]); });
      // Cánh hoa rơi
      [[30, 74, 0], [92, 70, 1], [44, 30, 0], [86, 40, 1]].forEach(function (v) {
        (v[2] ? petals2 : petals).push(mk(leafShape(v[0], v[1], 30 + v[0] * 3, 3.6, 1.6), c.petal, c.petalK, 0.5, 0.9));
      });
    }
  }

  function drawQuat() {
    var big = st >= 3;
    var bu = tr === 'buoi';
    var R = big ? (bu ? 33 : 31) : 16, cy = big ? (bu ? 43 : 44) : 60, cx = 60;
    var tk = tube(big ? [[60, 81], [59, 70], [61, 60], [60, 52]] : [[60, 81], [59.6, 72], [60.4, 66]], big ? 4.6 : 2.4, big ? 2.6 : 1.4);
    T(tk.d, c.trunk, c.trunkK, 1.4);
    if (big) [[[60, 64], [50, 56]], [[61, 60], [71, 52]]].forEach(function (b) { T(tube(b, 1.8, 0.8).d, c.trunk, c.trunkK, 1); });
    T(tk.side, 'none', c.trunkL, 1.2, 0.7);
    // Tán lá tròn có viền gợn
    var bumps = big ? 16 : 10, br = big ? 8.6 : 5.2;
    for (var i = 0; i < bumps; i++) {
      var a = i / bumps * Math.PI * 2;
      T(E(cx + Math.cos(a) * (R - br * 0.7), cy + Math.sin(a) * (R - br * 0.7) * 0.92, br, br), c.leaf, c.leafK, 1.4);
    }
    T(E(cx, cy, R - br * 0.7, (R - br * 0.7) * 0.92), c.leaf);
    // Mảng sáng phía trên trái
    for (var j = 0; j < (big ? 7 : 4); j++) {
      var b = (200 + j * 22) * Math.PI / 180;
      T(E(cx + Math.cos(b) * R * 0.45, cy + Math.sin(b) * R * 0.42, br * 0.95, br * 0.85), c.leafL, null, 0, 0.9);
    }
    T(E(cx - R * 0.3, cy - R * 0.42, br * 0.7, br * 0.45), c.leafH, null, 0, 0.8);
    // Gân lá nhỏ
    for (var v = 0; v < (big ? 14 : 6); v++) {
      var ang = rnd() * Math.PI * 2, rr = Math.sqrt(rnd()) * (R - 6);
      var x = cx + Math.cos(ang) * rr, y = cy + Math.sin(ang) * rr * 0.9;
      T(leafShape(x, y, rnd() * 360, 4.6, 1.5), rnd() < 0.5 ? c.leafK : c.leafH, null, 0, 0.55);
    }
    if (!big) return;
    if (bu) { buoiFruits(cx, cy, R); return; }
    // Quả quất
    var n = c.bigFruit ? (st === 4 ? 13 : 8) : c.crown ? (st === 4 ? 15 : 9) : st === 4 ? 24 : 12, placed = [];
    for (var f = 0; f < n * 4 && placed.length < n; f++) {
      var an = rnd() * Math.PI * 2, r2 = Math.sqrt(rnd()) * (R - 3);
      var fx = cx + Math.cos(an) * r2, fy = cy + Math.sin(an) * r2 * 0.92;
      if (placed.some(function (p) { return Math.abs(p[0] - fx) < 6.6 && Math.abs(p[1] - fy) < 6.6; })) continue;
      placed.push([fx, fy]);
    }
    placed.forEach(function (p) {
      if (st === 4) {
        var fr = c.bigFruit ? 4.4 : c.crown ? 3.9 : 3.4;
        T(E(p[0], p[1], fr, fr), c.fruit, c.fruitK, 1);
        if (c.bigFruit) T(leafShape(p[0] + 0.6, p[1] - 4, -40, 4.4, 1.6), c.leaf, c.leafK, 0.5);
        T(E(p[0] - 1.1, p[1] - 1.2, 1.1, 0.9), c.fruitL, null, 0, 0.9);
        if (c.crown) { T('M' + f1(p[0] - 1.3) + ' ' + f1(p[1] - 2.6) + 'l0.2 -1.6l0.6 0.8l0.5 -1.2l0.5 1.2l0.6 -0.8l0.2 1.6Z', c.fruitK, c.fruitK, 0.5); }
        else T('M' + f1(p[0]) + ' ' + f1(p[1] - 3.2) + 'l0.6 -1.2', 'none', c.leafK, 0.9);
      } else {
        T(E(p[0], p[1], 2.8, 2.8), c.green, '#5E8A2A', 1);
        T(E(p[0] - 0.9, p[1] - 1, 0.9, 0.8), '#EAF5C8', null, 0, 0.9);
        if (c.crown) { if (rnd() < 0.5) { T('M' + f1(p[0] + 3.4) + ' ' + f1(p[1] - 1) + 'l1.4 -4.2l1.4 4.2Z', '#E8542E', '#A8301A', 0.5); T(E(p[0] + 4.8, p[1] - 4.6, 1.8, 1.2), '#F26B3A', '#A8301A', 0.5); } }
        else if (rnd() < 0.45) { var fa = rnd() * Math.PI * 2; for (var k = 0; k < 5; k++) { var ka = fa + k * 1.2566; T(E(p[0] + 4 + Math.cos(ka) * 1.1, p[1] - 3 + Math.sin(ka) * 1.1, 1, 1), '#FFFFFF', '#CFDFC0', 0.4); } T(E(p[0] + 4, p[1] - 3, 0.5, 0.5), '#F2C14E'); }
      }
    });
    if (st === 4) {
      [[40, 40], [79, 46], [58, 28]].forEach(function (v) { lixi(v[0], v[1]); });
    }
  }


  // Lá dày, đầu tròn (lan): cong theo các điểm điều khiển
  function blade(ctrl, w) {
    var pts = crPts(ctrl, 8), n = pts.length, L = [], Rr = [];
    for (var i = 0; i < n; i++) {
      var a = pts[Math.max(i - 1, 0)], b = pts[Math.min(i + 1, n - 1)];
      var dx = b[0] - a[0], dy = b[1] - a[1], ln = Math.sqrt(dx * dx + dy * dy) || 1;
      var t = i / (n - 1), wt = w * Math.sqrt(Math.max(0, Math.sin(Math.PI * (0.14 + 0.86 * t))));
      L.push([pts[i][0] + dy / ln * wt, pts[i][1] - dx / ln * wt]);
      Rr.push([pts[i][0] - dy / ln * wt, pts[i][1] + dx / ln * wt]);
    }
    var path = function (A) { return A.map(function (v) { return f1(v[0]) + ' ' + f1(v[1]); }).join('L'); };
    return { d: 'M' + path(L.concat(Rr.slice().reverse())) + 'Z', mid: 'M' + path(pts.slice(1, n - 2)), hi: 'M' + path(L.slice(2, Math.round(n * 0.7))) };
  }
  function paddle(cx, cy, a, len, w) {
    a = a * Math.PI / 180;
    var ux = Math.cos(a), uy = Math.sin(a), nx = -uy, ny = ux;
    var P = function (u, v) { return f1(cx + ux * u + nx * v) + ' ' + f1(cy + uy * u + ny * v); };
    return 'M' + P(0, 0) + 'C' + P(len * 0.25, w * 0.9) + ' ' + P(len, w * 1.15) + ' ' + P(len, 0) + 'C' + P(len, -w * 1.15) + ' ' + P(len * 0.25, -w * 0.9) + ' ' + P(0, 0) + 'Z';
  }
  function orchid(cx, cy, r) {
    // 3 đài + 2 cánh tròn + môi + trụ
    [-90, 38, 142].forEach(function (a) { T(paddle(cx, cy, a, r * 1.02, r * 0.34), c.petal, c.petalK, 0.6); });
    [-14, 194].forEach(function (a) {
      T(paddle(cx, cy, a, r * 1.08, r * 0.6), c.petal, c.petalK, 0.6);
      T(paddle(cx, cy, a - 6, r * 0.8, r * 0.32), c.petalL, null, 0, 0.75);
    });
    [-14, 194, -90].forEach(function (a) { var ar = a * Math.PI / 180; T('M' + f1(cx + Math.cos(ar) * r * 0.25) + ' ' + f1(cy + Math.sin(ar) * r * 0.25) + 'L' + f1(cx + Math.cos(ar) * r * 0.7) + ' ' + f1(cy + Math.sin(ar) * r * 0.7), 'none', c.vein, 0.6, 0.6); });
    T(paddle(cx - r * 0.06, cy + r * 0.05, 112, r * 0.5, r * 0.18), c.lip, null, 0, 0.9);
    T(paddle(cx + r * 0.06, cy + r * 0.05, 68, r * 0.5, r * 0.18), c.lip, null, 0, 0.9);
    T(E(cx, cy + r * 0.42, r * 0.22, r * 0.2), c.lip, c.center, 0.5);
    T(E(cx, cy + r * 0.1, r * 0.17, r * 0.12), '#FFD24A');
    T(E(cx, cy - r * 0.14, r * 0.1, r * 0.15), '#FFF6E6', c.petalK, 0.4);
  }
  function bow(x, y) {
    T('M' + x + ' ' + y + 'l-3 8.6l2.2 -1l1 2.2Z', '#C8261F', '#8E1814', 0.7);
    T('M' + x + ' ' + y + 'l3 8.6l-2.2 -1l-1 2.2Z', '#C8261F', '#8E1814', 0.7);
    T('M' + x + ' ' + y + 'C' + (x - 7) + ' ' + (y - 5.6) + ' ' + (x - 8.4) + ' ' + (y + 2.4) + ' ' + x + ' ' + y + 'Z', '#D7332B', '#8E1814', 0.8);
    T('M' + x + ' ' + y + 'C' + (x + 7) + ' ' + (y - 5.6) + ' ' + (x + 8.4) + ' ' + (y + 2.4) + ' ' + x + ' ' + y + 'Z', '#D7332B', '#8E1814', 0.8);
    T(E(x, y, 1.6, 1.4), '#F2C14E', '#8E1814', 0.5);
  }

  function drawLan() {
    var big = st >= 3, k = big ? 1 : 0.72;
    // Rễ khí bám mép chậu
    T('M54 79q-7 0.6 -10 6.4M66 79.4q6 1 8 5.6', 'none', '#A9BD98', 1.6, 0.9);
    // Que tre đỡ cành hoa
    if (big) { T('M64.4 80V26', 'none', c.stake, 1.6); T('M64.4 26v0.1', 'none', '#9C7A44', 2); }
    // Lá: xếp xen kẽ trái phải, cong xuống
    var leaves = [
      [[[59, 78], [48, 74], [37, 75], [28, 81]], 6.6],
      [[[61, 78], [72, 74], [83, 75], [92, 81]], 6.6],
      [[[59.4, 77], [51, 70], [42, 66], [34, 67]], 6],
      [[[60.6, 77], [69, 70], [78, 66], [86, 67]], 6],
      [[[60, 77], [58, 70], [55, 64.6], [50, 62]], 4.6]
    ];
    leaves.forEach(function (lf) {
      var ctrl = lf[0].map(function (p) { return [60 + (p[0] - 60) * k, 78 + (p[1] - 78) * k]; });
      var b = blade(ctrl, lf[1] * (big ? 1 : 0.8));
      T(b.d, c.leaf, c.leafK, 1.2);
      T(b.mid, 'none', c.leafK, 0.8, 0.45);
      T(b.hi, 'none', c.leafL, 1.1, 0.7);
    });
    if (!big) return;
    // Hai cành hoa vươn cong
    var spikes = [
      [[61.6, 76], [63.4, 60], [64, 44], [66, 30], [74, 21], [86, 19], [97, 24], [104, 33]],
      [[59, 76], [57.6, 62], [56.4, 52], [51, 42], [41, 37], [29, 39], [19, 47]]
    ];
    if (st === 4) spikes.push([[60.4, 76], [61, 62], [60, 48], [55, 34], [47, 22], [37, 16], [28, 17]]);
    spikes.forEach(function (sp) { T('M' + crPts(sp, 6).map(function (v) { return f1(v[0]) + ' ' + f1(v[1]); }).join('L'), 'none', '#5E7B3A', 1.3); });
    // Kẹp buộc cành vào que
    T('M62.6 58h3.6M62.8 44h3.4', 'none', '#7BAF4E', 1.6);
    var plan = st === 4 ? [[2, [0.99, 0.93], [0.84, 0.72, 0.61]], [0, [0.99, 0.93], [0.84, 0.72, 0.6, 0.48]], [1, [0.99, 0.92], [0.82, 0.69, 0.56]]]
                        : [[0, [1, 0.93, 0.86, 0.79, 0.72], [0.6, 0.48]], [1, [1, 0.93, 0.86, 0.79], [0.68]]];
    plan.forEach(function (pl) {
      var sp = spikes[pl[0]];
      // nụ ở ngọn: nhỏ dần
      pl[1].forEach(function (t, j) {
        var p = along(sp, t), s = 1.5 + (1 - t) * 6;
        T('M' + f1(p[0]) + ' ' + f1(p[1]) + 'q0.6 1.6 0 ' + f1(1.6 + s), 'none', '#5E7B3A', 0.8);
        T(E(p[0], p[1] + 2 + s * 0.9, Math.min(2.6, s * 0.6), Math.min(3, s * 0.7)), c.bud, c.petalK, 0.6);
      });
      // hoa: vẽ từ ngọn về gốc, hoa gần gốc nằm trên
      pl[2].forEach(function (t) {
        var p = along(sp, t), r = st === 4 ? 9.2 - (t - 0.45) * 4 : 7.4;
        T('M' + f1(p[0]) + ' ' + f1(p[1]) + 'q0.8 2.4 0 ' + f1(r * 0.6), 'none', '#5E7B3A', 0.9);
        orchid(p[0], p[1] + r * 0.82, r);
      });
    });
    if (st === 4) {
      bow(64.4, 66);
      [[18, 60, 0], [104, 54, 1]].forEach(function (v) { (v[2] ? petals2 : petals).push(mk(paddle(v[0], v[1], 60 + v[0] * 2, 3.6, 1.6), c.petal, c.petalK, 0.5, 0.9)); });
    }
  }

  function drawCuc() {
    var big = st >= 3;
    // Thân và cành ngắn
    var stems = big ? [[[60, 80], [56, 70], [48, 60]], [[60, 80], [64, 70], [72, 60]], [[60, 80], [60, 68], [60, 56]]] : [[[60, 80], [58, 74], [55, 68]], [[60, 80], [62, 74], [65, 68]], [[60, 80], [60, 72], [60, 66]]];
    stems.forEach(function (s) { T(tube(s, big ? 2 : 1.3, 0.8).d, '#5C7A3A', '#3B5426', 0.9); });
    var cx = 60, base = big ? 79 : 77, rx = big ? 35 : 20, ry = big ? 40 : 18;
    // Vòm lá có mép gợn
    var bumps = big ? 15 : 9, br = big ? 6.4 : 4.2;
    for (var i = (big ? 1 : 0); i <= (big ? bumps - 1 : bumps); i++) {
      var a = Math.PI + i / bumps * Math.PI;
      T(E(cx + Math.cos(a) * (rx - br * 0.5), base + Math.sin(a) * (ry - br * 0.5), br, br), st === 4 ? c.leafK : c.leaf, c.leafK, 1.2);
    }
    T('M' + (cx - rx + br * 0.5 - br) + ' ' + base + 'A' + (rx - br * 0.5) + ' ' + (ry - br * 0.5) + ' 0 0 1 ' + (cx + rx - br * 0.5 + br) + ' ' + base + 'Z', st === 4 ? c.leafK : c.leaf);
    // Lá rủ ở mép dưới, phủ lên miệng chậu
    [[cx - rx + 2, base - 1, 150], [cx - rx * 0.55, base + 0.6, 120], [cx + rx * 0.55, base + 0.6, 60], [cx + rx - 2, base - 1, 30], [cx, base + 1, 90]].forEach(function (v) {
      T(leafShape(v[0], v[1], v[2], big ? 8 : 5, big ? 3 : 2), c.leaf, c.leafK, 0.9);
    });
    if (st === 2) {
      for (var j = 0; j < 4; j++) { var b = (200 + j * 25) * Math.PI / 180; T(E(cx + Math.cos(b) * rx * 0.45, base - ry * 0.5 + Math.sin(b) * ry * 0.4, br * 0.9, br * 0.7), c.leafL, null, 0, 0.85); }
      for (var v2 = 0; v2 < 6; v2++) { var px = cx + (rnd() - 0.5) * rx * 1.3, py = base - 2 - rnd() * ry * 0.8; T(leafShape(px, py, rnd() * 360, 4, 1.4), c.leafH, null, 0, 0.6); }
      return;
    }
    // Lưới điểm phủ vòm (hoa hoặc nụ)
    var pts = [], step = st === 4 ? 6.2 : 7.4;
    for (var y = base - ry + 2; y < base - 1; y += step * 0.86) {
      var row = Math.round((y - base + ry) / (step * 0.86));
      for (var x = cx - rx; x <= cx + rx; x += step) {
        var xx = x + (row % 2 ? step / 2 : 0) + (rnd() - 0.5) * 1.6, yy = y + (rnd() - 0.5) * 1.6;
        var q = Math.pow((xx - cx) / (rx + 1.2), 2) + Math.pow((yy - base) / (ry + 1.2), 2);
        if (q <= 1 && yy < base - 0.5) pts.push([xx, yy]);
      }
    }
    if (st === 3) {
      // Lá sáng + nụ xanh vàng
      for (var j3 = 0; j3 < 7; j3++) { var b3 = (195 + j3 * 22) * Math.PI / 180; T(E(cx + Math.cos(b3) * rx * 0.5, base - ry * 0.45 + Math.sin(b3) * ry * 0.38, br * 1.1, br * 0.8), c.leafL, null, 0, 0.85); }
      T(E(cx - rx * 0.32, base - ry * 0.72, br * 1.1, br * 0.6), c.leafH, null, 0, 0.7);
      pts.forEach(function (p, i) {
        if (rnd() < 0.3) T(leafShape(p[0], p[1], rnd() * 360, 4.6, 1.5), rnd() < 0.5 ? c.leafK : c.leafH, null, 0, 0.55);
        if (i % 2 === 0) { T(E(p[0], p[1], 1.9, 1.9), c.bud, c.budK, 0.7); T(E(p[0] - 0.5, p[1] - 0.6, 0.7, 0.6), '#EEF3B0', null, 0, 0.9); }
      });
      return;
    }
    // Nở rộ: hoa cúc nhỏ phủ kín, sáng phía trên trái, đậm phía dưới phải
    pts.forEach(function (p) {
      var sh = (p[0] - cx) / rx * 0.5 + (p[1] - (base - ry * 0.6)) / ry * 0.8 + (rnd() - 0.5) * 0.3;
      var col = sh < -0.25 ? c.petalL : (sh > 0.45 ? c.petalD : c.petal);
      var r = 3.7 + rnd() * 0.5;
      T(E(p[0] + 0.5, p[1] + 0.7, r, r), c.petalK, null, 0, 0.55);
      for (var kk = 0; kk < 10; kk++) { var ka = kk * Math.PI / 5 + rnd() * 0.2; T(E(p[0] + Math.cos(ka) * r * 0.62, p[1] + Math.sin(ka) * r * 0.62, r * 0.36, r * 0.36), col, null, 0); }
      T(E(p[0], p[1], r * 0.6, r * 0.6), col);
      T(E(p[0] - 0.3, p[1] - 0.3, r * 0.36, r * 0.36), c.petalL, null, 0, 0.9);
      T(E(p[0], p[1], r * 0.14, r * 0.14), c.center, null, 0, 0.8);
    });
    [[38, 54], [82, 50]].forEach(function (v) { lixi(v[0], v[1]); });
  }

  // Quả bưởi: quả non xanh (ra quả) hoặc quả vàng to (trĩu quả)
  function buoiFruits(cx, cy, R) {
    var n = st === 4 ? 6 : 8, gap = st === 4 ? 14.4 : 8.6, placed = [], tries = 0;
    while (placed.length < n && tries++ < 400) {
      var an = rnd() * Math.PI * 2, r2 = Math.sqrt(rnd()) * (R - 7);
      var fx = cx + Math.cos(an) * r2, fy = cy + Math.sin(an) * r2 * 0.9 + (st === 4 ? 4 : 0);
      if (st === 4 && fy < cy - 14) continue;
      if (placed.some(function (p) { return Math.abs(p[0] - fx) < gap && Math.abs(p[1] - fy) < gap; })) continue;
      placed.push([fx, fy]);
    }
    placed.sort(function (a, b) { return a[1] - b[1]; });
    placed.forEach(function (p, i) {
      if (st === 4) {
        var x = p[0], y = p[1];
        T('M' + f1(x) + ' ' + f1(y - 6.8) + 'q0.6 -2 2 -3', 'none', c.trunkK, 1.1);
        T(leafShape(x + 1.6, y - 9, -30, 6, 2.2), c.leaf, c.leafK, 0.8);
        // Quả tròn, hơi nhọn ở cuống
        T(E(x, y + 0.4, 7, 6.6), c.fruit, c.fruitK, 1.1);
        T('M' + f1(x - 2.6) + ' ' + f1(y - 5.4) + 'Q' + f1(x) + ' ' + f1(y - 8.6) + ' ' + f1(x + 2.6) + ' ' + f1(y - 5.4) + 'Z', c.fruit, c.fruitK, 1.1);
        T('M' + f1(x - 2.4) + ' ' + f1(y - 5.2) + 'Q' + f1(x) + ' ' + f1(y - 4.4) + ' ' + f1(x + 2.4) + ' ' + f1(y - 5.2), 'none', c.fruit, 1.6);
        T(E(x + 2.6, y + 2.6, 3.4, 3), '#B9C23A', null, 0, 0.45);
        T(E(x - 2.4, y - 2.6, 2, 1.6), c.fruitL, null, 0, 0.95);
        if (i === 1 || i === 4) { T('M' + f1(x - 3.2) + ' ' + f1(y - 0.8) + 'h6.4v4.8h-6.4Z', '#D7332B', '#F2C14E', 0.7); T(E(x, y + 1.6, 1, 1), '#F2C14E'); }
      } else {
        T(E(p[0], p[1], 3, 3.2), c.green, '#5E8A2A', 1);
        T(E(p[0] - 0.9, p[1] - 1.1, 1, 0.9), '#EAF5C8', null, 0, 0.9);
        if (i % 2 === 0) { var fa = rnd() * Math.PI * 2; for (var k2 = 0; k2 < 5; k2++) { var ka2 = fa + k2 * 1.2566; T(paddle(p[0] + 5, p[1] - 3.6, ka2 * 180 / Math.PI, 2.6, 1.1), '#FFFFFF', '#CFDFC0', 0.4); } T(E(p[0] + 5, p[1] - 3.6, 0.7, 0.7), '#F2C14E'); }
      }
    });
    if (st === 4) [[36, 38], [84, 34]].forEach(function (v) { lixi(v[0], v[1]); });
  }


  // ---- Cây may mắn thêm (18/12/2026): kim tiền, trúc phú quý, hoa giấy, sung ----

  // Đồng xu vàng lỗ vuông treo bằng chỉ đỏ
  function coin(x, y, len) {
    T('M' + f1(x) + ' ' + f1(y) + 'v' + f1(len), 'none', '#C8261F', 0.8);
    T(E(x, y + len + 3, 3, 3), '#F2C14E', '#B07A12', 0.9);
    T('M' + f1(x - 1) + ' ' + f1(y + len + 2) + 'h2v2h-2Z', '#B07A12');
    T(E(x - 1.1, y + len + 1.9, 0.9, 0.6), '#FFE9A6', null, 0, 0.9);
  }

  // Lá kim tiền: bầu dục dày, đầu hơi nhọn, bóng
  function ktLeaf(x, y, a, len, w) {
    var ar = a * Math.PI / 180, ux = Math.cos(ar), uy = Math.sin(ar), nx = -uy, ny = ux;
    var P = function (u, v) { return f1(x + ux * u + nx * v) + ' ' + f1(y + uy * u + ny * v); };
    T('M' + P(0, 0) + 'C' + P(len * 0.2, w * 1.25) + ' ' + P(len * 0.8, w * 1.2) + ' ' + P(len, 0) + 'C' + P(len * 0.8, -w * 1.2) + ' ' + P(len * 0.2, -w * 1.25) + ' ' + P(0, 0) + 'Z', '#2B7A3B', '#174A24', 0.9);
    T('M' + P(len * 0.12, 0) + 'L' + P(len * 0.85, 0), 'none', '#1F5C2D', 0.5, 0.7);
    T('M' + P(len * 0.25, -w * 0.55) + 'Q' + P(len * 0.5, -w * 0.85) + ' ' + P(len * 0.75, -w * 0.5), 'none', '#9BE08E', 0.9, 0.85);
  }
  // Kim tiền: nhiều cọng mọng mọc từ gốc, lá kép bóng xếp đôi hai bên
  function drawKimTien() {
    var stems = st === 2
      ? [[53, 24, -14], [60, 31, 0], [67, 25, 14]]
      : st === 3
        ? [[49, 32, -26], [55, 42, -10], [61, 47, 4], [67, 40, 16], [72, 31, 28]]
        : [[47, 38, -32], [52, 50, -16], [58, 58, -3], [63, 56, 8], [68, 48, 20], [73, 37, 32]];
    stems.forEach(function (s) {
      var bx = s[0], h = s[1], lean = s[2];
      var tipX = bx + lean * 0.9, tipY = 80 - h;
      var ctrl = [[bx, 80.6], [bx + lean * 0.15, 80 - h * 0.35], [bx + lean * 0.5, 80 - h * 0.7], [tipX, tipY]];
      var t = tube(ctrl, 1.9, 1);
      T(t.d, '#6E9A3E', '#3F6224', 0.9);
      T(t.side, 'none', '#B4D67A', 0.8, 0.7);
      var n = Math.max(2, Math.round(h / 11));
      for (var j = 0; j < n; j++) {
        var tt = 0.4 + 0.52 * j / Math.max(1, n - 1);
        var p = along(ctrl, tt), q = along(ctrl, Math.min(1, tt + 0.06));
        var dir = Math.atan2(q[1] - p[1], q[0] - p[0]) * 180 / Math.PI;
        [-1, 1].forEach(function (sd) { ktLeaf(p[0], p[1], dir + sd * 52, 10.4 - j * 0.5, 3.6 - j * 0.15); });
      }
      ktLeaf(tipX, tipY, -90 + lean * 0.7, 9.4, 3.3);
    });
    if (st >= 3) {
      // Chồi non xoăn màu xanh nõn
      [[57, 64, -7], [64, 66, 8]].forEach(function (v) {
        T('M' + v[0] + ' 80.4Q' + (v[0] + v[2] * 0.4) + ' ' + (v[1] + 6) + ' ' + (v[0] + v[2] * 0.6) + ' ' + v[1], 'none', '#9CCB5A', 1.8);
        T(leafShape(v[0] + v[2] * 0.6, v[1], -90 + v[2] * 4, 5.4, 2.2), '#B7E07A', '#7FAE45', 0.7);
      });
    }
    if (st === 4) {
      [[40, 44, 4], [56, 24, 5], [80, 44, 4], [68, 28, 6]].forEach(function (v) { coin(v[0], v[1], v[2]); });
      [[33, 50], [88, 50]].forEach(function (v) { lixi(v[0], v[1]); });
    }
  }

  // Trúc phú quý: các ngóng trúc có đốt, xếp thành tháp, buộc ruy băng
  function stalk(x, top, bottom, w) {
    T('M' + f1(x - w) + ' ' + f1(bottom) + 'V' + f1(top + w * 0.6) + 'Q' + f1(x) + ' ' + f1(top - w * 0.4) + ' ' + f1(x + w) + ' ' + f1(top + w * 0.6) + 'V' + f1(bottom) + 'Z', '#86BE48', '#4D7F26', 0.9);
    T('M' + f1(x - w * 0.45) + ' ' + f1(bottom - 1) + 'V' + f1(top + 1.6), 'none', '#C6E58C', 0.8, 0.8);
    for (var y = bottom - 7; y > top + 3; y -= 7) {
      T('M' + f1(x - w - 0.3) + ' ' + f1(y) + 'Q' + f1(x) + ' ' + f1(y + 1) + ' ' + f1(x + w + 0.3) + ' ' + f1(y), 'none', '#4D7F26', 1);
    }
  }
  function tuft(x, y, s) {
    [[-120, 9], [-62, 9.6], [-95, 7.4], [-150, 6.4], [-30, 6.6]].forEach(function (v, i) {
      if (s < 1 && i > 2) return;
      T(leafShape(x, y, v[0], v[1] * s, 1.9 * s), i % 2 ? '#3F9A48' : '#5FB255', '#2A6B31', 0.7);
    });
  }
  function ribbon(x0, x1, y) {
    T('M' + f1(x0) + ' ' + f1(y - 1.6) + 'Q60 ' + f1(y + 1.4) + ' ' + f1(x1) + ' ' + f1(y - 1.6) + 'V' + f1(y + 1.6) + 'Q60 ' + f1(y + 4.6) + ' ' + f1(x0) + ' ' + f1(y + 1.6) + 'Z', '#D7332B', '#9E1F1A', 0.7);
    T('M' + f1(x0) + ' ' + f1(y - 0.2) + 'Q60 ' + f1(y + 2.8) + ' ' + f1(x1) + ' ' + f1(y - 0.2), 'none', '#F2C14E', 0.7);
  }
  function drawTruc() {
    var rows = st === 2
      ? [[[54, 52], [60, 46], [66, 56]]]
      : st === 3
        ? [[[52, 40], [60, 32], [68, 40]], [[46, 56], [53, 52], [60, 50], [67, 52], [74, 56]]]
        : [[[56, 20], [64, 20], [60, 16]], [[46, 40], [52, 36], [58, 34], [64, 34], [70, 36], [76, 40]], [[39, 58], [45, 55], [51, 53], [57, 52], [63, 52], [69, 53], [75, 55], [81, 58]]];
    var w = st === 2 ? 2.2 : 2.5;
    rows.forEach(function (row, ri) {
      row.forEach(function (s) { stalk(s[0], s[1], 80.6, w); });
      row.forEach(function (s, i) { if (i % 2 === 0 || st === 2) tuft(s[0], s[1] + 1, st === 2 ? 0.9 : 1); });
      if (st >= 3) {
        var xs = row.map(function (s) { return s[0]; });
        var lowest = Math.max.apply(null, row.map(function (s) { return s[1]; }));
        ribbon(Math.min.apply(null, xs) - w - 0.6, Math.max.apply(null, xs) + w + 0.6, Math.min(74, lowest + 12));
      }
    });
    if (st === 4) {
      bow(60, 66.6);
      [[42, 50], [80, 50]].forEach(function (v) { lixi(v[0], v[1]); });
      [[51, 24, 5], [69, 24, 5]].forEach(function (v) { coin(v[0], v[1], v[2]); });
    }
    // Sỏi trắng phủ mặt chậu
    [[46, 80.6], [51, 81.4], [57, 81], [63, 81.4], [69, 81], [74, 80.6], [54, 79.8], [66, 79.8]].forEach(function (v, i) {
      front.push(mk(E(v[0], v[1], 2.4, 1.5), i % 2 ? '#F4F1EA' : '#E3DED3', '#B9B2A4', 0.6));
    });
  }

  // Hoa giấy: chùm 3 lá bắc hồng tím, nhụy trắng nhỏ
  function bract(cx, cy, r, rot) {
    for (var k = 0; k < 3; k++) {
      var a = rot + k * 120;
      T(paddle(cx, cy, a, r * 1.05, r * 0.62), c.petal, c.petalK, 0.7);
      T(paddle(cx, cy, a - 8, r * 0.66, r * 0.26), c.petalL, null, 0, 0.7);
      var ar = a * Math.PI / 180;
      T('M' + f1(cx) + ' ' + f1(cy) + 'L' + f1(cx + Math.cos(ar) * r * 0.8) + ' ' + f1(cy + Math.sin(ar) * r * 0.8), 'none', c.vein, 0.5, 0.7);
    }
    T(E(cx, cy, r * 0.2, r * 0.2), '#FFF6DE', '#E6C36A', 0.4);
    [0, 120, 240].forEach(function (d) { var ar = (rot + 60 + d) * Math.PI / 180; T(E(cx + Math.cos(ar) * r * 0.3, cy + Math.sin(ar) * r * 0.3, r * 0.1, r * 0.1), '#FFFFFF'); });
  }

  // Sung: thân bonsai to, tán lá thành từng cụm, chùm quả bám thân và cành
  function drawSung() {
    var tk = tube([[60, 81], [54, 72], [61, 62], [55, 52], [59, 44]], 7, 3.2);
    var brs = [[[56, 64], [44, 58], [32, 54]], [[58, 56], [70, 50], [84, 48]], [[57, 48], [50, 40], [44, 32]], [[59, 45], [66, 36], [72, 28]]];
    brs.forEach(function (b) { var t = tube(b, 2.6, 0.9); T(t.d, c.trunk, c.trunkK, 1.1); });
    T(tk.d, c.trunk, c.trunkK, 1.6);
    T(tk.side, 'none', c.trunkL, 1.4, 0.7);
    T('M57 74q3 -2 1 -6M58 60q-2 -2 0 -5', 'none', c.trunkK, 0.9, 0.6);
    // Rễ nổi trên mặt chậu
    T('M52 81q-4 -1 -8 0.6M68 81q4 -1 8 0.6', 'none', c.trunk, 2.2);
    // Cụm tán (kiểu bonsai đám mây)
    var pads = [[32, 50, 13, 8], [84, 44, 14, 8.6], [44, 28, 13, 8], [72, 24, 14, 9], [58, 14, 12, 7.4]];
    pads.forEach(function (pd) {
      var cx = pd[0], cy = pd[1], rx = pd[2], ry = pd[3];
      T(E(cx, cy + 1.4, rx, ry), c.leafK);
      for (var k = 0; k < 11; k++) {
        var a = rnd() * Math.PI * 2, rr = Math.sqrt(rnd());
        var lx = cx + Math.cos(a) * rx * 0.75 * rr, ly = cy + Math.sin(a) * ry * 0.7 * rr;
        T(leafShape(lx, ly, rnd() * 360, 7.4, 3.2), rnd() < 0.5 ? c.leaf : c.leafL, c.leafK, 0.6);
      }
      T(E(cx - rx * 0.3, cy - ry * 0.45, rx * 0.34, ry * 0.22), c.leafH, null, 0, 0.7);
    });
    // Chùm quả: bám thân, gốc cành và dưới tán
    var spots = [[57, 70], [61, 62], [55, 56], [47, 60], [72, 52], [52, 44], [66, 40], [36, 56], [80, 50]];
    var per = st === 4 ? 3 : 2;
    spots.forEach(function (sp, i) {
      for (var j = 0; j < per; j++) {
        var x = sp[0] + (j - (per - 1) / 2) * 3.4 + (rnd() - 0.5), y = sp[1] + (j % 2) * 2.2 + (rnd() - 0.5);
        var rr = st === 4 ? 2.5 : 2.1;
        if (st === 4) {
          T(E(x, y, rr, rr * 1.08), c.fruit, c.fruitK, 0.8);
          T('M' + f1(x - 0.7) + ' ' + f1(y - rr) + 'q0.7 -1.4 1.4 0', c.fruit, c.fruitK, 0.6);
          T(E(x - 0.8, y - 0.9, 0.8, 0.6), c.fruitL, null, 0, 0.9);
        } else {
          T(E(x, y, rr, rr * 1.08), c.green, '#5E7A2A', 0.8);
          T(E(x - 0.7, y - 0.7, 0.6, 0.5), '#EEF6C8', null, 0, 0.9);
          T(E(x + 0.6, y + 0.6, 0.25, 0.25), '#FFFFFF', null, 0, 0.8);
        }
      }
    });
    if (st === 4) [[30, 57], [86, 52], [62, 30]].forEach(function (v) { lixi(v[0], v[1]); });
  }

  // ---- Cây may mắn thêm (25/12/2026): lộc vừng, mẫu đơn, tùng, lựu ----

  // Lộc vừng: chuỗi hoa đỏ rủ xuống, nhụy chỉ li ti
  function tassel(cx, cy, r) {
    var len = r * (st === 4 ? 3.4 : 2.2);
    T('M' + f1(cx) + ' ' + f1(cy) + 'q' + f1(r * 0.3) + ' ' + f1(len * 0.5) + ' 0 ' + f1(len), 'none', '#7A3A2C', 0.5, 0.8);
    var n = st === 4 ? 6 : 3;
    for (var k = 0; k < n; k++) {
      var y = cy + 1.6 + k * len / n, x = cx + Math.sin(k * 0.9) * 0.6;
      if (st === 4) {
        T(E(x, y, 1.9, 1.4), c.petal, null, 0, 0.9);
        for (var q = 0; q < 4; q++) { var qa = (q * 45 + 200) * Math.PI / 180; T('M' + f1(x) + ' ' + f1(y) + 'l' + f1(Math.cos(qa) * 2.6) + ' ' + f1(Math.sin(qa) * -2.2 + 1.2), 'none', c.petalL, 0.4, 0.9); }
        T(E(x, y + 0.4, 0.5, 0.5), c.center);
      } else T(E(x, y, 1, 1.2), c.bud, c.petalK, 0.3);
    }
  }
  // Mẫu đơn: bông to nhiều lớp cánh
  function peony(cx, cy, r, rot) {
    for (var k = 0; k < 7; k++) { var a = (rot + k * 51.4) * Math.PI / 180; T(E(cx + Math.cos(a) * r * 0.55, cy + Math.sin(a) * r * 0.5, r * 0.5, r * 0.45), c.petalD, c.petalK, 0.6); }
    for (var j = 0; j < 6; j++) { var b = (rot + 25 + j * 60) * Math.PI / 180; T(E(cx + Math.cos(b) * r * 0.32, cy + Math.sin(b) * r * 0.3, r * 0.38, r * 0.34), c.petal, c.petalK, 0.5); }
    T(E(cx, cy, r * 0.34, r * 0.3), c.petalL, c.petalK, 0.4);
    T('M' + f1(cx - r * 0.2) + ' ' + f1(cy) + 'q' + f1(r * 0.2) + ' ' + f1(-r * 0.25) + ' ' + f1(r * 0.4) + ' 0', 'none', c.petalK, 0.5, 0.7);
    T(E(cx, cy + r * 0.05, r * 0.1, r * 0.08), c.center);
  }
  // Tùng: thân xoắn, tán kim xếp tầng như mây
  function needles(cx, cy, rx, ry) {
    T(E(cx, cy + 1.2, rx, ry), c.leafK);
    T(E(cx, cy, rx * 0.92, ry * 0.86), c.leaf);
    for (var k = 0; k < Math.round(rx * 1.3); k++) {
      var a = rnd() * Math.PI * 2, rr = Math.sqrt(rnd());
      var x = cx + Math.cos(a) * rx * 0.8 * rr, y = cy + Math.sin(a) * ry * 0.7 * rr;
      var d = '';
      for (var q = 0; q < 5; q++) { var qa = (-150 + q * 30 + (rnd() - 0.5) * 10) * Math.PI / 180; d += 'M' + f1(x) + ' ' + f1(y) + 'l' + f1(Math.cos(qa) * 3) + ' ' + f1(Math.sin(qa) * 3); }
      T(d, 'none', rnd() < 0.5 ? c.leafL : c.leafK, 0.6, 0.9);
    }
    T(E(cx - rx * 0.3, cy - ry * 0.4, rx * 0.38, ry * 0.22), c.leafH, null, 0, 0.6);
  }
  function drawTung() {
    if (st === 2) {
      var t0 = tube([[60, 81], [57, 72], [62, 64], [59, 56]], 2.8, 1.2);
      T(t0.d, c.trunk, c.trunkK, 1.1);
      [[52, 62, 7, 4.4], [67, 58, 7, 4.4], [59, 52, 6.4, 4]].forEach(function (v) { needles(v[0], v[1], v[2], v[3]); });
      return;
    }
    var big = st === 4;
    var tk = tube([[60, 81], [52, 72], [62, 62], [54, 52], [60, 42]], 7.4, 3);
    var brs = big
      ? [[[55, 68], [42, 64], [28, 62]], [[60, 60], [74, 56], [90, 56]], [[56, 50], [46, 42], [38, 36]], [[58, 45], [68, 36], [78, 32]]]
      : [[[55, 68], [44, 64], [34, 62]], [[60, 60], [72, 56], [84, 56]], [[58, 46], [64, 38], [70, 34]]];
    brs.forEach(function (b) { var t = tube(b, 2.6, 0.9); T(t.d, c.trunk, c.trunkK, 1.1); });
    T(tk.d, c.trunk, c.trunkK, 1.6);
    T(tk.side, 'none', c.trunkL, 1.4, 0.7);
    T('M56 76q3 -3 0 -6M58 60q-3 -2 -1 -6M57 50q2 -2 1 -5', 'none', c.trunkK, 0.9, 0.6);
    T('M50 81q-5 -1 -9 0.8M70 81q5 -1 9 0.8', 'none', c.trunk, 2.2);
    var pads = big
      ? [[28, 58, 14, 7.4], [90, 52, 15, 7.6], [38, 32, 13, 7], [78, 28, 14, 7.4], [60, 16, 15, 8]]
      : [[34, 58, 11, 6.2], [84, 52, 12, 6.4], [70, 30, 11, 6], [56, 26, 10, 5.6]];
    pads.forEach(function (v) { needles(v[0], v[1], v[2], v[3]); });
    if (big) {
      // Quả thông nhỏ + lì xì
      [[44, 36], [74, 33], [64, 20]].forEach(function (v) { T(E(v[0], v[1], 1.6, 2.2), '#A0703E', '#6A4422', 0.6); T('M' + f1(v[0] - 1.2) + ' ' + f1(v[1]) + 'h2.4', 'none', '#6A4422', 0.5); });
      [[24, 64], [94, 58], [50, 38]].forEach(function (v) { lixi(v[0], v[1]); });
    }
  }

  // ---- Cây may mắn thêm (25/12/2026 đợt 2): kim ngân, hoa hồng, cam, xương rồng ----

  // Hoa hồng: bông xoắn nhiều lớp
  function rose(cx, cy, r, rot) {
    T(E(cx, cy, r * 0.95, r * 0.85), c.petalD, c.petalK, 0.6);
    T(E(cx, cy - r * 0.1, r * 0.72, r * 0.62), c.petal, c.petalK, 0.5);
    T('M' + f1(cx - r * 0.45) + ' ' + f1(cy) + 'q' + f1(r * 0.45) + ' ' + f1(-r * 0.6) + ' ' + f1(r * 0.9) + ' 0q' + f1(-r * 0.45) + ' ' + f1(r * 0.4) + ' ' + f1(-r * 0.6) + ' ' + f1(-r * 0.05), 'none', c.petalK, 0.6, 0.8);
    T(E(cx + r * 0.05, cy - r * 0.15, r * 0.25, r * 0.2), c.petalL, null, 0, 0.8);
  }
  // Kim ngân: 3 thân bện, tán lá xoè 5 lá chân vịt
  function palm(cx, cy, s) {
    for (var k = 0; k < 5; k++) { var a = -90 + (k - 2) * 34; T(leafShape(cx, cy, a, 9 * s, 2.8 * s), k % 2 ? c.leafL : c.leaf, c.leafK, 0.7); }
  }
  function drawKimNgan() {
    var big = st >= 3, top = st === 2 ? 56 : st === 3 ? 44 : 38;
    for (var b = 0; b < 3; b++) {
      var d = 'M' + (56 + b * 4) + ' 81';
      for (var y = 81, k = 0; y > top; y -= 6, k++) d += 'Q' + (60 + ((k + b) % 2 ? 6 : -6)) + ' ' + (y - 3) + ' ' + (56 + ((b + k + 1) % 3) * 4) + ' ' + (y - 6);
      T(d, 'none', c.trunkK, 4.4); T(d, 'none', c.trunk, 2.8);
    }
    var pads = st === 2 ? [[54, top - 2, 0.8], [66, top, 0.8], [60, top - 6, 0.9]]
      : st === 3 ? [[42, top + 4, 1], [78, top + 4, 1], [50, top - 6, 1.1], [70, top - 6, 1.1], [60, top - 14, 1.1], [60, top + 2, 1]]
      : [[34, top + 8, 1.1], [86, top + 8, 1.1], [44, top - 4, 1.2], [76, top - 4, 1.2], [52, top - 14, 1.2], [68, top - 14, 1.2], [60, top - 22, 1.2], [60, top + 2, 1.1]];
    pads.forEach(function (v) { T('M60 ' + top + 'L' + v[0] + ' ' + v[1], 'none', '#6E9A3E', 1.2); });
    pads.forEach(function (v) { palm(v[0], v[1], v[2]); });
    if (st === 4) {
      // Nơ đỏ buộc thân, đồng xu, lì xì
      bow(60, 66);
      [[38, top + 10, 4], [82, top + 10, 4]].forEach(function (v) { coin(v[0], v[1], v[2]); });
      [[28, 58], [92, 58]].forEach(function (v) { lixi(v[0], v[1]); });
    }
  }
  // Xương rồng: thân tròn có gân, gai trắng, nở hoa hồng trên đỉnh
  function cactusLobe(cx, cy, rx, ry) {
    T(E(cx, cy, rx, ry), c.leaf, c.leafK, 1.2);
    for (var k = -2; k <= 2; k++) T('M' + f1(cx + k * rx * 0.36) + ' ' + f1(cy - ry * 0.92 + Math.abs(k) * ry * 0.12) + 'Q' + f1(cx + k * rx * 0.5) + ' ' + f1(cy) + ' ' + f1(cx + k * rx * 0.36) + ' ' + f1(cy + ry * 0.92 - Math.abs(k) * ry * 0.12), 'none', c.leafK, 0.7, 0.6);
    for (var q = 0; q < Math.round(rx * 1.4); q++) { var x = cx + (rnd() - 0.5) * rx * 1.5, y = cy + (rnd() - 0.5) * ry * 1.5; if (((x - cx) / rx) * ((x - cx) / rx) + ((y - cy) / ry) * ((y - cy) / ry) > 0.8) continue; T('M' + f1(x - 1) + ' ' + f1(y) + 'h2M' + f1(x) + ' ' + f1(y - 1) + 'v2', 'none', '#FFFFFF', 0.5, 0.9); }
    T(E(cx - rx * 0.4, cy - ry * 0.4, rx * 0.25, ry * 0.3), '#9ED88E', null, 0, 0.5);
  }
  function drawXuongRong() {
    var big = st >= 3;
    if (!big) { cactusLobe(60, 70, 8, 10); return; }
    cactusLobe(60, st === 4 ? 56 : 60, 15, 22);
    cactusLobe(42, 66, 8, 11);
    cactusLobe(79, 62, 8, 12);
    var tops = [[60, st === 4 ? 34 : 38], [42, 55], [79, 50]];
    tops.forEach(function (t, i) {
      if (st === 4) {
        for (var k = 0; k < 8; k++) { var a = k * Math.PI / 4; T(leafShape(t[0], t[1] - 2, a * 180 / Math.PI, i ? 5 : 7, i ? 2 : 2.6), c.petal, c.petalK, 0.5); }
        T(E(t[0], t[1] - 2, i ? 1.6 : 2.2, i ? 1.6 : 2.2), c.center);
      } else T(E(t[0], t[1] - 1, 2, 2.6), c.bud, c.petalK, 0.6);
    });
    if (st === 4) [[30, 56], [90, 52]].forEach(function (v) { lixi(v[0], v[1]); });
    [[48, 80.6], [54, 81.4], [66, 81.2], [72, 80.6]].forEach(function (v, i) { front.push(mk(E(v[0], v[1], 2.2, 1.4), i % 2 ? '#F4F1EA' : '#E3DED3', '#B9B2A4', 0.6)); });
  }

  if (st === 3) [[14, 26, 4.4], [106, 20, 3.6], [104, 62, 2.6]].forEach(function (v) { back.push(mk(star(v[0], v[1], v[2]), '#F7C948')); });
  // Nở rộ: 6 đốm lấp lánh sao 4 cánh quanh mép tán (vàng lõi trắng / trắng viền vàng), sáng lên rồi tắt lần lượt (pet.css .ct-twinkle).
  // Nằm trong vùng tán zooLand chừa cho cây (x 16–104, y 5–62 của khung 120) nên không đè bảng tên, chậu cây bên cạnh.
  // Mỗi đốm: quầng sao mờ to hơn (chỉ hiện ban đêm trong Vườn thú), sao, lõi; `t` = thứ tự sáng.
  var sparks = [];
  if (st === 4) {
    [[25, 22, 8.5, 0], [96, 17, 7, 1], [97, 50, 6, 0], [23, 53, 6.5, 1], [44, 10, 5, 1], [78, 11, 5.5, 0]].forEach(function (v, i) {
      var x = v[0], y = v[1], r = v[2], white = v[3];
      sparks.push({
        t: [0, 3, 1, 4, 2, 5][i],
        halo: star(x, y, r * 1.8),
        star: star(x, y, r),
        core: star(x, y, r * 0.45),
        f: white ? '#FFFFFF' : '#FFD23F',
        k: white ? '#F2B32A' : '#E9A80E',
        c: white ? '#FFE27A' : '#FFFFFF'
      });
    });
  }

  var still = !!props.still;
  return {
    px: size + 'px',
    label: 'Cây ' + c.name.toLowerCase() + ', ' + STAGES[tr][st].toLowerCase(),
    back: back,
    tree: tree,
    pot: pot,
    front: front,
    petals: petals,
    petals2: petals2,
    sparks: sparks,
    twinkle: still ? '' : 'ct-twinkle',
    sway: still || st < 2 ? '' : 'ct-sway',
    fall: still ? '' : 'ct-fall',
    fall2: still ? '' : 'ct-fall2',
    delay: props.delay || '0s'
  };
}
