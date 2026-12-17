<script setup>
import { computed } from 'vue';
import { petArt } from './petArt';

/** Con thú nuôi (vẽ vector). stage 0 Trứng … 3 Trưởng thành; mood khoe | met | om | chet | ngu. */
const props = defineProps({
    species: { type: String, default: 'meo' },
    stage: { type: Number, default: 2 },
    mood: { type: String, default: 'khoe' },
    size: { type: Number, default: 120 },
    still: { type: Boolean, default: false },
    jump: { type: Boolean, default: false },
    delay: { type: String, default: '0s' },
    decorative: { type: Boolean, default: false }, // đã có chữ mô tả bên cạnh thì ẩn khỏi trình đọc màn hình
});

const art = computed(() => petArt({ species: props.species, stage: props.stage, mood: props.mood, size: props.size, still: props.still, jump: props.jump, delay: props.delay }));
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
        <path :d="art.shadow" fill="#2B2A28" opacity="0.1" />
        <path v-for="(s, i) in art.under" :key="`u${i}`" :d="s.d" :fill="s.f" :stroke="s.k" :stroke-width="s.w" :opacity="s.o" stroke-linecap="round" stroke-linejoin="round" />
        <g :class="art.anim" :style="{ animationDelay: art.delay }">
            <path
                v-for="(s, i) in art.shapes"
                :key="`s${i}`"
                :d="s.d"
                :transform="s.t || undefined"
                :fill="s.f"
                :stroke="s.k"
                :stroke-width="s.w"
                :opacity="s.o"
                stroke-linecap="round"
                stroke-linejoin="round"
            />
        </g>
        <path v-for="(s, i) in art.over" :key="`o${i}`" :d="s.d" :fill="s.f" :stroke="s.k" :stroke-width="s.w" :opacity="s.o" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
</template>
