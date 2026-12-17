<script setup>
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PetArt from './pet/PetArt.vue';
import TreeArt from './pet/TreeArt.vue';
import './attendance.css';
import './pet/pet.css';

/**
 * Vườn thú: thú tháng này của mọi người (chỉ hình và tình trạng, không hiện số lần muộn), cây may mắn cả năm,
 * khung viền (viền màu quanh ô thú, có chú giải màu), bộ sưu tập huy hiệu tháng của mình. Chạm vào thú để chào (thú nhảy lên).
 */
const props = defineProps({
    month: { type: Object, required: true }, // { ym, label, species, species_name, left }
    pets: { type: Array, default: () => [] },
    trees: { type: Array, default: () => [] },
    treeYear: { type: Number, required: true },
    treeOn: { type: Boolean, default: true },
    sharedTree: { type: String, default: null },
    treeSteps: { type: Array, default: () => [0, 5, 15, 30, 52] },
    collection: { type: Array, default: () => [] },
    frames: { type: Array, default: () => [] },
    all: { type: Boolean, default: true },
    canSettings: { type: Boolean, default: false },
});

const jumping = ref(null);
let timer = null;
function poke(id) {
    clearTimeout(timer);
    jumping.value = null;
    requestAnimationFrame(() => {
        jumping.value = id;
        timer = setTimeout(() => (jumping.value = null), 700);
    });
}
const delay = (i) => `${-(i * 0.37).toFixed(2)}s`;
const frameList = computed(() => [...props.frames].reverse());
const year = computed(() => props.month.ym.slice(0, 4));
const stepText = computed(() => {
    const [, a, b, c, d] = props.treeSteps;
    return `Nảy mầm ${a} · Cây non ${b} · Ra nụ ${c} · Nở rộ ${d}`;
});
// Khung hiện bằng viền màu quanh ô thú; chữ để ở title / aria-label
const frameText = (p) => (p.frame ? `Khung ${p.frame.name}: ${p.frame.months} tháng liền có huy hiệu` : '');
const BADGE_TEXT = { missed: 'Chưa đạt', now: 'Đang nuôi', future: '?', none: '–' };
</script>

<template>
    <Head title="Vườn thú" />
    <AppLayout title="Vườn thú">
        <div class="cc-page">
            <section class="app-panel cc-sec" aria-labelledby="vt-title">
                <div class="vt-head">
                    <div>
                        <p class="vt-kicker">{{ month.label }} · Linh vật của tháng</p>
                        <h2 id="vt-title" class="vt-title">{{ month.species_name }}</h2>
                    </div>
                    <Link v-if="canSettings" :href="route('attendance.settings.pet')" class="cc-link"><i class="pi pi-cog" aria-hidden="true" /> Cài đặt game</Link>
                </div>
                <p class="cc-muted">
                    {{ pets.length }} bạn đang nuôi · còn {{ month.left }} ngày làm việc trong tháng.
                    <template v-if="pets.length">Chạm vào thú để chào.</template>
                </p>
                <p v-if="!pets.length" class="cc-empty">Chưa có ai nuôi thú tháng này.</p>
                <ul v-else class="vt-grid" aria-label="Thú của mọi người">
                    <li v-for="(p, i) in pets" :key="p.user_id" :class="{ 'is-me': p.me }">
                        <button
                            type="button"
                            class="vt-pet"
                            :class="p.frame ? ['has-frame', `is-frame-${p.frame.key}`] : null"
                            :title="frameText(p) || undefined"
                            :aria-label="[`Chào ${p.pet_name} của ${p.name}`, frameText(p)].filter(Boolean).join('. ')"
                            @click="poke(p.user_id)"
                        >
                            <span :class="{ 'vt-walk': p.mood === 'khoe' && p.stage > 0 }" :style="{ animationDelay: delay(i) }">
                                <PetArt :species="p.species" :stage="p.stage" :mood="p.mood" :size="88" :jump="jumping === p.user_id" :delay="delay(i)" decorative />
                            </span>
                        </button>
                        <span class="vt-name">{{ p.me ? 'Bạn' : p.name }}</span>
                        <small>{{ p.pet_name }} · {{ p.stage_name }}</small>
                        <span class="vt-status" :class="`is-${p.mood}`">{{ p.mood_name }}</span>
                    </li>
                </ul>
                <p v-if="!all" class="cc-muted">Cửa hàng chỉ cho mỗi người xem thú của mình.</p>
            </section>

            <section v-if="treeOn" class="app-panel cc-sec vt-trees" aria-labelledby="vt-tree-title">
                <h2 id="vt-tree-title" class="cc-h">
                    <i class="pi pi-sun" aria-hidden="true" /> Cây may mắn {{ treeYear }} · {{ sharedTree ? `cả tiệm trồng ${sharedTree.toLowerCase()}` : 'mỗi người một cây' }}
                </h2>
                <p class="cc-muted">Mốc: {{ stepText }}. Lộc từ thú tháng cộng vào ngày 1 hằng tháng.</p>
                <p v-if="!trees.length" class="cc-empty">Cây may mắn bắt đầu trồng từ ngày 1/1/{{ treeYear }}.</p>
                <ul v-else class="vt-tree-grid">
                    <li v-for="(t, i) in trees" :key="t.user_id">
                        <TreeArt v-if="t.tree" :tree="t.tree" :stage="t.stage" :size="88" :delay="delay(i)" decorative />
                        <span v-else class="vt-none">Chưa chọn</span>
                        <strong>{{ t.me ? 'Bạn' : t.name }}</strong>
                        <small>{{ t.tree ? `${t.tree_name} · ${t.stage_name}` : 'Chưa chọn cây' }} · {{ t.loc }}/{{ t.goal }}</small>
                    </li>
                </ul>
            </section>

            <section class="app-panel cc-sec" aria-labelledby="vt-frame-title">
                <h2 id="vt-frame-title" class="cc-h"><i class="pi pi-id-card" aria-hidden="true" /> Khung viền</h2>
                <p class="cc-muted">Đạt huy hiệu tháng nhiều tháng liên tiếp thì ô thú có viền màu. Lỡ một tháng thì đếm lại từ đầu.</p>
                <ul class="vt-frames">
                    <li v-for="f in frameList" :key="f.key">
                        <span class="vt-frame-sw has-frame" :class="`is-frame-${f.key}`" aria-hidden="true" /> {{ f.name }} · {{ f.months }} tháng liền
                    </li>
                </ul>
            </section>

            <section v-if="collection.length" class="app-panel cc-sec" aria-labelledby="vt-col-title">
                <h2 id="vt-col-title" class="cc-h"><i class="pi pi-star" aria-hidden="true" /> Bộ sưu tập của bạn · {{ year }}</h2>
                <p class="cc-muted">Huy hiệu tháng: thú trưởng thành và chưa chết lần nào. Viền vàng: cả tháng không đi muộn.</p>
                <ol class="vt-badges">
                    <li v-for="b in collection" :key="b.month">
                        <span class="vt-badge" :class="[`is-${b.state}`, { 'is-gold': b.gold }]">
                            <PetArt v-if="b.state === 'earned' || b.state === 'missed'" :species="b.species" :stage="3" mood="khoe" :size="50" still decorative />
                            <template v-else>{{ BADGE_TEXT[b.state] }}</template>
                        </span>
                        <small>T{{ b.month }}<template v-if="b.name"> · {{ b.name }}</template><template v-if="b.state === 'missed'"><br />Chưa đạt</template></small>
                    </li>
                </ol>
            </section>
        </div>
    </AppLayout>
</template>
