<script setup>
import { computed } from 'vue';
import { treeArt } from './treeArt';

/** Cây may mắn (trước gọi là cây Tết; vẽ vector). tree: dao | mai | quat | lan | cuc | buoi | kimtien | truc | hoagiay | sung; stage 0 Hạt giống … 4 Nở rộ / Trĩu quả / Sum suê. */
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
    </svg>
</template>
