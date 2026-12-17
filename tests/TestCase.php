<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Trang Inertia của module nằm ở app/Modules/*/Resources/js/Pages: khai báo để kiểm tra "trang có tồn tại"
        // tìm được (cần cho loadDeferredProps / reload khi test các phần tải sau).
        config(['inertia.pages.paths' => [resource_path('js/Pages'), ...glob(app_path('Modules/*/Resources/js/Pages'), GLOB_ONLYDIR)]]);
    }
}
