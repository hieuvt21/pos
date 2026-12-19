<?php

use App\Models\User;
use App\Modules\Core\Support\AppCache;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->artisan('pos:sync');
    $this->admin = User::factory()->create();
    $this->admin->assignRole('admin');
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole('cashier');
});

it('bộ nhớ đệm mặc định tắt; trạng thái chia sẻ cho mọi trang', function () {
    expect(AppCache::props()['enabled'])->toBeFalse();
    $this->actingAs($this->cashier)->get(route('apps.index'))->assertOk()
        ->assertInertia(fn ($p) => $p->where('appCache.enabled', false)->has('appCache.version'));
});

it('chỉ người quản lý cài đặt bật tắt và xóa cache mọi máy được', function () {
    $this->actingAs($this->cashier)->put(route('app-cache.update'), ['enabled' => true])->assertForbidden();
    $this->actingAs($this->cashier)->post(route('app-cache.clear'))->assertForbidden();
    $this->actingAs($this->admin)->put(route('app-cache.update'), [])->assertSessionHasErrors('enabled');

    $this->actingAs($this->admin)->put(route('app-cache.update'), ['enabled' => true])->assertSessionHasNoErrors();
    $on = AppCache::props();
    expect($on['enabled'])->toBeTrue();

    // Xóa mọi máy: đổi mã, vẫn bật
    $this->actingAs($this->admin)->post(route('app-cache.clear'))->assertSessionHasNoErrors();
    expect(AppCache::props())->enabled->toBeTrue()->version->not->toBe($on['version']);

    $this->actingAs($this->admin)->put(route('app-cache.update'), ['enabled' => false]);
    expect(AppCache::props()['enabled'])->toBeFalse();
});

it('service worker chỉ giữ tệp tĩnh, không giữ trang hay số liệu', function () {
    preg_match('#const STATIC = /(.+)/;#', file_get_contents(public_path('sw.js')), $m);
    $static = '#'.str_replace('\/', '/', $m[1]).'#';

    foreach (['/build/assets/app-abc.js', '/avatars/a01.svg', '/uploads/branding/logo.png', '/apps/main/icon-any-192.png'] as $path) {
        expect($path)->toMatch($static);
    }
    foreach (['/', '/sales', '/inventory', '/customers', '/notifications', '/apps', '/build/manifest.json', '/sw.js', '/apps/main/manifest.webmanifest'] as $path) {
        expect($path)->not->toMatch($static);
    }
});
