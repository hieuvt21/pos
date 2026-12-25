/* eslint-disable */
// Thú và cây trang trí trong Vườn thú (không thuộc game). Mỗi loại vẽ trong khung 40×40, trả về [{d, f, k, w, o}].
// kind: buom | chim | ga | ca | oc | cay | buihoa | huongduong | nam | co | ao
export const DECOR_KINDS = ['buom', 'chim', 'ga', 'ca', 'oc', 'cay', 'buihoa', 'huongduong', 'nam', 'co', 'ao'];
export function decorArt(kind, opt) {
  opt = opt || {};
  var tint = opt.tint || 0; // 0..2: đổi màu cho đa dạng
  var out = [];
  function f1(n) { return Math.round(n * 10) / 10; }
  function E(cx, cy, rx, ry) { return 'M' + f1(cx - rx) + ' ' + f1(cy) + 'a' + f1(rx) + ' ' + f1(ry) + ' 0 1 0 ' + f1(2 * rx) + ' 0a' + f1(rx) + ' ' + f1(ry) + ' 0 1 0 ' + f1(-2 * rx) + ' 0Z'; }
  function A(d, f, k, w, o) { out.push({ d: d, f: f || 'none', k: k || 'none', w: w || 0, o: o == null ? 1 : o }); }
  var INK = '#3A2B27';
  if (kind === 'buom') {
    var BW = [['#F7A541', '#C46A12'], ['#8EC5F2', '#3F7FB8'], ['#F49AC1', '#C2508A']][tint % 3];
    A('M20 20C12 8 4 10 5 17C6 22 12 23 20 21Z', BW[0], BW[1], 1);
    A('M20 20C28 8 36 10 35 17C34 22 28 23 20 21Z', BW[0], BW[1], 1);
    A('M20 21C14 24 9 29 12 32C15 34 18 28 20 22Z', BW[0], BW[1], 1);
    A('M20 21C26 24 31 29 28 32C25 34 22 28 20 22Z', BW[0], BW[1], 1);
    A(E(11, 16, 2.2, 2.2), '#FFFFFF', null, 0, 0.8); A(E(29, 16, 2.2, 2.2), '#FFFFFF', null, 0, 0.8);
    A('M20 14V29', 'none', INK, 2.2);
    A('M20 14q-2 -4 -4 -5M20 14q2 -4 4 -5', 'none', INK, 0.8);
  } else if (kind === 'chim') {
    var BC = [['#C98A5A', '#8A5530'], ['#6FA8DC', '#3D6E9E'], ['#F2C14E', '#B88A1E']][tint % 3];
    A('M8 24C8 16 16 13 24 15C30 16 33 21 31 25C28 30 14 31 8 24Z', BC[0], BC[1], 1.2);
    A('M10 25C14 28 24 28 29 25C26 29 14 30 10 25Z', '#FFF3E0', null, 0, 0.9);
    A('M17 19C20 12 27 10 29 13C27 17 22 20 17 21Z', BC[1], BC[1], 1);
    A('M8 22L2 19L4 25Z', BC[1], BC[1], 1);
    A('M31 19L36 20.5L31 22Z', '#F29A38', '#C9711E', 0.8);
    A(E(28, 18, 1.2, 1.2), INK);
    A('M18 30v4M22 30v4', 'none', '#C9711E', 1);
  } else if (kind === 'ga') {
    A(E(20, 26, 10, 9), '#FFE066', '#D9A824', 1.2);
    A(E(23, 15, 6.5, 6), '#FFE066', '#D9A824', 1.2);
    A('M13 25C9 22 8 28 12 30', '#FFD23F', '#D9A824', 1);
    A('M28.5 15L33 16.4L28.5 18Z', '#F29A38', '#C9711E', 0.8);
    A(E(25, 14, 1.1, 1.3), INK);
    A('M22 9q1 -3 2 0q1 -2.6 2 0', 'none', '#E8603C', 1.4);
    A('M17 35v3M23 35v3M15.6 38h3M21.6 38h3', 'none', '#F29A38', 1.2);
    A(E(26.5, 17, 1.4, 0.8), '#F6A3A3', null, 0, 0.7);
  } else if (kind === 'ca') {
    var FC = [['#F78A3C', '#C2581A'], ['#F2C14E', '#B88A1E'], ['#F06C6C', '#B03A3A']][tint % 3];
    A('M6 20C10 13 22 12 28 20C22 28 10 27 6 20Z', FC[0], FC[1], 1);
    A('M27 20L35 14L33 20L35 26Z', FC[0], FC[1], 1);
    A('M14 15q4 -4 8 -1', FC[1], FC[1], 0.8);
    A(E(11, 19, 1.4, 1.4), '#FFFFFF'); A(E(11.2, 19, 0.7, 0.7), INK);
    A('M18 16q2 4 0 8M22 16q2 4 0 8', 'none', '#FFFFFF', 0.8, 0.5);
  } else if (kind === 'oc') {
    A('M6 33C6 30 12 29 22 29C30 29 34 31 35 33Z', '#C9D9A0', '#7E9A5A', 1);
    A(E(19, 23, 8, 7.4), '#E0A458', '#9A6428', 1.2);
    A('M19 23m-4.5 0a4.5 4.2 0 1 0 9 0a3 2.8 0 1 0 -6 0a1.6 1.4 0 1 0 3 0', 'none', '#9A6428', 1);
    A('M31 30q1 -6 3 -8M33 30q2 -5 5 -6', 'none', '#7E9A5A', 1);
    A(E(34, 22, 0.9, 0.9), INK); A(E(38, 24, 0.9, 0.9), INK);
  } else if (kind === 'cay') {
    var TC = [['#5DA85A', '#3B7A3E', '#86C77A'], ['#7BB04E', '#4F7F2E', '#A6D27A'], ['#4E9A72', '#2F6B4F', '#7CC29A']][tint % 3];
    A('M18 39L19 24h2l1 15Z', '#8A5A3A', '#5A3820', 1);
    A(E(20, 16, 13, 12), TC[1]);
    A(E(13, 19, 7, 6.4), TC[0], TC[1], 1); A(E(27, 19, 7, 6.4), TC[0], TC[1], 1);
    A(E(20, 11, 9, 8), TC[0], TC[1], 1);
    A(E(16, 8, 4, 2.6), TC[2], null, 0, 0.8);
    A(E(20, 39.4, 9, 1.4), '#2B2A28', null, 0, 0.08);
  } else if (kind === 'buihoa') {
    var HC = [['#F6A3BE', '#D9668A'], ['#FFFFFF', '#C9C2D6'], ['#F7C948', '#D99A1E']][tint % 3];
    A('M4 36C4 26 12 22 20 22C28 22 36 26 36 36Z', '#5DA85A', '#3B7A3E', 1.2);
    A(E(12, 28, 6, 4.4), '#73B866', null, 0, 0.9); A(E(26, 27, 6, 4.4), '#73B866', null, 0, 0.9);
    [[10, 27], [17, 24], [24, 25], [30, 30], [14, 32], [22, 31]].forEach(function (p) {
      for (var k = 0; k < 5; k++) { var a = k * 1.2566; A(E(p[0] + Math.cos(a) * 1.6, p[1] + Math.sin(a) * 1.6, 1.4, 1.4), HC[0], HC[1], 0.5); }
      A(E(p[0], p[1], 0.8, 0.8), '#F2A541');
    });
  } else if (kind === 'huongduong') {
    A('M20 38V16', 'none', '#5E8A3A', 2);
    A('M20 30C14 30 11 26 12 24C16 24 19 27 20 30Z', '#6DAA4A', '#4C7F30', 0.8);
    A('M20 26C26 26 29 22 28 20C24 20 21 23 20 26Z', '#6DAA4A', '#4C7F30', 0.8);
    for (var k = 0; k < 12; k++) { var a = k * Math.PI / 6; A(E(20 + Math.cos(a) * 6, 12 + Math.sin(a) * 6, 2.6, 2.6), '#FFC83D', '#D99A1E', 0.6); }
    A(E(20, 12, 4.4, 4.4), '#7A4A26', '#5A3418', 0.8);
    A(E(19, 11, 1.4, 1.2), '#9A6A3E', null, 0, 0.8);
  } else if (kind === 'nam') {
    A('M15 36v-8h6v8Z', '#FFF6E6', '#C9B08A', 1);
    A('M8 28C8 20 13 16 18 16C23 16 28 20 28 28Z', '#E8503C', '#A8301E', 1.2);
    A(E(13, 23, 1.8, 1.6), '#FFFFFF'); A(E(21, 21, 2.2, 1.8), '#FFFFFF'); A(E(24, 26, 1.4, 1.2), '#FFFFFF');
    A('M27 36v-5h4v5Z', '#FFF6E6', '#C9B08A', 0.9);
    A('M24 31C24 27 27 25 29 25C31 25 34 27 34 31Z', '#F2A541', '#B87A1E', 1);
  } else if (kind === 'co') {
    ['M8 38q1 -10 -3 -16', 'M12 38q0 -12 4 -18', 'M16 38q1 -8 -1 -12', 'M20 38q0 -14 2 -20', 'M24 38q1 -9 5 -14', 'M28 38q0 -11 -2 -16', 'M32 38q1 -8 4 -11'].forEach(function (d, i) { A(d, 'none', i % 2 ? '#5DA85A' : '#7BBF5E', 2); });
  } else if (kind === 'ao') {
    // Ao nhỏ 40×24 (vẽ trong khung 40×40, phần trên trống)
    A('M2 28C2 20 10 17 20 17C30 17 38 20 38 28C38 35 30 38 20 38C10 38 2 35 2 28Z', '#BFE3F2', '#7FB8D2', 1.4);
    A('M6 28C6 22 12 20 20 20C28 20 34 22 34 28C34 33 28 35 20 35C12 35 6 33 6 28Z', '#8FCFE8');
    A('M10 25q3 -1.6 6 0M24 31q3 -1.6 6 0', 'none', '#FFFFFF', 1, 0.7);
    A('M27 24a4 2.6 0 1 0 0.1 0Z', '#6DB050', '#3F7A2C', 0.8);
    A('M27 24l3.6 1', 'none', '#3F7A2C', 0.8);
    A(E(13, 31, 3, 1.8), '#6DB050', '#3F7A2C', 0.8);
    A(E(30, 23, 1.6, 1.2), '#F6A3BE', '#D9668A', 0.5);
    [6, 34].forEach(function (x) { A('M' + x + ' 22q-1 -6 -3 -8M' + (x + 1) + ' 22q0 -7 2 -9', 'none', '#7BAF4E', 1.4); });
  }
  return out;
}
