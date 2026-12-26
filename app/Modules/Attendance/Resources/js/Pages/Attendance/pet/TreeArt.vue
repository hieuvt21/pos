<script setup>
import { computed } from 'vue';
import { treeArt } from './treeArt';

/** Cây may mắn (trước gọi là cây Tết; vẽ vector). tree: dao | mai | quat | lan | cuc | buoi | kimtien | truc | hoagiay | sung; stage 0 Hạt giống … 4 Nở rộ / Trĩu quả / Sum suê (có đốm lấp lánh quanh tán; `still`: đứng yên). */
const props = defineProps({
    tree: { type: String, default: 'dao' },
    stage: { type: Number, default: 4 },
    size: { type: Number, default: 120 },
    still: { type: Boolean, default: false },
    delay: { type: String, default: '0s' },
    decorative: { type: Boolean, default: false },
});

const art = computed(() => treeArt({ tree: props.tree, stage: props.stage, size: props.size, still: props.still, delay: props.delay }));
const attrs = (s) => ({ d: s.d, fill: s.f, stroke: s.k, 'stroke-width': s.w, opacity: s.o, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' });
// Đốm lấp lánh khi nở rộ: mỗi đốm sáng lên lệch nhịp 0,4 giây (vòng 2,4 giây), lệch thêm theo cây để các cây không nháy cùng lúc
const sparkDelay = (s) => `${((parseFloat(props.delay) || 0) - s.t * 0.4).toFixed(2)}s`;
</script>

<template>
    <svg
        class="pa-svg"
        :width="size"
        :height="size"
        viewBox="0 0 120 120"
        :role="decorative ? undefined : 'img'"
        :aria-label="decorative ? undefined : art.label"
        :aria-hidden="decorative ? 'true' : undefined"
    >
        <path v-for="(s, i) in art.back" :key="`b${i}`" v-bind="attrs(s)" />
        <path v-for="(s, i) in art.pot" :key="`p${i}`" v-bind="attrs(s)" />
        <g :class="art.sway" :style="{ animationDelay: art.delay }">
            <path v-for="(s, i) in art.tree" :key="`t${i}`" v-bind="attrs(s)" />
        </g>
        <path v-for="(s, i) in art.front" :key="`f${i}`" v-bind="attrs(s)" />
        <g :class="art.fall"><path v-for="(s, i) in art.petals" :key="`l${i}`" v-bind="attrs(s)" /></g>
        <g :class="art.fall2"><path v-for="(s, i) in art.petals2" :key="`m${i}`" v-bind="attrs(s)" /></g>
        <g v-if="art.sparks.length" :class="art.twinkle">
            <g v-for="(s, i) in art.sparks" :key="`s${i}`" class="ct-spark" :style="{ animationDelay: sparkDelay(s) }">
                <path class="ct-spark-halo" :d="s.halo" fill="#FFF8D6" />
                <path :d="s.star" :fill="s.f" :stroke="s.k" stroke-width="1" stroke-linejoin="round" />
                <path :d="s.core" :fill="s.c" />
            </g>
        </g>
    </svg>
</template>
