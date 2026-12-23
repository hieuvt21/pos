import '../css/ui.css';
import 'primeicons/primeicons.css';
import './composables/useUiSettings'; // áp dụng ảnh nền đã lưu ngay khi mở app
import { getBrandName, setBrandName } from './composables/useBranding';
import { applyAppCache } from './composables/useAppCache';
import { applyPwa, rememberApp, startInstallApp } from './composables/useInstallApp';
import { installAutoCapitalize } from './utils/autoCapitalize';
import { viLocale } from './utils/primevueLocale';
import AppShell from './Layouts/AppShell.vue';
import PortalShell from './Layouts/PortalShell.vue';

installAutoCapitalize(); // quy tắc chung: tự viết hoa chữ cái đầu ở mọi ô nhập chữ
startInstallApp(); // bắt lời mời cài app của trình duyệt càng sớm càng tốt

import { createInertiaApp, router } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';

import PrimeVue from 'primevue/config';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';
import { definePreset } from '@primeuix/themes';
import Aura from '@primeuix/themes/aura';

// Aura với màu chủ đạo teal. Nút/điểm nhấn dùng sắc đậm hơn để chữ trắng đủ tương phản.
// Màu thật do cài đặt "Giao diện" của cửa hàng quyết định (xem composables/useBranding.js).
const Pos = definePreset(Aura, {
    semantic: {
        primary: {
            50: '{teal.50}',
            100: '{teal.100}',
            200: '{teal.200}',
            300: '{teal.300}',
            400: '{teal.400}',
            500: '{teal.500}',
            600: '{teal.600}',
            700: '{teal.700}',
            800: '{teal.800}',
            900: '{teal.900}',
            950: '{teal.950}',
        },
        colorScheme: {
            light: {
                primary: {
                    color: '{primary.700}',
                    inverseColor: '#ffffff',
                    hoverColor: '{primary.800}',
                    activeColor: '{primary.900}',
                },
            },
        },
    },
});

/*
 * Tìm trang Vue ở 2 nơi:
 *  - resources/js/Pages/**                                  (trang chung, nếu có)
 *  - app/Modules/<Module>/Resources/js/Pages/**             (trang của từng module)
 * Tên trang = phần sau "Pages/", ví dụ Inertia::render('Users/Index')
 * -> app/Modules/Core/Resources/js/Pages/Users/Index.vue
 * Tên trang phải duy nhất giữa các module.
 * Partials, pet là mảnh của trang, không phải trang: loại ra để không bị tách thành nhiều file nhỏ (mỗi trang tải ít file hơn).
 */
const pages = import.meta.glob([
    './Pages/**/*.vue',
    '../../app/Modules/*/Resources/js/Pages/**/*.vue',
    '!../../app/Modules/*/Resources/js/Pages/**/{Partials,pet}/**',
]);

const pageMap = Object.fromEntries(
    Object.entries(pages).map(([path, loader]) => [
        path.replace(/^.*\/Pages\//, '').replace(/\.vue$/, ''),
        loader,
    ]),
);

// Trang không dùng khung app: đăng nhập, đổi mật khẩu lần đầu, bản in
const NO_SHELL = /^(Auth\/|Sales\/Print$|Portal\/(Login|Password)$)/;
const layoutOf = (name) => (NO_SHELL.test(name) ? null : name.startsWith('Portal/') ? PortalShell : AppShell); // Portal/* = trang của khách

createInertiaApp({
    // Tiêu đề tab: "Trang - Tên cửa hàng" (tên lấy từ cài đặt Giao diện)
    title: (title) => (title ? `${title} - ${getBrandName()}` : getBrandName()),
    resolve: (name) => {
        const loader = pageMap[name];
        if (!loader) throw new Error(`Không tìm thấy trang Vue: "${name}"`);
        return loader();
    },
    // Khung app (menu, thanh trên) giữ nguyên khi đổi trang
    layout: layoutOf,
    setup({ el, App, props, plugin }) {
        setBrandName(props.initialPage?.props?.branding?.name);
        // Đổi trang thì đổi manifest + biểu tượng app theo (vd. trang Chấm công gợi ý cài app Chấm công)
        applyPwa(props.initialPage?.props?.pwa);
        rememberApp(props.initialPage, true); // mở từ biểu tượng app riêng (vd. Chấm công) thì chỉ hiện trang của app đó
        applyAppCache(props.initialPage); // bộ nhớ đệm: theo công tắc ở Hệ thống → Cài đặt app
        // Sắp lưu / xóa gì đó thì bỏ các trang đã tải trước, không để hiện số liệu cũ
        router.on('before', (event) => {
            if (event.detail.visit.method !== 'get') router.flushAll();
        });
        // navigate: đổi trang, lùi/tiến; success: cả khi lưu form ở lại trang (vd. đổi tên app)
        router.on('navigate', (event) => {
            applyPwa(event.detail.page.props.pwa);
            rememberApp(event.detail.page);
        });
        router.on('success', (event) => {
            applyPwa(event.detail.page.props.pwa);
            applyAppCache(event.detail.page);
        });

        return createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(PrimeVue, {
                locale: viLocale, // lịch chọn ngày... bằng tiếng Việt, tuần bắt đầu từ thứ hai
                theme: {
                    preset: Pos,
                    options: {
                        darkModeSelector: false,
                        // Để class Tailwind ghi đè được PrimeVue (khớp thứ tự @layer trong app.css)
                        cssLayer: { name: 'primevue', order: 'theme, base, primevue' },
                    },
                },
            })
            .use(ToastService)
            .use(ConfirmationService)
            .mount(el);
    },
    progress: { color: '#0F766E' },
});
