<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import ToggleSwitch from 'primevue/toggleswitch';
import AppLayout from '@/Layouts/AppLayout.vue';
import PetArt from './pet/PetArt.vue';
import TreeArt from './pet/TreeArt.vue';
import './attendance.css';
import './pet/pet.css';

/**
 * Cài đặt game nuôi thú: bật / tắt, chọn loài mỗi tháng (theo lịch, bốc ngẫu nhiên không trùng, hoặc nhân viên tự chọn), loài đang dùng,
 * cây may mắn cả năm (mỗi người tự chọn / cả tiệm chung một cây), độ khó, số ngày vắng được miễn, Vườn thú cho mọi người xem.
 */
const props = defineProps({
    settings: { type: Object, required: true },
    months: { type: Array, default: () => [] }, // 12 tháng từ tháng này: [{ ym, month, year, species, locked, now }]
    year: { type: Number, required: true },
    current: { type: Object, required: true }, // { ym, species }
    cycle: { type: Object, required: true }, // { used, left, next }
    species: { type: Array, default: () => [] }, // [{ value, label }]
    trees: { type: Array, default: () => [] },
    levels: { type: Array, default: () => [] }, // [{ value, label, note }]
    sharedOrder: { type: String, default: '' },
});

const name = Object.fromEntries(props.species.map((s) => [s.value, s.label]));
const form = useForm({
    enabled: props.settings.enabled,
    pick: props.settings.pick,
    schedule: Object.fromEntries(props.months.filter((m) => !m.locked).map((m) => [m.ym, m.species])),
    excluded: [...props.settings.excluded],
    level: props.settings.level,
    free_absences: props.settings.free_absences,
    garden_public: props.settings.garden_public,
    tree: props.settings.tree,
    tree_mode: props.settings.tree_mode,
});

const inUse = computed(() => props.species.length - form.excluded.length);
function toggleSpecies(key) {
    const i = form.excluded.indexOf(key);
    if (i >= 0) form.excluded.splice(i, 1);
    else if (inUse.value > 2) form.excluded.push(key);
}
const levelNote = computed(() => props.levels.find((l) => l.value === form.level)?.note ?? '');
const save = () => form.put(route('attendance.settings.pet.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Cài đặt game nuôi thú" />
    <AppLayout title="Cài đặt game">
        <form class="cc-page cc-settings" @submit.prevent="save">
            <Link :href="route('attendance.settings')" class="cc-link ps-back"><i class="pi pi-arrow-left" aria-hidden="true" /> Cài đặt chấm công</Link>

            <div class="cc-col">
                <section class="app-panel cc-sec" aria-labelledby="ps-on">
                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.enabled" inputId="ps-enabled" />
                        <span>
                            <strong id="ps-on">Bật game nuôi thú</strong>
                            <small>Tắt thì ẩn thẻ thú và Vườn thú, điểm vẫn tính lại khi bật.</small>
                        </span>
                    </label>
                </section>

                <section class="app-panel cc-sec" aria-labelledby="ps-pick">
                    <h2 id="ps-pick" class="cc-h"><i class="pi pi-calendar" aria-hidden="true" /> Linh vật từng tháng</h2>
                    <label class="ps-choice" :class="{ 'is-on': form.pick === 'schedule' }">
                        <input v-model="form.pick" type="radio" name="ps-pick" value="schedule" />
                        <span>
                            <strong>Theo lịch admin chọn</strong>
                            <small>Chọn linh vật cho từng tháng tới. Tháng đang nuôi thì không đổi được.</small>
                        </span>
                    </label>
                    <label class="ps-choice" :class="{ 'is-on': form.pick === 'random' }">
                        <input v-model="form.pick" type="radio" name="ps-pick" value="random" />
                        <span>
                            <strong>Ngẫu nhiên, không trùng</strong>
                            <small>Ngày 1 mỗi tháng app tự bốc một linh vật chưa dùng. Dùng hết thì bắt đầu vòng mới, không lặp lại linh vật của tháng trước.</small>
                        </span>
                    </label>

                    <label class="ps-choice" :class="{ 'is-on': form.pick === 'self' }">
                        <input v-model="form.pick" type="radio" name="ps-pick" value="self" />
                        <span>
                            <strong>Nhân viên tự chọn</strong>
                            <small>Mỗi người chọn thú của mình trên thẻ thú, một lần mỗi tháng, chọn rồi không đổi. Ai chưa chọn thì nuôi linh vật của tháng theo lịch dưới đây.</small>
                        </span>
                    </label>

                    <template v-if="form.pick !== 'random'">
                        <h3 class="cc-h">{{ form.pick === 'self' ? 'Linh vật khi chưa chọn' : 'Lịch 12 tháng tới' }}</h3>
                        <ul class="ps-months">
                            <li v-for="m in months" :key="m.ym">
                                <span class="ps-mlabel">Tháng {{ m.month }}<small>{{ m.year }}</small></span>
                                <PetArt v-if="(m.locked ? m.species : form.schedule[m.ym])" :species="m.locked ? m.species : form.schedule[m.ym]" :stage="2" mood="khoe" :size="40" still decorative />
                                <span v-else />
                                <span v-if="m.locked" class="ps-now">
                                    {{ m.species ? name[m.species] : 'Chưa có game' }}
                                    <Tag v-if="m.now" value="Đang nuôi" severity="success" />
                                </span>
                                <Select
                                    v-else
                                    v-model="form.schedule[m.ym]"
                                    :options="species"
                                    optionLabel="label"
                                    optionValue="value"
                                    :aria-label="`Linh vật tháng ${m.month}`"
                                />
                            </li>
                        </ul>
                    </template>
                    <p v-else class="ps-cycle">
                        Tháng này: <strong>{{ name[current.species] }}</strong>. Vòng bốc hiện tại đã dùng {{ cycle.used.length }} trong {{ inUse }} loài
                        <template v-if="cycle.used.length">({{ cycle.used.map((k) => name[k]).join(', ') }})</template>.
                        Tháng sau bốc vào ngày {{ cycle.next }}. Nhân viên chỉ biết linh vật mới khi trứng nở.
                    </p>
                </section>
            </div>

            <div class="cc-col">
                <section class="app-panel cc-sec" aria-labelledby="ps-lib">
                    <h2 id="ps-lib" class="cc-h"><i class="pi pi-th-large" aria-hidden="true" /> Loài thú ({{ inUse }}/{{ species.length }} đang dùng)</h2>
                    <p class="cc-muted">Bấm vào loài để bỏ hoặc dùng lại (giữ ít nhất 2 loài). Khi app có loài mới, loài đó tự hiện ở đây.</p>
                    <div class="ps-lib">
                        <button
                            v-for="s in species"
                            :key="s.value"
                            type="button"
                            :aria-pressed="!form.excluded.includes(s.value)"
                            @click="toggleSpecies(s.value)"
                        >
                            <PetArt :species="s.value" :stage="2" mood="khoe" :size="52" still decorative />
                            {{ s.label }}
                        </button>
                    </div>
                    <p v-if="form.errors.excluded" class="ps-error">{{ form.errors.excluded }}</p>
                </section>

                <section class="app-panel cc-sec" aria-labelledby="ps-tree">
                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.tree" inputId="ps-tree-on" />
                        <span>
                            <strong id="ps-tree">Cây may mắn cả năm</strong>
                            <small>Trồng cả năm bằng lộc từ thú tháng, nở rộ dịp Tết.</small>
                        </span>
                    </label>
                    <template v-if="form.tree">
                        <label class="ps-choice" :class="{ 'is-on': form.tree_mode === 'own' }">
                            <input v-model="form.tree_mode" type="radio" name="ps-tree-mode" value="own" />
                            <span>
                                <strong>Mỗi người tự chọn cây</strong>
                                <small>Đầu năm mỗi người chọn một trong {{ trees.length }} cây trên thẻ thú. Vườn có đủ loại cây.</small>
                            </span>
                        </label>
                        <label class="ps-choice" :class="{ 'is-on': form.tree_mode === 'shared' }">
                            <input v-model="form.tree_mode" type="radio" name="ps-tree-mode" value="shared" />
                            <span>
                                <strong>Cả tiệm chung một cây</strong>
                                <small>Xoay vòng theo năm: {{ sharedOrder }}, rồi lặp lại.</small>
                            </span>
                        </label>
                        <div class="ps-trees">
                            <div v-for="t in trees" :key="t.value">
                                <TreeArt :tree="t.value" :stage="4" :size="60" still decorative />
                                {{ t.label }}
                            </div>
                        </div>
                    </template>
                </section>

                <section class="app-panel cc-sec" aria-labelledby="ps-rules">
                    <h2 id="ps-rules" class="cc-h"><i class="pi pi-sliders-h" aria-hidden="true" /> Luật chơi</h2>
                    <p class="cc-label" id="ps-level-label">Độ khó</p>
                    <div class="ps-seg" role="group" aria-labelledby="ps-level-label">
                        <button v-for="l in levels" :key="l.value" type="button" :aria-pressed="form.level === l.value" @click="form.level = l.value">{{ l.label }}</button>
                    </div>
                    <p class="cc-muted">{{ levelNote }} Đúng giờ +10 tiến hóa, +5 sức khỏe.</p>

                    <div class="ps-row">
                        <span>
                            <strong id="ps-free-label">Ngày vắng được miễn mỗi tháng</strong>
                            <small>Không trừ sức khỏe thú. Người chấm theo ca / theo giờ: ngày không đi làm không bị trừ sức khỏe.</small>
                        </span>
                        <span class="ps-step" role="group" aria-labelledby="ps-free-label">
                            <Button type="button" icon="pi pi-minus" outlined rounded aria-label="Bớt một ngày" :disabled="form.free_absences <= 0" @click="form.free_absences--" />
                            <output aria-live="polite">{{ form.free_absences }}</output>
                            <Button type="button" icon="pi pi-plus" outlined rounded aria-label="Thêm một ngày" :disabled="form.free_absences >= 6" @click="form.free_absences++" />
                        </span>
                    </div>

                    <label class="cc-switch">
                        <ToggleSwitch v-model="form.garden_public" inputId="ps-public" />
                        <span>
                            <strong>Vườn thú cho mọi người xem</strong>
                            <small>Chỉ hiện hình và tình trạng thú, không hiện số lần muộn. Tắt thì nhân viên chỉ thấy thú của mình (quản lý vẫn thấy hết).</small>
                        </span>
                    </label>
                </section>
            </div>
            <div class="ps-foot">
                <Button type="submit" label="Lưu cài đặt" icon="pi pi-check" :loading="form.processing" />
            </div>
        </form>
    </AppLayout>
</template>
