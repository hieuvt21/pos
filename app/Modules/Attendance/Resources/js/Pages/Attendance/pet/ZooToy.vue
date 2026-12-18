<script setup>
import { computed } from 'vue';

/**
 * Đồ chơi trong Vườn thú, vẽ bằng SVG trong code (quyết định #103): slide cầu trượt, food máng ăn, water máng nước, ball quả bóng.
 * Hình lấp đầy nút bấm bên ngoài (ZooScene đặt cỡ và vị trí). `active`: đang có thú dùng (vụn thức ăn bay, gợn nước).
 */
const props = defineProps({
    kind: { type: String, required: true },
    long: { type: Boolean, default: false }, // máng dài cho 2 thú (màn rộng)
    active: { type: Boolean, default: false },
});
const L = computed(() => (props.long ? 150 : 100)); // bề ngang khung vẽ của máng
const CRUMBS = [0.28, 0.42, 0.56, 0.7];
</script>

<template>
    <!-- Cầu trượt: thang bên phải, máng trượt xuống bên trái -->
    <svg v-if="kind === 'slide'" class="zt-svg" viewBox="0 0 160 136" aria-hidden="true">
        <ellipse cx="82" cy="131" rx="74" ry="5" fill="#2B2A28" opacity="0.12" />
        <g fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M99 56V130M60 92V130" stroke="#a8713f" stroke-width="6" />
            <path d="M120 54L130 131M138 54L150 131" stroke="#b9824c" stroke-width="5.5" />
            <path d="M123 70H141M125 85H143M127 100H146M129 115H148" stroke="#dcaa72" stroke-width="5" />
            <path d="M97 52V28Q97 20 105 20H132Q140 20 140 28V52" stroke="#e2574c" stroke-width="5" />
        </g>
        <path d="M119 20V4L134 9.5L119 15Z" fill="#4ea8de" stroke="#2f7fb0" stroke-width="1.5" stroke-linejoin="round" />
        <rect x="93" y="49" width="51" height="9" rx="4" fill="#dcaa72" stroke="#a8713f" stroke-width="1.5" />
        <g fill="none" stroke-linecap="round">
            <path d="M100 55C78 60 66 86 49 104C39 114 28 121 10 122" stroke="#c9861a" stroke-width="15" />
            <path d="M100 54C78 58 65 84 48 102C38 112 27 119 10 120" stroke="#f2b632" stroke-width="11" />
            <path d="M98 50C77 54 63 80 46 98C37 108 26 115 12 116" stroke="#ffe08a" stroke-width="3" />
        </g>
    </svg>

    <!-- Máng ăn bằng gỗ, đầy thức ăn -->
    <svg v-else-if="kind === 'food'" class="zt-svg" :viewBox="`0 0 ${L} 56`" aria-hidden="true">
        <ellipse :cx="L / 2" cy="52" :rx="L / 2 - 6" ry="3.5" fill="#2B2A28" opacity="0.12" />
        <path :d="`M10 26C16 12 26 14 34 10C${L * 0.42} 4 ${L * 0.56} 12 ${L * 0.66} 8C${L - 22} 8 ${L - 14} 16 ${L - 10} 26Z`" fill="#e3b04b" />
        <g fill="#b9772f">
            <circle v-for="k in long ? 9 : 6" :key="k" :cx="14 + (k * (L - 28)) / (long ? 10 : 7)" :cy="k % 2 ? 18 : 14" r="2.4" />
        </g>
        <path :d="`M${L * 0.3} 20L${L * 0.3 + 13} 7L${L * 0.3 + 16} 10Z`" fill="#ef7d3b" stroke="#c95e22" stroke-width="1" stroke-linejoin="round" />
        <path :d="`M${L * 0.3 + 14} 8.5Q${L * 0.3 + 17} 2 ${L * 0.3 + 22} 3Q${L * 0.3 + 21} 8 ${L * 0.3 + 14} 8.5Z`" fill="#5fa348" />
        <path :d="`M${L * 0.68} 18Q${L * 0.68 + 2} 8 ${L * 0.68 + 12} 8Q${L * 0.68 + 11} 17 ${L * 0.68} 18Z`" fill="#78b35c" />
        <g v-if="active" fill="#c9861a">
            <circle v-for="(c, i) in CRUMBS" :key="i" class="zt-crumb" :class="`is-${i % 2 ? 'r' : 'l'}`" :cx="L * c" cy="18" r="2.2" :style="{ animationDelay: `${i * -0.23}s` }" />
        </g>
        <path :d="`M7 24H${L - 7}L${L - 14} 49H14Z`" fill="#c98f55" stroke="#8a5a2b" stroke-width="1.5" stroke-linejoin="round" />
        <path :d="`M10 34H${L - 10}M12 42H${L - 12}`" fill="none" stroke="#a8713f" stroke-width="1.5" />
        <rect x="3" y="21" :width="L - 6" height="7" rx="3.5" fill="#dcaa72" stroke="#8a5a2b" stroke-width="1.5" />
    </svg>

    <!-- Máng nước bằng đá -->
    <svg v-else-if="kind === 'water'" class="zt-svg" :viewBox="`0 0 ${L} 56`" aria-hidden="true">
        <ellipse :cx="L / 2" cy="52" :rx="L / 2 - 6" ry="3.5" fill="#2B2A28" opacity="0.12" />
        <path :d="`M5 22L12 47Q${L / 2} 54 ${L - 12} 47L${L - 5} 22Z`" fill="#9fb0ba" stroke="#6f828d" stroke-width="1.5" stroke-linejoin="round" />
        <path :d="`M18 34Q24 31 30 34M${L - 40} 40Q${L - 33} 37 ${L - 26} 40M${L * 0.45} 42Q${L * 0.5} 39 ${L * 0.55} 42`" fill="none" stroke="#7f929d" stroke-width="1.5" stroke-linecap="round" />
        <ellipse :cx="L / 2" cy="22" :rx="L / 2 - 3" ry="10" fill="#c8d4da" stroke="#6f828d" stroke-width="1.5" />
        <ellipse :cx="L / 2" cy="22.5" :rx="L / 2 - 9" ry="6.5" fill="#5fbbe0" />
        <path :d="`M${L * 0.25} 20Q${L * 0.33} 17.5 ${L * 0.42} 19.5`" fill="none" stroke="#d6f1fb" stroke-width="2" stroke-linecap="round" />
        <g v-if="active" fill="none" stroke="#e4f6fd" stroke-width="1.4">
            <ellipse v-for="i in 3" :key="i" class="zt-ripple" :cx="L / 2" cy="22.5" :rx="L * 0.26" ry="4.6" :style="{ animationDelay: `${i * -0.55}s` }" />
        </g>
    </svg>

    <!-- Quả bóng -->
    <svg v-else class="zt-svg" viewBox="0 0 40 40" aria-hidden="true">
        <circle cx="20" cy="20" r="18" fill="#fff" />
        <path d="M20 20L20 2A18 18 0 0 1 35.6 11Z" fill="#e2574c" />
        <path d="M20 20L35.6 29A18 18 0 0 1 20 38Z" fill="#f2b632" />
        <path d="M20 20L4.4 29A18 18 0 0 1 4.4 11Z" fill="#4ea8de" />
        <circle cx="20" cy="20" r="4" fill="#fff" />
        <circle cx="20" cy="20" r="18" fill="none" stroke="#24302a" stroke-opacity="0.35" stroke-width="1.5" />
    </svg>
</template>
