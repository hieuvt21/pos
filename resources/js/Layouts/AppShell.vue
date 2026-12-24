<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import ConfirmDialog from 'primevue/confirmdialog';
import Drawer from 'primevue/drawer';
import Menu from 'primevue/menu';
import Toast from 'primevue/toast';
import InstallAppBanner from '@/Components/InstallAppBanner.vue';
import InstallAppHelp from '@/Components/InstallAppHelp.vue';
import NotificationBell from '@/Components/NotificationBell.vue';
import PasswordGateDialog from '@/Components/PasswordGateDialog.vue';
import SidebarNav from '@/Components/SidebarNav.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { PREFETCH_FOR, useAppCache } from '@/composables/useAppCache';
import { useAutoHideAside } from '@/composables/useAutoHideAside';
import { useBranding } from '@/composables/useBranding';
import { useCurrentRoute } from '@/composables/useCurrentRoute';
import { routeMatches, useAppMode } from '@/composables/useInstallApp';
import { usePermission } from '@/composables/usePermission';
import { shellTitle } from '@/composables/useShellTitle';
import { useUiSettings } from '@/composables/useUiSettings';
import { roleLabel } from '@/utils/labels';

/**
 * Khung app: menu, thanh trên, chuông, toast. app.js gắn làm layout chung (persistent layout của Inertia) nên
 * đổi trang thì khung giữ nguyên, chỉ nội dung thay. Không đọc window.location / route().current() trực tiếp ở đây:
 * dùng useCurrentRoute để tự cập nhật theo trang. Tên trang do <AppLayout title> của từng trang đặt.
 */
defineOptions({ inheritAttrs: false });

const page = usePage();
const toast = useToast();
const { user, roles } = usePermission();
const { settings } = useUiSettings();
const { current } = useCurrentRoute();
const { prefetch, prefetchOnTouch } = useAppCache();
useBranding(); // áp dụng màu chủ đề của cửa hàng

const drawerOpen = ref(false);
const userMenu = ref();
const aside = ref(null);
const { open: asideOpen, on: asideOn } = useAutoHideAside(aside); // chế độ tự ẩn: khi nào mở rộng thanh bên

const roleText = computed(() => roles.value.map(roleLabel).join(', '));
// Mở từ biểu tượng app riêng (vd. app Chấm công): chỉ còn trang của app đó
const { scope, inScope } = useAppMode();
// Trang ngoài app riêng vẫn mở được trong app riêng: hồ sơ, đổi mật khẩu
const APP_ALWAYS = ['profile.*', 'password.*'];

// Nút tắt trên thanh trên (POS, Gói của khách, Lịch hẹn...): server lọc theo quyền, khai báo ở module.php
const shortcuts = computed(() => (page.props.shortcuts ?? []).filter((s) => !scope.value || inScope(s.route)));

// Lỡ mở trang khác trong app riêng (vd. bấm thông báo đơn hàng) thì quay về trang của app;
// trong lúc chờ thì ẩn nội dung trang đó để không bị hiện thoáng qua
const leaving = ref(false);
watch(
    () => [page.url, scope.value?.key],
    () => {
        const s = scope.value;
        const name = current();
        leaving.value = !!s && !!name && !inScope(name) && !APP_ALWAYS.some((p) => routeMatches(name, p));
        if (leaving.value) router.visit(s.home, { replace: true });
    },
    { immediate: true, flush: 'post' },
);
const isCurrent = (s) => current(s.match ?? s.route);
const badgeText = (n) => (n > 99 ? '99+' : String(n));

// Dưới 1280px (điện thoại, máy tính bảng dọc và ngang): nút gom lối tắt (chị Ngọc chọn 18/12/2026) hiện tổng số của các nút tắt và mở menu các nút tắt
const scMenu = ref();
const scBadge = computed(() => shortcuts.value.reduce((n, s) => n + (Number(s.badge) || 0), 0));
const scItems = computed(() =>
    shortcuts.value.map((s) => ({
        // label: tên đọc cho trình đọc màn hình (kèm số), text: chữ hiện trên menu
        label: s.badge ? `${s.label}, ${s.badge} ${s.badge_label ?? ''}`.trim() : s.label,
        text: s.label,
        icon: s.icon,
        url: route(s.route),
        badge: s.badge,
        current: isCurrent(s),
    })),
);

// Đổi trang thì đóng menu đang mở (khung app không dựng lại nên không tự đóng)
watch(
    () => page.url,
    () => {
        drawerOpen.value = false;
        scMenu.value?.hide();
    },
);

const userItems = computed(() => [
    { label: 'Hồ sơ cá nhân', icon: 'pi pi-user', command: () => router.visit(route('profile.edit')) },
    { separator: true },
    { label: 'Đăng xuất', icon: 'pi pi-sign-out', command: () => router.post(route('logout')) },
]);

// Hiện thông báo flash từ server (with('success') / with('error'))
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) toast.add({ severity: 'success', summary: flash.success, life: 3000 });
        if (flash?.error) toast.add({ severity: 'error', summary: flash.error, life: 5000 });
    },
    { immediate: true },
);
</script>

<template>
    <div class="app-shell" :data-sidebar="settings.sidebarMode">
        <div class="app-rail">
            <aside ref="aside" class="app-aside glass" :class="{ 'is-open': asideOpen }" v-on="asideOn">
                <SidebarNav pinnable />
            </aside>
        </div>

        <div class="app-main">
            <header class="app-top glass">
                <Button
                    class="app-burger"
                    icon="pi pi-bars"
                    text
                    rounded
                    severity="secondary"
                    aria-label="Mở menu"
                    @click="drawerOpen = true"
                />
                <h1 class="app-title">{{ shellTitle }}</h1>

                <nav v-if="shortcuts.length" class="app-shortcuts" :class="{ 'has-many': shortcuts.length > 1 }" aria-label="Lối tắt">
                    <Link
                        v-for="s in shortcuts"
                        :key="s.route"
                        :href="route(s.route)"
                        class="app-sc"
                        :prefetch="prefetch"
                        :cacheFor="PREFETCH_FOR"
                        @touchstart.passive="prefetchOnTouch(route(s.route))"
                        :class="{ 'app-sc-dark': s.dark, 'is-active': isCurrent(s) }"
                        :aria-current="isCurrent(s) ? 'page' : undefined"
                        :aria-label="s.badge ? `${s.label}, ${s.badge} ${s.badge_label ?? ''}`.trim() : s.label"
                        :title="s.badge ? `${s.label} (${s.badge} ${s.badge_label ?? ''})`.trim() : s.label"
                    >
                        <i :class="s.icon" aria-hidden="true" />
                        <span class="app-sc-label">{{ s.label }}</span>
                        <span v-if="s.badge" class="app-sc-badge" aria-hidden="true">{{ badgeText(s.badge) }}</span>
                    </Link>
                </nav>

                <!-- Dưới 1280px (điện thoại, máy tính bảng dọc và ngang): từ 2 nút tắt thì gom vào một nút mở menu, để tên trang đủ chỗ (ui.css ẩn dải nút tắt) -->
                <template v-if="shortcuts.length > 1">
                    <button
                        type="button"
                        class="app-sc app-sc-more"
                        :class="{ 'is-active': shortcuts.some(isCurrent) }"
                        aria-haspopup="true"
                        :aria-label="scBadge ? `Lối tắt, ${scBadge} mục cần xem` : 'Lối tắt'"
                        title="Lối tắt"
                        @click="(e) => scMenu.toggle(e)"
                    >
                        <i class="pi pi-th-large" aria-hidden="true" />
                        <span v-if="scBadge" class="app-sc-badge" aria-hidden="true">{{ badgeText(scBadge) }}</span>
                    </button>
                    <Menu ref="scMenu" :model="scItems" popup class="app-sc-menu">
                        <template #item="{ item, props }">
                            <Link
                                :href="item.url"
                                v-bind="props.action"
                                :class="{ 'is-active': item.current }"
                                :aria-current="item.current ? 'page' : undefined"
                            >
                                <i :class="item.icon" aria-hidden="true" />
                                <span>{{ item.text }}</span>
                                <span v-if="item.badge" class="app-sc-badge" aria-hidden="true">{{ badgeText(item.badge) }}</span>
                            </Link>
                        </template>
                    </Menu>
                </template>

                <NotificationBell v-if="user?.id" :userId="user.id" />

                <button type="button" class="app-userbtn" aria-haspopup="true" @click="(e) => userMenu.toggle(e)">
                    <UserAvatar :name="user?.name" :url="user?.avatar_url" />
                    <span class="app-userinfo">
                        <strong>{{ user?.name }}</strong>
                        <small>{{ roleText }}</small>
                    </span>
                    <i class="pi pi-chevron-down app-chev" aria-hidden="true" />
                </button>
                <Menu ref="userMenu" :model="userItems" popup />
            </header>

            <main class="app-content">
                <!-- Đến từ Hệ thống → Cài đặt app (?cai-app=1): mời cài app của trang này -->
                <InstallAppBanner />
                <slot v-if="!leaving" />
            </main>
        </div>

        <!-- Menu cho điện thoại -->
        <Drawer
            v-model:visible="drawerOpen"
            position="left"
            :pt="{ root: { style: 'width:16rem' }, header: { style: 'display:none' }, content: { style: 'padding:0' } }"
        >
            <SidebarNav @navigate="drawerOpen = false" />
        </Drawer>

        <Toast position="top-right" />
        <ConfirmDialog />
        <!-- Hỏi mật khẩu trước thao tác quan trọng (usePasswordGate) -->
        <PasswordGateDialog />
        <InstallAppHelp />
    </div>
</template>
