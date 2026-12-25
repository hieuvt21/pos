<script setup>
import { computed } from 'vue';
import { decorArt } from './zooDecor';

/** Một món trang trí của Vườn thú (cây, hoa, ao, thú nhỏ), vẽ trong khung 40×40. Chỉ để nhìn: ẩn khỏi trình đọc màn hình. */
const props = defineProps({
    kind: { type: String, required: true },
    tint: { type: Number, default: 0 },
    size: { type: Number, default: 40 },
});

const shapes = computed(() => decorArt(props.kind, { tint: props.tint }));
</script>

<template>
    <svg class="zd-svg" :width="size" :height="size" viewBox="0 0 40 40" aria-hidden="true" focusable="false">
        <path
            v-for="(s, i) in shapes"
            :key="i"
            :d="s.d"
            :fill="s.f"
            :stroke="s.k"
            :stroke-width="s.w"
            :opacity="s.o"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>
