<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import ConfirmDialog from 'primevue/confirmdialog';
import Menu from 'primevue/menu';
import Toast from 'primevue/toast';
import BrandMark from '@/Components/BrandMark.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useBranding } from '@/composables/useBranding';
import { useCurrentRoute } from '@/composables/useCurrentRoute';
import { useFeatures } from '@/composables/useFeatures';

/**
 * Khung trang của khách (module Portal, trang `Portal/*`): logo cửa hàng, các mục, menu tài khoản.
 * Máy tính, máy tính bảng: các mục nằm trên thanh trên; điện thoại: thanh dưới cùng, vừa tầm ngón cái.
 */
defineOptions({ inheritAttrs: false });

const page = usePage();
const toast = useToast();
const { branding } = useBranding();
const { current } = useCurrentRoute();
const { on } = useFeatures();
const menu = ref();

const customer = computed(() => page.props.portal ?? {});
const tabs = computed(() =>
    [
        { route: 'portal.home', label: 'Trang chủ', icon: 'pi pi-home' },
        on('packages') && { route: 'portal.packages', label: 'Gói của tôi', icon: 'pi pi-ticket' },
        { route: 'portal.purchases', label: 'Mua hàng', icon: 'pi pi-receipt' },
        on('appointments') && { route: 'portal.bookings', label: 'Lịch hẹn', icon: 'pi pi-calendar' },
    ].filter(Boolean),
);
const isCurrent = (t) => current(t.route);

const menuItems = [
    { label: 'Đổi mật khẩu', icon: 'pi pi-key', command: () => router.visit(route('portal.password.edit')) },
    { separator: true },
    { label: 'Đăng xuất', icon: 'pi pi-sign-out', command: () => router.post(route('portal.logout')) },
];

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) toast.add({ severity: 'success', summary: flash.success, life: 4000 });
        if (flash?.error) toast.add({ severity: 'error', summary: flash.error, life: 6000 });
    },
    { immediate: true },
);
</script>

<template>
    <div class="pt-shell">
        <header class="pt-top glass">
            <Link :href="route('portal.home')" class="pt-brand" :aria-label="`${branding.name}, trang chủ`">
                <BrandMark :logo="branding.logo" :name="branding.name" />
                <span>{{ branding.name }}</span>
            </Link>

            <nav class="pt-tabs" aria-label="Các mục">
                <Link v-for="t in tabs" :key="t.route" :href="route(t.route)" class="pt-tab" :class="{ 'is-on': isCurrent(t) }" :aria-current="isCurrent(t) ? 'page' : undefined">
                    <i :class="t.icon" aria-hidden="true" />
                    <span>{{ t.label }}</span>
                </Link>
            </nav>

            <button type="button" class="app-userbtn pt-user" aria-haspopup="true" :aria-label="`Tài khoản ${customer.name ?? ''}`" @click="(e) => menu.toggle(e)">
                <UserAvatar :name="customer.name" :url="customer.avatar_url" />
                <i class="pi pi-chevron-down app-chev" aria-hidden="true" />
            </button>
            <Menu ref="menu" :model="menuItems" popup />
        </header>

        <main class="pt-main"><slot /></main>

        <Toast position="top-right" />
        <ConfirmDialog />
    </div>
</template>

<style>
.pt-shell { display: flex; flex-direction: column; min-height: 100vh; max-width: 68rem; margin: 0 auto; padding: 0 1rem 1.5rem; }
.pt-top { position: sticky; top: 0.75rem; z-index: 20; display: flex; align-items: center; gap: var(--app-gap-sm); min-height: 3.75rem; margin: 0.75rem 0 var(--app-gap-card); padding: 0.35rem 0.6rem 0.35rem 0.9rem; border-radius: var(--app-radius); }
.pt-brand { display: flex; align-items: center; gap: 0.6rem; min-width: 0; margin-right: auto; color: inherit; font-size: 1.05rem; font-weight: 700; text-decoration: none; }
.pt-brand > span:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pt-tabs { display: flex; gap: 0.25rem; }
.pt-tab { display: flex; align-items: center; gap: 0.45rem; min-height: 2.75rem; padding: 0 0.9rem; border-radius: 0.8rem; color: var(--app-muted); font-weight: 500; text-decoration: none; white-space: nowrap; }
.pt-tab:hover { background: var(--app-hover, rgba(255, 255, 255, 0.7)); color: var(--app-text); }
.pt-tab.is-on { background: var(--app-primary-soft); color: var(--app-primary); font-weight: 600; }
.pt-tab:focus-visible, .pt-brand:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.pt-user { flex: none; min-height: 2.75rem; }
.pt-main { display: flex; flex: 1; flex-direction: column; gap: var(--app-gap-card); min-width: 0; }

/* Máy tính bảng dọc: bỏ biểu tượng cho đủ chỗ */
@media (min-width: 768px) and (max-width: 860px) {
    .pt-tab i { display: none; }
    .pt-tab { padding: 0 0.7rem; }
}
/* Điện thoại: các mục xuống thanh dưới cùng */
@media (max-width: 767px) {
    .pt-shell { padding: 0 0.75rem calc(5.25rem + env(safe-area-inset-bottom)); }
    /* backdrop-filter của thanh trên làm position: fixed bên trong bị neo theo nó, nên bỏ ở điện thoại */
    .pt-top { -webkit-backdrop-filter: none; backdrop-filter: none; background: #fff; }
    .pt-tabs { position: fixed; right: 0; bottom: 0; left: 0; z-index: 30; justify-content: space-around; gap: 0; padding: 0.25rem 0.25rem calc(0.25rem + env(safe-area-inset-bottom)); border-top: 1px solid var(--app-line); background: #fff; }
    .pt-tab { flex: 1 1 0; flex-direction: column; justify-content: center; gap: 0.2rem; min-height: 3.4rem; padding: 0 0.2rem; font-size: 0.78rem; }
    .pt-tab i { font-size: 1.2rem; }
    .pt-tab.is-on { background: transparent; }
}
</style>
