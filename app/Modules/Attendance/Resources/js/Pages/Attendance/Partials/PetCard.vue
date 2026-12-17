<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import PetArt from '../pet/PetArt.vue';
import TreeArt from '../pet/TreeArt.vue';
import '../pet/pet.css';

/**
 * Thẻ thú nuôi trên trang Chấm công: con thú tháng này, sức khỏe, lớn lên, câu thú nói, 7 ngày qua, cây Tết cả năm.
 * Vừa chấm công xong thì thú nhảy lên kèm số điểm (nhớ lần xem trước trong sessionStorage vì trang tải lại sau khi chấm).
 */
const props = defineProps({
    pet: { type: Object, required: true },
});

const p = computed(() => props.pet);
// Chú giải 7 ngày qua: người theo ca / theo giờ không có "vắng", ngày không đi làm là "–"
const legend = computed(() => (p.value.flex ? 'Đ đúng giờ · M muộn · – không đi làm · N nghỉ' : 'Đ đúng giờ · M muộn · V vắng · N nghỉ'));
const hpColor = computed(() => (p.value.hp >= 70 ? '#3E8E5F' : p.value.hp >= 40 ? '#C98A1B' : '#C2543E'));

/* ---------- Thú nhảy khi vừa chấm công / khi chạm vào ---------- */
const jumping = ref(false);
const floats = ref([]);
let timers = [];
function later(fn, ms) {
    timers.push(setTimeout(fn, ms));
}
function jump() {
    jumping.value = false;
    requestAnimationFrame(() => {
        jumping.value = true;
        later(() => (jumping.value = false), 700);
    });
}
const WORKED = ['ontime', 'late', 'partial', 'bonus'];
onMounted(() => {
    const t = p.value.today;
    const key = `${p.value.ym}:${p.value.days?.at(-1)?.date ?? ''}`;
    const now = t ? `${t.kind}:${t.exp}:${t.hp}` : 'pending';
    let seen = null;
    try {
        seen = JSON.parse(sessionStorage.getItem('pet-seen') || 'null');
        sessionStorage.setItem('pet-seen', JSON.stringify({ key, now }));
    } catch {
        // trình duyệt chặn sessionStorage: bỏ qua hiệu ứng
    }
    if (seen && seen.key === key && seen.now !== now && t && WORKED.includes(t.kind)) {
        later(() => {
            jump();
            floats.value = [
                t.exp ? { cls: 'is-exp', text: `+${t.exp} lớn` } : null,
                t.hp ? { cls: `is-hp${t.hp < 0 ? ' is-minus' : ''}`, text: `${t.hp > 0 ? '+' : '−'}${Math.abs(t.hp)} sức khỏe` } : null,
            ].filter(Boolean);
            later(() => (floats.value = []), 1700);
        }, 900);
    }
});
onBeforeUnmount(() => timers.forEach(clearTimeout));

/* ---------- Cây Tết ---------- */
const tree = computed(() => p.value.tree);
const choosing = ref(false);
const picking = ref('');
const showPicker = computed(() => tree.value && !tree.value.upcoming && !tree.value.shared && (!tree.value.tree || choosing.value));
function pickTree(key) {
    if (picking.value) return;
    picking.value = key;
    router.post(route('attendance.garden.tree'), { tree: key }, {
        preserveScroll: true,
        onSuccess: () => (choosing.value = false),
        onFinish: () => (picking.value = ''),
    });
}
const treeNote = computed(() => {
    const t = tree.value;
    if (!t || t.upcoming) return '';
    if (t.loc === 0) return `${t.stage_name} · lộc cộng lần đầu ngày ${t.next_add}`;
    return t.next ? `${t.stage_name} · còn ${t.next.at - t.loc} lộc tới ${t.next.name}` : `${t.stage_name} · đã đạt mốc cao nhất`;
});
</script>

<template>
    <section class="app-panel cc-sec pc-card" aria-labelledby="pc-title">
        <header class="pc-head">
            <h2 id="pc-title" class="cc-h"><i class="pi pi-heart" aria-hidden="true" /> Thú nuôi {{ p.waiting ? 'tháng này' : `tháng ${p.month}` }}</h2>
            <Link :href="route('attendance.garden')" class="cc-link">Vườn thú <i class="pi pi-arrow-right" aria-hidden="true" /></Link>
        </header>

        <div v-if="p.waiting" class="pc-wait">
            <PetArt :species="p.species" :stage="0" mood="ngu" :size="88" decorative />
            <p>Trứng của bạn đang chờ. {{ p.start ? `Bạn bắt đầu tính từ ngày ${p.start}.` : 'Bạn chưa bắt đầu tính trong tháng này.' }}</p>
        </div>

        <template v-else>
            <div class="pc-body">
                <button type="button" class="pc-pet" :aria-label="`Chạm để chào ${p.pet_name}`" @click="jump">
                    <PetArt :species="p.species" :stage="p.stage" :mood="p.mood" :size="112" :jump="jumping" />
                    <span v-for="(f, i) in floats" :key="i" class="pc-float" :class="f.cls" aria-hidden="true">{{ f.text }}</span>
                </button>
                <div class="pc-info">
                    <p class="pc-name">
                        <strong>{{ p.pet_name }}</strong>
                        <span v-if="p.frame" class="pc-frame" :class="`is-${p.frame.key}`">Khung {{ p.frame.name }}</span>
                    </p>
                    <p class="pc-sub">
                        {{ p.species_name }} · {{ p.stage_name }} · {{ p.mood_name }}<template v-if="p.deaths"> · đã chết {{ p.deaths }} lần</template>
                    </p>
                    <div class="pc-bar"><span>Sức khỏe</span><strong>{{ p.hp }}/100</strong></div>
                    <div class="pc-meter" role="meter" aria-label="Sức khỏe" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="p.hp">
                        <i :style="{ width: `${p.hp}%`, background: hpColor }" />
                    </div>
                    <div class="pc-bar"><span>Lớn lên</span><strong>{{ p.grow_text }}</strong></div>
                    <div class="pc-meter" role="meter" aria-label="Lớn lên" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="p.grow">
                        <i class="is-grow" :style="{ width: `${p.grow}%` }" />
                    </div>
                </div>
            </div>

            <p class="pc-say" role="status">{{ p.say }}</p>

            <div class="pc-week">
                <p class="pc-week-head"><strong>7 ngày qua</strong><small>{{ legend }}</small></p>
                <ol>
                    <li v-for="d in p.days" :key="d.date" :title="d.title">
                        <span class="pc-mark" :class="`is-${d.kind}`" role="img" :aria-label="d.title">{{ d.mark }}</span>
                        <small aria-hidden="true">{{ d.label }}</small>
                    </li>
                </ol>
                <p v-if="p.flex" class="pc-free">Bạn chấm theo ca / theo giờ: ngày không đi làm không bị trừ sức khỏe thú.</p>
                <p v-else class="pc-free">Còn {{ p.free_left }} ngày vắng được miễn trong tháng (không trừ sức khỏe thú).</p>
            </div>
        </template>

        <!-- Cây Tết cả năm -->
        <div v-if="tree?.upcoming" class="pc-tree">
            <TreeArt tree="dao" :stage="0" :size="56" decorative still />
            <div class="pc-tree-info">
                <span><strong>Cây Tết {{ tree.upcoming }}</strong></span>
                <small>Bắt đầu trồng từ ngày 1/1/{{ tree.upcoming }}: lộc từ thú mỗi tháng giúp cây lớn, nở rộ dịp Tết.</small>
            </div>
        </div>
        <div v-else-if="showPicker" class="pc-tree pc-tree-pick">
            <p><strong>Chọn cây Tết {{ tree.year }} của bạn</strong></p>
            <div class="pc-tree-grid" role="group" aria-label="Chọn cây Tết">
                <button
                    v-for="t in p.trees"
                    :key="t.value"
                    type="button"
                    class="pc-tree-btn"
                    :class="{ 'is-on': tree.tree === t.value }"
                    :disabled="!!picking"
                    @click="pickTree(t.value)"
                >
                    <i v-if="picking === t.value" class="pi pi-spin pi-spinner" aria-hidden="true" />
                    <TreeArt v-else :tree="t.value" :stage="4" :size="52" still decorative />
                    {{ t.label }}
                </button>
            </div>
            <small>Chọn một lần cho cả năm; đổi được khi cây còn là hạt giống.</small>
        </div>
        <div v-else-if="tree" class="pc-tree">
            <TreeArt :tree="tree.tree" :stage="tree.stage" :size="64" decorative />
            <div class="pc-tree-info">
                <div class="pc-tree-top">
                    <span>Cây Tết {{ tree.year }}{{ tree.shared ? ' của cả tiệm' : ' của bạn' }}: {{ tree.name }}</span>
                    <strong>{{ tree.loc }}/{{ tree.goal }}</strong>
                </div>
                <div class="pc-meter" role="meter" aria-label="Lộc của cây Tết" aria-valuemin="0" :aria-valuemax="tree.goal" :aria-valuenow="tree.loc">
                    <i class="is-loc" :style="{ width: `${Math.min(100, Math.round((tree.loc * 100) / tree.goal))}%` }" />
                </div>
                <small>{{ treeNote }}</small>
            </div>
            <Button v-if="tree.can_pick" label="Đổi cây" text size="small" @click="choosing = true" />
        </div>
    </section>
</template>
