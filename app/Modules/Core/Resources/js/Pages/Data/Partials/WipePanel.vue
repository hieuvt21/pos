<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import AppDialog from '@/Components/AppDialog.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';

/*
 * Hệ thống → Dữ liệu > Xóa dữ liệu (chỉ quản trị viên). Chọn mục → hộp xác nhận liệt kê đúng những gì sẽ mất
 * (kể cả phần xóa kèm) → gõ chữ xác nhận + mật khẩu. Server tự sao lưu trước khi xóa.
 */
const props = defineProps({
    sets: { type: Array, required: true }, // [{ key, label, icon, hidden, deletes, keeps, pulls, counts: [{ label, value }] }]
    history: { type: Array, default: () => [] },
    words: { type: Object, required: true }, // { some, all }
});

const ALL = 'all';
const cards = computed(() => props.sets.filter((s) => !s.hidden));
const byKey = computed(() => Object.fromEntries(props.sets.map((s) => [s.key, s])));
const number = new Intl.NumberFormat('vi-VN');

/** Số lượng sẽ mất khi xóa các mục này, gồm cả phần xóa kèm (mỗi phần chỉ tính một lần). */
function countsOf(keys) {
    const all = new Set(keys.flatMap((k) => [k, ...(byKey.value[k]?.pulls ?? [])]));
    return props.sets.filter((s) => all.has(s.key)).flatMap((s) => s.counts).filter((c) => c.value > 0);
}
const countText = (keys) => countsOf(keys).map((c) => `${number.format(c.value)} ${c.label}`).join(' · ') || 'Chưa có dữ liệu';

const picked = ref([]);
const isAll = computed(() => picked.value.includes(ALL));
function toggleAll(on) {
    picked.value = on ? [ALL] : [];
}
const pickedCards = computed(() => cards.value.filter((c) => picked.value.includes(c.key)));

/* ---- Xác nhận ---- */
const dialog = ref(false);
const form = useForm({ items: [], confirm: '', password: '' });
const word = computed(() => (isAll.value ? props.words.all : props.words.some));
const plain = (s) => s.normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/gi, 'd').replace(/\s+/g, ' ').trim().toUpperCase();
const ready = computed(() => plain(form.confirm) === word.value && form.password !== '');
watch(() => form.confirm, () => form.clearErrors('confirm'));
// Sai mật khẩu thì ô được làm trống: chỉ xóa lỗi khi người dùng gõ lại
watch(() => form.password, (v) => v && form.clearErrors('password'));

function open() {
    form.reset();
    form.clearErrors();
    dialog.value = true;
}
function submit() {
    if (!ready.value || form.processing) return;
    form.items = [...picked.value];
    form.post(route('app-data.wipe'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            dialog.value = false;
            picked.value = [];
            form.reset();
        },
        onError: () => form.reset('password'),
    });
}

const pad = (n) => String(n).padStart(2, '0');
function when(iso) {
    const d = new Date(iso);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
</script>

<template>
    <section class="app-panel dt-panel" aria-labelledby="dt-wipe-title">
        <div class="app-toolbar">
            <h2 id="dt-wipe-title" class="dt-title">
                Xóa dữ liệu
                <HelpTip>App tự tạo một bản sao lưu ngay trước khi xóa. Không sao lưu được thì không xóa. Nên làm khi không có ai đang bán hàng hoặc chấm công.</HelpTip>
            </h2>
        </div>

        <div class="ap-body dt-body">
            <fieldset class="wd-grid">
                <legend class="app-sr">Chọn dữ liệu cần xóa</legend>
                <div v-for="c in cards" :key="c.key" class="wd-opt" :class="{ 'is-on': picked.includes(c.key), 'is-off': isAll }">
                    <label class="wd-label" :for="`wd-${c.key}`">
                        <Checkbox v-model="picked" :value="c.key" :inputId="`wd-${c.key}`" :disabled="isAll" />
                        <i :class="c.icon" class="wd-icon" aria-hidden="true" />
                        <span class="wd-text">
                            <strong>{{ c.label }}</strong>
                            <span>{{ countText([c.key]) }}</span>
                        </span>
                    </label>
                    <HelpTip :label="`Xóa ${c.label} gồm những gì`">
                        <b>Xóa:</b> {{ c.deletes }}<br />
                        <b>Giữ lại:</b> {{ c.keeps }}
                    </HelpTip>
                </div>

                <div class="wd-opt wd-all" :class="{ 'is-on': isAll }">
                    <label class="wd-label" for="wd-all">
                        <Checkbox :modelValue="isAll" binary inputId="wd-all" @update:modelValue="toggleAll" />
                        <i class="pi pi-refresh wd-icon" aria-hidden="true" />
                        <span class="wd-text">
                            <strong>Tất cả (đưa app về ban đầu)</strong>
                            <span>Mọi dữ liệu, ảnh, cài đặt, vai trò và tài khoản nhân viên</span>
                        </span>
                    </label>
                </div>
            </fieldset>

            <div class="wd-foot">
                <span class="wd-picked" role="status">{{ isAll ? 'Đã chọn: Tất cả' : picked.length ? `Đã chọn ${picked.length} mục` : 'Chưa chọn mục nào' }}</span>
                <Button label="Xóa dữ liệu" icon="pi pi-trash" severity="danger" :disabled="!picked.length" @click="open" />
            </div>

            <div v-if="history.length" class="wd-history">
                <h3>Đã xóa gần đây</h3>
                <ul>
                    <li v-for="h in history" :key="h.id">{{ when(h.at) }} · {{ h.by }} · {{ h.text }}</li>
                </ul>
            </div>
        </div>

        <AppDialog
            v-model:visible="dialog"
            :header="isAll ? 'Xóa tất cả dữ liệu?' : 'Xóa dữ liệu đã chọn?'"
            :style="{ width: '32rem' }"
            :closable="!form.processing"
            :closeOnEscape="!form.processing"
        >
            <form novalidate @submit.prevent="submit">
                <div class="wd-summary">
                    <template v-if="isAll">
                        <p><b>Sẽ xóa hết:</b> {{ countText(cards.map((c) => c.key)) }}, cùng mọi ảnh, cài đặt, vai trò và tài khoản nhân viên.</p>
                        <p><b>Còn lại:</b> một tài khoản tên <b>admin</b>, dùng mật khẩu bạn nhập bên dưới, và các bản sao lưu trên máy chủ.</p>
                        <p>Mọi máy đang dùng app sẽ bị đăng xuất.</p>
                    </template>
                    <template v-else>
                        <p><b>Sẽ xóa:</b> {{ countText(pickedCards.map((c) => c.key)) }}.</p>
                        <ul>
                            <li v-for="c in pickedCards" :key="c.key"><b>{{ c.label }}:</b> {{ c.deletes }}</li>
                        </ul>
                    </template>
                </div>

                <div class="field">
                    <label for="wd-confirm">Gõ <b class="wd-word">{{ word }}</b> để xác nhận <span class="app-req" aria-hidden="true">*</span></label>
                    <InputText
                        id="wd-confirm"
                        v-model="form.confirm"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        data-nocap
                        fluid
                        :disabled="form.processing"
                        :invalid="!!form.errors.confirm"
                    />
                    <small v-if="form.errors.confirm" class="field-error" role="alert">{{ form.errors.confirm }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="wd-password">Mật khẩu của bạn <span class="app-req" aria-hidden="true">*</span></FieldLabel>
                    <Password
                        v-model="form.password"
                        inputId="wd-password"
                        :feedback="false"
                        toggleMask
                        autocomplete="current-password"
                        fluid
                        :disabled="form.processing"
                        :invalid="!!form.errors.password"
                    />
                    <small v-if="form.errors.password" class="field-error" role="alert">{{ form.errors.password }}</small>
                </div>
                <p v-if="form.errors.items" class="field-error" role="alert">{{ form.errors.items }}</p>
                <p v-if="form.processing" class="wd-wait" role="status">Đang sao lưu rồi xóa, đừng đóng trang…</p>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined :disabled="form.processing" @click="dialog = false" />
                    <Button type="submit" :label="isAll ? 'Xóa tất cả' : 'Xóa'" icon="pi pi-trash" severity="danger" :loading="form.processing" :disabled="!ready" />
                </div>
            </form>
        </AppDialog>
    </section>
</template>

<style>
.wd-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: 0.6rem; min-width: 0; margin: 0; padding: 0; border: 0; }
.wd-opt { display: flex; align-items: center; gap: 0.3rem; padding-right: 0.7rem; border: 1px solid var(--app-line); border-radius: 0.9rem; background: rgba(255, 255, 255, 0.6); }
.wd-opt.is-on { border-color: #dc2626; background: #fef2f2; }
.wd-opt.is-off { opacity: 0.55; }
.wd-all { grid-column: 1 / -1; border-color: #fca5a5; }
.wd-label { display: flex; flex: 1; align-items: center; gap: 0.7rem; min-width: 0; min-height: 3.5rem; padding: 0.6rem 0 0.6rem 0.8rem; cursor: pointer; }
.wd-icon { color: var(--app-primary); font-size: 1.1rem; }
.wd-all .wd-icon { color: #dc2626; }
.wd-text { display: grid; gap: 0.1rem; min-width: 0; }
.wd-text strong { font-size: 0.95rem; }
.wd-text span { color: var(--app-muted); font-size: 0.82rem; line-height: 1.4; }
.wd-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.6rem; }
.wd-foot .p-button { min-height: 2.75rem; }
.wd-picked { color: var(--app-muted); font-size: 0.9rem; }
.wd-history { padding-top: 0.9rem; border-top: 1px solid var(--app-line); }
.wd-history h3 { margin: 0 0 0.4rem; font-size: 0.88rem; font-weight: 600; }
.wd-history ul { display: grid; gap: 0.25rem; margin: 0; padding: 0; list-style: none; color: var(--app-muted); font-size: 0.85rem; }
.wd-summary { margin-bottom: 1rem; padding: 0.75rem 0.9rem; border-radius: 0.8rem; background: #fef2f2; color: #7f1d1d; font-size: 0.9rem; line-height: 1.5; }
.wd-summary p { margin: 0; }
.wd-summary p + p, .wd-summary ul + p { margin-top: 0.4rem; }
.wd-summary ul { margin: 0.4rem 0 0; padding-left: 1.1rem; list-style: disc; }
.wd-word { letter-spacing: 0.04em; color: #b91c1c; }
.wd-wait { margin: 0; color: var(--app-muted); font-size: 0.88rem; }
@media (max-width: 639px) {
    .wd-foot .p-button { width: 100%; }
}
</style>
