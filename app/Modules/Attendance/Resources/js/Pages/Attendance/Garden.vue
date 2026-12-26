<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import PetArt from './pet/PetArt.vue';
import ZooScene from './pet/ZooScene.vue';
import './attendance.css';
import './pet/pet.css';

/**
 * Vườn thú (đợt 13, 17/12/2026): một chuồng chung có thú của mọi người đi lại, tên ngắn trên đầu, cây may mắn của mọi người trồng
 * trong cảnh (pet/ZooScene.vue, quyết định #165). Chỉ hình, tình trạng, sức khỏe, tiến hóa; không hiện số lần muộn. Bên dưới: bộ sưu tập huy hiệu tháng của mình,
 * chú giải khung viền, link Cài đặt game.
 */
const props = defineProps({
    month: { type: Object, required: true }, // { ym, label, species, species_name, self, left }
    pets: { type: Array, default: () => [] },
    trees: { type: Array, default: () => [] },
    treeYear: { type: Number, required: true },
    treeOn: { type: Boolean, default: true },
    sharedTree: { type: String, default: null },
    treeSteps: { type: Array, default: () => [0, 5, 15, 30, 52] },
    treeStages: { type: Array, default: () => [] }, // tên 5 mốc theo kiểu các cây đang hiện (hoa / quả / lá)
    collection: { type: Array, default: () => [] },
    frames: { type: Array, default: () => [] },
    all: { type: Boolean, default: true },
    canSettings: { type: Boolean, default: false },
    treeTry: { type: Boolean, default: false }, // quản trị đang xem thử cây mẫu (?cay=1)
    now: { type: String, default: null },
});

const frameList = computed(() => [...props.frames].reverse());
const year = computed(() => props.month.ym.slice(0, 4));
// "Nảy mầm 5 · Cây non 15 · Ra nụ / Ra quả xanh 30 · …" (mốc đầu 0 lộc là hạt giống, không cần ghi)
const stepText = computed(() => props.treeStages.map((name, i) => `${name} ${props.treeSteps[i]}`).slice(1).join(' · '));
const BADGE_TEXT = { missed: 'Chưa đạt', now: 'Đang nuôi', future: '?', none: '–' };
</script>

<template>
    <Head title="Vườn thú" />
    <AppLayout title="Vườn thú">
        <div class="cc-page vt-page">
            <section class="app-panel cc-sec vt-scene" aria-labelledby="vt-title">
                <h2 id="vt-title" class="vt-line">
                    <span>{{ month.label }}</span> ·
                    <span v-if="month.self">Mỗi người tự chọn thú</span>
                    <span v-else>Linh vật của tháng: <strong>{{ month.species_name }}</strong></span> ·
                    <span>còn {{ month.left }} ngày làm việc</span>
                </h2>
                <ZooScene :pets="pets" :trees="trees" :treeOn="treeOn" :treeYear="treeYear" :now="now" :canTry="canSettings" />
                <p class="cc-muted vt-hint">
                    {{ pets.length }} bạn đang nuôi<template v-if="pets.length">. Chạm vào {{ trees.length ? 'thú hoặc cây' : 'thú' }} để xem chi tiết, chạm vào đồ chơi để gọi thú của bạn ra chơi, chạm vào sông hoặc đài phun nước để gọi thú ra uống nước</template>.
                    <template v-if="treeOn && trees.length">
                        Cây may mắn {{ treeYear }}{{ sharedTree ? ` (cả tiệm trồng ${sharedTree.toLowerCase()})` : '' }}, mốc lộc: {{ stepText }}.</template
                    >
                    <template v-if="treeTry"> Đang xem thử cây mẫu, chưa phải cây thật.</template>
                    <template v-if="!all"> Cửa hàng chỉ cho mỗi người xem thú của mình.</template>
                </p>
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

            <section class="app-panel cc-sec" aria-labelledby="vt-frame-title">
                <h2 id="vt-frame-title" class="cc-h"><i class="pi pi-id-card" aria-hidden="true" /> Khung viền</h2>
                <p class="cc-muted">Đạt huy hiệu tháng nhiều tháng liên tiếp thì nhãn tên trên đầu thú có viền màu. Lỡ một tháng thì đếm lại từ đầu.</p>
                <ul class="vt-frames">
                    <li v-for="f in frameList" :key="f.key">
                        <span class="vt-frame-sw" :class="`is-frame-${f.key}`" aria-hidden="true" /> {{ f.name }} · {{ f.months }} tháng liền
                    </li>
                </ul>
            </section>

            <Link v-if="canSettings" :href="route('attendance.settings.pet')" class="cc-link vt-settings"><i class="pi pi-cog" aria-hidden="true" /> Cài đặt game</Link>
        </div>
    </AppLayout>
</template>
