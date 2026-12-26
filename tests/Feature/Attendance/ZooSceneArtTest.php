<?php

// Vườn thú (26/12/2026, quyết định #166): giữ các chỉnh sửa hình vẽ trong mã Vue / JS (không có máy chủ nào kiểm được phần này)

function zooSrc(string $file): string
{
    return file_get_contents(app_path('Modules/Attendance/Resources/js/Pages/Attendance/pet/'.$file));
}

it('cây nở rộ: không còn vòng sáng tròn sau cây, thay bằng 6 đốm lấp lánh nháy lần lượt, giảm chuyển động thì đứng yên', function () {
    $art = zooSrc('treeArt.js');
    expect($art)->not->toContain("'#FFF3D1'")->not->toContain("'#FFE9B0'") // hai lớp hào quang cũ
        ->toContain('sparks.push(')->toContain("twinkle: still ? '' : 'ct-twinkle'");
    preg_match('/var sparks = \[\];\n\s+if \(st === 4\) \{\n\s+(\[\[.*?\]\])\.forEach/s', $art, $m);
    expect($m)->not->toBeEmpty();
    preg_match_all('/\[\d+, \d+, [\d.]+, [01]\]/', $m[1], $sparks);
    expect($sparks[0])->toHaveCount(6);

    $css = zooSrc('pet.css');
    expect($css)->toContain('@keyframes ctTwinkle')->toContain('.zs.is-night .ct-spark-halo')
        ->toMatch('/prefers-reduced-motion: reduce\) \{\s+\.ct-spark, \.ct-twinkle \.ct-spark \{ animation: none; opacity: 0\.55;/');
});

it('thuyền giấy to gấp 2,5–3 lần trước (30 đơn vị), đường trôi có đủ điểm trong zoo.css', function () {
    $land = zooSrc('zooLand.js');
    preg_match('/^const BOAT_K = ([\d.]+);/m', $land, $k);
    preg_match('/^const BOAT_N = (\d+);/m', $land, $n);
    expect((float) $k[1] * 32 / 30)->toBeGreaterThanOrEqual(2.5)->toBeLessThanOrEqual(3);

    preg_match('/@keyframes zlBoat \{(.*?)\n\}/s', zooSrc('zoo.css'), $frames);
    preg_match_all('/translate\(var\(--x(\d+)\)/', $frames[1], $points);
    expect(array_map('intval', $points[1]))->toBe(range(0, (int) $n[1] - 1));
});

it('không còn máng nước: thú uống ở bờ sông và đài phun nước, chạm vào đó để gọi thú ra uống', function () {
    expect(zooSrc('ZooToy.vue'))->not->toContain("kind === 'water'");
    expect(zooSrc('zooLand.js'))->not->toMatch('/^    water: \[/m')
        ->toContain('function bank(x)')->toContain('function fountain(gap)')->toContain('water: waterHit(p)');
    expect(zooSrc('ZooScene.vue'))->not->toContain("water: { label: 'Máng nước'")
        ->toContain("fountain: { label: 'Đài phun nước'")->toContain("river: { label: 'Sông'")
        ->toContain('class="zs-drink is-river"')->toContain('class="zs-drink is-fountain"');
});

it('điện thoại: nút "Thú của tôi" nằm ở hàng dưới dải vườn, ngoài cảnh, cao ít nhất 40px', function () {
    $vue = zooSrc('ZooScene.vue');
    expect(substr_count($vue, 'class="zs-mine"'))->toBe(1)
        ->and(strpos($vue, 'class="zs-mine"'))->toBeGreaterThan(strpos($vue, '<div v-if="!wide" class="zs-swipe"'));

    preg_match('/\n\.zs-mine \{(.*?)\n\}/s', zooSrc('zoo.css'), $rule);
    expect($rule[1])->not->toContain('position: absolute')->toContain('min-height: 2.5rem');
});
