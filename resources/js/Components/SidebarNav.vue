<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import BrandMark from '@/Components/BrandMark.vue';
import { PREFETCH_FOR, useAppCache } from '@/composables/useAppCache';
import { useBranding } from '@/composables/useBranding';
import { useAppMode } from '@/composables/useInstallApp';
import { useNavigation } from '@/composables/useNavigation';
import { useUiSettings } from '@/composables/useUiSettings';

defineProps({ pinnable: { type: Boolean, default: false } });
defineEmits(['navigate']);

const { groups, isActive } = useNavigation();
const { branding } = useBranding();
const { prefetch, prefetchOnTouch } = useAppCache(); // bật bộ nhớ đệm thì tải trước trang khi rê chuột / chạm
const { scope } = useAppMode(); // mở trong app riêng (vd. Chấm công): logo về trang của app, tên app
const { settings, toggleSidebarMode } = useUiSettings();

const pinned = computed(() => settings.sidebarMode === 'pinned');
const pinTitle = computed(() =>
    pinned.value ? 'Đang ghim. Bấm để thu gọn, tự mở khi rê chuột' : 'Bấm để ghim thanh bên luôn mở',
);

// Mục đang mở phải nhìn thấy được: nằm ngoài vùng hiện (tải lại trang, mở menu trên điện thoại, mở trang từ nơi khác)
// thì cuộn riêng khung menu tới đó; đang thấy rồi thì giữ nguyên chỗ cuộn.
const page = usePage();
const nav = ref(null);
function revealActive() {
    const box = nav.value;
    const item = box?.querySelector('.app-link.is-active');
    if (!item) return;
    const b = box.getBoundingClientRect();
    const i = item.getBoundingClientRect();
    if (i.top >= b.top && i.bottom <= b.bottom) return;
    box.scrollTop += i.top - b.top - (b.height - i.height) / 2;
}
onMounted(revealActive);
watch(() => page.url, revealActive, { flush: 'post' });
</script>

<template>
    <nav ref="nav" class="app-nav" aria-label="Menu chính">
        <div class="app-brandrow">
            <Link :href="scope ? scope.home : route('home')" class="app-brand" @click="$emit('navigate')">
                <BrandMark :logo="scope ? { type: 'image', image_url: scope.icon } : branding.logo" :name="scope ? scope.name : branding.name" />
                <span class="app-label app-brand-name">{{ scope ? scope.name : branding.name }}</span>
            </Link>
            <button
                v-if="pinnable"
                type="button"
                class="app-pin app-label"
                :aria-pressed="pinned"
                :title="pinTitle"
                :aria-label="pinTitle"
                @click="toggleSidebarMode"
            >
                <i class="pi pi-thumbtack" aria-hidden="true" />
            </button>
        </div>

        <div v-for="group in groups" :key="group.label" class="app-group">
            <p class="app-group-label">{{ group.label }}</p>
            <Link
                v-for="item in group.items"
                :key="item.route"
                :href="route(item.route)"
                class="app-link"
                :class="{ 'is-active': isActive(item) }"
                :aria-current="isActive(item) ? 'page' : undefined"
                :prefetch="prefetch"
                :cacheFor="PREFETCH_FOR"
                @touchstart.passive="prefetchOnTouch(route(item.route))"
                :title="item.badge ? `${item.label} (${item.badge} cần chú ý)` : item.label"
                @click="$emit('navigate')"
            >
                <i :class="item.icon" aria-hidden="true" />
                <span class="app-label">{{ item.label }}</span>
                <span v-if="item.badge" class="app-label app-badge" :aria-label="`${item.badge} cần chú ý`">{{ item.badge > 99 ? '99+' : item.badge }}</span>
            </Link>
        </div>
    </nav>
</template>
