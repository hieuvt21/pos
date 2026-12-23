<script setup>
import { LAYOUTS } from '../pos';

/**
 * Chọn mẫu giao diện trang Bán hàng, mỗi mẫu có hình thu nhỏ. Dùng ở Cài đặt bán hàng (mẫu chung) và ngay trên
 * trang Bán hàng (mẫu của riêng máy đang dùng).
 */
defineProps({ modelValue: { type: String, default: 'cards' }, disabled: { type: Boolean, default: false } });
defineEmits(['update:modelValue']);
</script>

<template>
    <div class="lp" role="radiogroup" aria-label="Mẫu giao diện">
        <button
            v-for="l in LAYOUTS"
            :key="l.value"
            type="button"
            role="radio"
            class="lp-opt"
            :class="{ 'is-on': modelValue === l.value }"
            :aria-checked="modelValue === l.value"
            :disabled="disabled"
            @click="$emit('update:modelValue', l.value)"
        >
            <!-- Hình thu nhỏ: khối xám = chỗ chọn hàng / đơn hàng, khối màu = nút Thanh toán -->
            <svg class="lp-pic" viewBox="0 0 120 72" aria-hidden="true">
                <template v-if="l.value === 'cards'">
                    <rect class="a" x="4" y="4" width="66" height="7" rx="2" />
                    <template v-for="n in 6" :key="n"><rect class="b" :x="4 + ((n - 1) % 3) * 23" :y="16 + Math.floor((n - 1) / 3) * 27" width="20" height="24" rx="3" /></template>
                </template>
                <template v-else-if="l.value === 'list'">
                    <rect class="a" x="4" y="4" width="66" height="7" rx="2" />
                    <rect v-for="n in 5" :key="n" class="b" x="4" :y="16 + (n - 1) * 10.6" width="66" height="8" rx="2" />
                </template>
                <template v-else-if="l.value === 'columns'">
                    <rect v-for="n in 5" :key="n" class="a" x="4" :y="4 + (n - 1) * 13" width="16" height="10" rx="2" />
                    <template v-for="n in 4" :key="`c${n}`"><rect class="b" :x="24 + ((n - 1) % 2) * 24" :y="4 + Math.floor((n - 1) / 2) * 33" width="21" height="30" rx="3" /></template>
                </template>
                <template v-if="l.value !== 'scan'">
                    <rect class="b" x="76" y="4" width="40" height="7" rx="2" />
                    <rect v-for="n in 3" :key="`l${n}`" class="a" x="76" :y="15 + (n - 1) * 8" width="40" height="5" rx="2" />
                    <rect class="p" x="76" y="57" width="40" height="11" rx="3" />
                </template>
                <template v-else>
                    <rect class="p" x="4" y="4" width="70" height="8" rx="2" fill-opacity="0.35" />
                    <rect v-for="n in 4" :key="n" class="b" x="4" :y="17 + (n - 1) * 12.5" width="70" height="9" rx="2" />
                    <rect class="a" x="80" y="4" width="36" height="7" rx="2" />
                    <rect class="t" x="80" y="20" width="36" height="13" rx="2" />
                    <rect class="p" x="80" y="57" width="36" height="11" rx="3" />
                </template>
            </svg>
            <span class="lp-name"><i v-if="modelValue === l.value" class="pi pi-check-circle" aria-hidden="true" /> {{ l.label }}</span>
            <small>{{ l.note }}</small>
        </button>
    </div>
</template>

<style scoped>
.lp { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--app-gap-sm); }
.lp-opt { display: flex; flex-direction: column; align-items: stretch; gap: 0.35rem; padding: 0.7rem; border: 2px solid var(--app-line); border-radius: 0.9rem; background: var(--app-fill, rgba(255, 255, 255, 0.6)); color: inherit; font: inherit; text-align: left; cursor: pointer; }
.lp-opt:hover:not(:disabled) { border-color: color-mix(in srgb, var(--app-primary) 45%, transparent); }
.lp-opt.is-on { border-color: var(--app-primary); background: #fff; }
.lp-opt:disabled { cursor: default; opacity: 0.6; }
.lp-opt:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.lp-pic { width: 100%; max-width: 13rem; border: 1px solid var(--app-line); border-radius: 0.5rem; background: #fff; }
.lp-pic .a { fill: #d5dde2; }
.lp-pic .b { fill: #e8edf0; }
.lp-pic .t { fill: #7b8c94; }
.lp-pic .p { fill: var(--app-primary); }
.lp-name { display: flex; align-items: center; gap: 0.35rem; font-weight: 600; }
.lp-opt.is-on .lp-name { color: var(--app-primary); }
.lp-opt small { color: var(--app-muted); font-size: 0.82rem; line-height: 1.4; }
/* Điện thoại: hình nhỏ bên trái, chữ bên phải để thấy cả 4 mẫu */
@media (max-width: 480px) {
    .lp-opt { display: grid; grid-template-columns: 6.5rem minmax(0, 1fr); align-content: center; column-gap: 0.7rem; row-gap: 0.1rem; padding: 0.6rem; }
    .lp-pic { grid-row: 1 / 3; align-self: center; }
    .lp-name { align-self: end; }
}
</style>
