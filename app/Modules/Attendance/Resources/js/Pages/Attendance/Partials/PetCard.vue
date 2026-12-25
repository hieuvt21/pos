<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import AppDialog from '@/Components/AppDialog.vue';
import PetArt from '../pet/PetArt.vue';
import TreeArt from '../pet/TreeArt.vue';
import '../pet/pet.css';

/**
 * Thẻ thú nuôi trên trang Chấm công: con thú tháng này, sức khỏe, tiến hóa, câu thú nói, 7 ngày qua, cây may mắn cả năm.
 * Vừa chấm công xong thì thú nhảy lên kèm số điểm (nhớ lần xem trước trong sessionStorage vì trang tải lại sau khi chấm).
 * Thẻ rộng (máy tính, người không cần chấm công) thì chia 2 cột: trái là thú, phải là 7 ngày qua, cây may mắn, nút Xem vườn thú.
 * Cài đặt "Nhân viên tự chọn" (quyết định #104): có nút "Chọn thú tháng này" tới khi chọn; mỗi tháng chọn một lần, hỏi lại trước khi lưu.
 * Khung tên (Đồng / Bạc / Vàng / Kim cương) hiện bằng viền màu quanh ô thú, không ghi chữ; chạm vào thú thì hiện tên khung.
 */
const props = defineProps({
    pet: { type: Object, required: true },
});

const p = computed(() => props.pet);
// Chú giải 7 ngày qua: người theo ca / theo giờ không có "vắng", ngày không đi làm là "–"
const legend = computed(() => {
    if (p.value.auto) return 'Đ tự lớn (không cần chấm công) · N nghỉ';
    return p.value.flex ? 'Đ đúng giờ · M muộn · – không đi làm · N nghỉ' : 'Đ đúng giờ · M muộn · V vắng · N nghỉ';
});
const hpColor = computed(() => (p.value.hp >= 70 ? '#3E8E5F' : p.value.hp >= 40 ? '#C98A1B' : '#C2543E'));
// "Mèo · Tháng 1 · Thú nhỡ" (+ tình trạng khi không khỏe, + số lần chết)
const subline = computed(() => {
    const x = p.value;
    return [x.species_name, `Tháng ${x.month}`, x.stage_name, x.mood !== 'khoe' && x.mood_name, x.deaths && `đã chết ${x.deaths} lần`].filter(Boolean).join(' · ');
});
const frameText = computed(() => (p.value.frame ? `Khung ${p.value.frame.name}: ${p.value.frame.months} tháng liền có huy hiệu` : ''));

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
// Chạm vào thú: nhảy lên, có khung thì hiện tên khung (màn hình cảm ứng không có tooltip)
function poke() {
    jump();
    if (!p.value.frame) return;
    floats.value = [{ cls: 'is-frame', text: `Khung ${p.value.frame.name}` }];
    later(() => (floats.value = []), 1700);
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
                t.exp ? { cls: 'is-exp', text: `+${t.exp} tiến hóa` } : null,
                t.hp ? { cls: `is-hp${t.hp < 0 ? ' is-minus' : ''}`, text: `${t.hp > 0 ? '+' : '−'}${Math.abs(t.hp)} sức khỏe` } : null,
            ].filter(Boolean);
            later(() => (floats.value = []), 1700);
        }, 900);
    }
});
onBeforeUnmount(() => timers.forEach(clearTimeout));

/* ---------- Tự chọn thú tháng này ---------- */
const pickOpen = ref(false);
const picked = ref(null); // { value, label, pet }: đang hỏi lại trước khi lưu
const pickBusy = ref(false);
const pickError = ref('');
function openPick() {
    picked.value = null;
    pickError.value = '';
    pickOpen.value = true;
}
function savePick() {
    if (pickBusy.value || !picked.value) return;
    pickBusy.value = true;
    pickError.value = '';
    router.post(route('attendance.garden.species'), { species: picked.value.value }, {
        preserveScroll: true,
        onSuccess: () => {
            pickOpen.value = false;
            jump();
        },
        onError: (e) => (pickError.value = e.species ?? Object.values(e)[0] ?? 'Không lưu được, vui lòng thử lại.'),
        onFinish: () => (pickBusy.value = false),
    });
}

/* ---------- Cây may mắn ---------- */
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
const treePct = computed(() => (tree.value?.goal ? Math.max(2, Math.min(100, Math.round((tree.value.loc * 100) / tree.value.goal))) : 0));
const treeNote = computed(() => {
    const t = tree.value;
    if (!t || t.upcoming) return '';
    if (t.loc === 0) return `${t.stage_name} · lộc cộng lần đầu ngày ${t.next_add}`;
    return t.next ? `${t.stage_name} · còn ${t.next.at - t.loc} lộc tới ${t.next.name}` : `${t.stage_name} · đã đạt mốc cao nhất`;
});
</script>

<template>
    <section class="cc-card pc-card" :aria-label="p.waiting ? 'Thú nuôi tháng này' : `Thú nuôi tháng ${p.month}`">
        <div class="pc-cols">
            <div class="pc-main">
                <div v-if="p.waiting" class="pc-wait">
                    <span class="pc-pet is-still"><PetArt :species="p.species" :stage="0" mood="ngu" :size="148" decorative /></span>
                    <p>Trứng của bạn đang chờ. {{ p.start ? `Bạn bắt đầu tính từ ngày ${p.start}.` : 'Bạn chưa bắt đầu tính trong tháng này.' }}</p>
                </div>

                <template v-else>
                    <div class="pc-body">
                        <button
                            type="button"
                            class="pc-pet"
                            :class="p.frame ? ['has-frame', `is-frame-${p.frame.key}`] : null"
                            :title="frameText || undefined"
                            :aria-label="frameText ? `Chạm để chào ${p.pet_name}. ${frameText}` : `Chạm để chào ${p.pet_name}`"
                            @click="poke"
                        >
                            <PetArt :species="p.species" :stage="p.stage" :mood="p.mood" :size="148" :jump="jumping" :balloons="!!p.birthday && p.mood !== 'chet'" balloonsFit decorative />
                            <span v-for="(f, i) in floats" :key="i" class="pc-float" :class="f.cls" aria-hidden="true">{{ f.text }}</span>
                        </button>
                        <div class="pc-info">
                            <strong class="pc-name">{{ p.pet_name }}</strong>
                            <span class="pc-sub">{{ subline }}</span>
                            <div class="pc-stat">
                                <div class="pc-bar"><span>Sức khỏe</span><span>{{ p.hp }}/100</span></div>
                                <div class="pc-meter" role="meter" aria-label="Sức khỏe" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="p.hp">
                                    <i :style="{ width: `${p.hp}%`, background: hpColor }" />
                                </div>
                            </div>
                            <div class="pc-stat">
                                <div class="pc-bar"><span>Tiến hóa</span><span>{{ p.grow_text }}</span></div>
                                <div class="pc-meter" role="meter" aria-label="Tiến hóa" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="p.grow">
                                    <i class="is-grow" :style="{ width: `${p.grow}%` }" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <p v-if="p.birthday" class="pc-bday"><i class="pi pi-gift" aria-hidden="true" /> Chúc mừng sinh nhật!</p>
                    <p class="pc-say" role="status">{{ p.say }}</p>

                    <div v-if="p.pick" class="pc-choose">
                        <p><strong>Tháng này bạn được tự chọn thú</strong><small>Chưa chọn thì nuôi linh vật của tháng.</small></p>
                        <Button label="Chọn thú tháng này" icon="pi pi-heart" @click="openPick" />
                    </div>
                </template>
            </div>

            <div class="pc-side">
                <div v-if="!p.waiting" class="pc-week">
                    <p class="pc-week-head"><strong>7 ngày qua</strong><small>{{ legend }}</small></p>
                    <ol>
                        <li v-for="d in p.days" :key="d.date" :title="d.title">
                            <span class="pc-mark" :class="`is-${d.kind}`" role="img" :aria-label="d.title">{{ d.mark }}</span>
                            <small aria-hidden="true">{{ d.label }}</small>
                        </li>
                    </ol>
                    <p v-if="p.auto" class="pc-free">Bạn không cần chấm công: thú tự lớn mỗi ngày tiệm mở, không ốm, không chết.</p>
                    <p v-else-if="p.flex" class="pc-free">Bạn chấm theo ca / theo giờ: ngày không đi làm không bị trừ sức khỏe thú.</p>
                    <p v-else class="pc-free">Còn {{ p.free_left }} ngày vắng được miễn trong tháng (không trừ sức khỏe thú).</p>
                </div>

                <!-- Cây may mắn cả năm -->
                <div v-if="tree?.upcoming" class="pc-tree">
                    <TreeArt tree="dao" :stage="0" :size="56" decorative still />
                    <div class="pc-tree-info">
                        <div class="pc-tree-top"><span>Cây may mắn {{ tree.upcoming }}</span><span>Sắp có</span></div>
                        <small>Bắt đầu trồng từ ngày 1/1/{{ tree.upcoming }}: lộc từ thú mỗi tháng giúp cây lớn, nở rộ dịp Tết.</small>
                    </div>
                </div>
                <div v-else-if="showPicker" class="pc-tree pc-tree-pick">
                    <p class="pc-tree-top"><span>Chọn cây may mắn {{ tree.year }} của bạn</span></p>
                    <div class="pc-tree-grid" role="group" aria-label="Chọn cây may mắn">
                        <button
                            v-for="t in p.trees"
                            :key="t.value"
                            type="button"
                            class="pc-tree-btn"
                            :class="{ 'is-on': tree.tree === t.value }"
                            :aria-pressed="tree.tree === t.value"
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
                    <TreeArt :tree="tree.tree" :stage="tree.stage" :size="56" decorative />
                    <div class="pc-tree-info">
                        <div class="pc-tree-top">
                            <span>Cây may mắn {{ tree.year }}{{ tree.shared ? ' của cả tiệm' : ' của bạn' }}: {{ tree.name }}</span>
                            <span>{{ tree.loc }}/{{ tree.goal }}</span>
                        </div>
                        <div class="pc-meter is-tree" role="meter" aria-label="Lộc của cây may mắn" aria-valuemin="0" :aria-valuemax="tree.goal" :aria-valuenow="tree.loc">
                            <i class="is-loc" :style="{ width: `${treePct}%` }" />
                        </div>
                        <div class="pc-tree-foot">
                            <small>{{ treeNote }}</small>
                            <button v-if="tree.can_pick" type="button" class="pc-tree-change" @click="choosing = true">Đổi cây</button>
                        </div>
                    </div>
                </div>

                <Link :href="route('attendance.garden')" class="pc-garden"><i class="pi pi-heart" aria-hidden="true" /> Xem vườn thú</Link>
            </div>
        </div>

        <!-- Tự chọn thú: chạm một con rồi xác nhận (chọn rồi không đổi trong tháng) -->
        <AppDialog
            v-model:visible="pickOpen"
            :header="picked ? 'Nuôi con này nhé?' : `Chọn thú tháng ${p.month}`"
            class="cc-cal-sheet pc-pick"
            :style="{ width: '34rem' }"
            :breakpoints="{ '575px': '94vw' }"
        >
            <div v-if="picked" class="pc-pick-ask">
                <span class="pc-pet is-still"><PetArt :species="picked.value" :stage="3" mood="khoe" :size="148" decorative /></span>
                <p>
                    <strong>{{ picked.label }} · {{ picked.pet }}</strong>
                    Chọn rồi thì nuôi tới hết tháng {{ p.month }}, không đổi được. Sức khỏe và điểm tiến hóa của bạn giữ nguyên.
                </p>
                <p v-if="pickError" class="pc-pick-err" role="alert">{{ pickError }}</p>
            </div>
            <template v-else>
                <p class="pc-pick-hint">Mỗi tháng chọn một lần. Chạm vào con bạn thích.</p>
                <div class="pc-pick-grid">
                    <button v-for="o in p.pick?.options ?? []" :key="o.value" type="button" class="pc-pick-btn" @click="picked = o">
                        <PetArt :species="o.value" :stage="3" mood="khoe" :size="76" still decorative />
                        <strong>{{ o.label }}</strong>
                        <small>{{ o.pet }}</small>
                    </button>
                </div>
            </template>
            <template v-if="picked" #footer>
                <div class="dialog-actions">
                    <Button label="Chọn con khác" severity="secondary" text :disabled="pickBusy" @click="picked = null" />
                    <Button :label="`Nuôi ${picked.pet}`" icon="pi pi-check" :loading="pickBusy" @click="savePick" />
                </div>
            </template>
        </AppDialog>
    </section>
</template>
