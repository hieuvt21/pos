<script setup>
import { computed } from 'vue';
import Select from 'primevue/select';
import { useMedia } from '@/composables/useMedia';
import { pageList } from '@/utils/pageList';

/**
 * Thanh phân trang dùng chung: "‹ 1 2 3 … 20 ›" ở giữa, ô chọn số dòng sát bên phải.
 * Sự kiện `page` giống Paginator của PrimeVue: { page (từ 0), rows, first }. Đổi số dòng thì về trang đầu.
 *   <AppPaginator :first="first" :rows="x.per_page" :total="x.total" @page="onPage" />
 */
const props = defineProps({
    first: { type: Number, default: 0 },
    rows: { type: Number, required: true },
    total: { type: Number, required: true },
    sizes: { type: Array, default: () => [10, 15, 30, 50, 100] }, // [] = không cho đổi số dòng
});
const emit = defineEmits(['page']);

const narrow = useMedia('(max-width: 767px)');
const nf = new Intl.NumberFormat('vi-VN');

const last = computed(() => Math.max(1, Math.ceil(props.total / props.rows)));
const current = computed(() => Math.min(last.value, Math.floor(props.first / props.rows) + 1));
const items = computed(() => pageList(current.value, last.value, narrow.value ? 5 : 7));
const sizeOptions = computed(() => [...new Set([...props.sizes, props.rows])].sort((a, b) => a - b).map((n) => ({ value: n, label: String(n) })));
const rangeText = computed(() => `${nf.format(props.first + 1)}–${nf.format(Math.min(props.first + props.rows, props.total))} / ${nf.format(props.total)}`);

const go = (page) => {
    if (page < 1 || page > last.value || page === current.value) return;
    emit('page', { page: page - 1, rows: props.rows, first: (page - 1) * props.rows });
};
const resize = (rows) => emit('page', { page: 0, rows, first: 0 });
</script>

<template>
    <div v-if="total > 0" class="app-pager">
        <span class="app-pager-range">{{ rangeText }}</span>

        <nav v-if="last > 1" class="app-pager-pages" aria-label="Phân trang">
            <button type="button" class="app-pager-btn" :disabled="current === 1" aria-label="Trang trước" @click="go(current - 1)">
                <i class="pi pi-angle-left" aria-hidden="true" />
            </button>
            <template v-for="(p, i) in items" :key="p === '…' ? `gap-${i}` : p">
                <span v-if="p === '…'" class="app-pager-gap" aria-hidden="true">…</span>
                <button
                    v-else
                    type="button"
                    class="app-pager-btn"
                    :class="{ 'is-on': p === current }"
                    :aria-current="p === current ? 'page' : undefined"
                    :aria-label="`Trang ${p}`"
                    @click="go(p)"
                >
                    {{ p }}
                </button>
            </template>
            <button type="button" class="app-pager-btn" :disabled="current === last" aria-label="Trang sau" @click="go(current + 1)">
                <i class="pi pi-angle-right" aria-hidden="true" />
            </button>
        </nav>

        <div v-if="sizes.length" class="app-pager-size">
            <span aria-hidden="true">Hiển thị</span>
            <Select :modelValue="rows" :options="sizeOptions" optionLabel="label" optionValue="value" aria-label="Số dòng mỗi trang" @update:modelValue="resize" />
        </div>
    </div>
</template>

<style>
.app-pager { display: grid; grid-template-columns: 1fr auto 1fr; align-items: center; gap: var(--app-gap-sm); padding: 0.6rem 1rem; border-top: 1px solid var(--app-line); }
.app-pager-range { grid-column: 1; color: var(--app-muted); font-size: 0.86rem; font-variant-numeric: tabular-nums; white-space: nowrap; }
.app-pager-pages { grid-column: 2; display: flex; align-items: center; gap: 0.25rem; }
.app-pager-btn { display: grid; place-items: center; min-width: 2.4rem; height: 2.4rem; padding: 0 0.4rem; border: 0; border-radius: 0.7rem; background: transparent; color: var(--app-text); font: inherit; font-size: 0.9rem; font-variant-numeric: tabular-nums; cursor: pointer; }
.app-pager-btn:hover:not(:disabled):not(.is-on) { background: var(--app-primary-soft); color: var(--app-primary); }
.app-pager-btn.is-on { background: var(--app-primary); color: #fff; font-weight: 600; }
.app-pager-btn:disabled { opacity: 0.35; cursor: default; }
.app-pager-btn:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.app-pager-gap { min-width: 1.5rem; color: var(--app-muted); text-align: center; }
.app-pager-size { grid-column: 3; justify-self: end; display: flex; align-items: center; gap: var(--app-gap-xs); color: var(--app-muted); font-size: 0.86rem; }
@media (max-width: 1023px) {
    .app-pager-btn { min-width: 2.75rem; height: 2.75rem; }
}
/* Điện thoại: số trang một hàng, số dòng xuống hàng dưới và vẫn nằm sát bên phải */
@media (max-width: 767px) {
    .app-pager { grid-template-columns: 1fr auto; padding: 0.75rem; }
    .app-pager-pages { grid-column: 1 / -1; grid-row: 1; justify-content: center; gap: 0.15rem; }
    .app-pager-gap { min-width: 1.1rem; }
    .app-pager-size { grid-column: 2; }
}
</style>
