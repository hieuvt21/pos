<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useToast } from 'primevue/usetoast';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import DateInput from '@/Components/DateInput.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { addDays } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { postJson } from '@/utils/postJson';
import { itemText } from '@/utils/tasks';
import { xsrfFetch } from '@/utils/xsrfFetch';

/**
 * Hộp thoại Giao việc / Sửa việc, dùng chung ở màn bán hàng, hóa đơn và trang Công việc. Tự tải danh sách nhân viên
 * và thông tin hóa đơn khi mở, nên trang dùng nó không phải gửi kèm dữ liệu gì.
 *   <TaskAssignDialog v-model:visible="open" :saleId="sale.id" @saved="(t) => ..." />   giao việc từ hóa đơn
 *   <TaskAssignDialog v-model:visible="open" :task="task" @saved="..." />                sửa việc (dữ liệu TaskQuery::toArray)
 */
const visible = defineModel('visible', { type: Boolean, default: false });
const props = defineProps({
    saleId: { type: Number, default: null },
    task: { type: Object, default: null },
});
const emit = defineEmits(['saved']); // { id, code }

const toast = useToast();
const newKey = () => (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);

const options = ref(null); // GET tasks.form
const loadError = ref('');
const errors = ref({});
const saving = ref(false);
const staffQuery = ref('');
const suggestions = ref([]);
const form = reactive({ title: '', staff: [], date: '', time: '', customer_id: null, customer_name: '', customer_phone: '', address: '', note: '', line_ids: [] });
let key = '';

watch(visible, (open) => open && load(), { immediate: true });

async function getJson(url) {
    const res = await xsrfFetch(url, { headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}

async function load() {
    const t = props.task;
    options.value = null;
    loadError.value = '';
    errors.value = {};
    staffQuery.value = '';
    key = newKey();
    let data;
    try {
        data = await getJson(route('tasks.form', t ? { task: t.id } : props.saleId ? { sale: props.saleId } : {}));
    } catch {
        loadError.value = 'Không tải được danh sách nhân viên. Kiểm tra mạng rồi thử lại.';
        return;
    }
    Object.assign(form, {
        title: t?.title ?? (data.sale ? data.titles[0] : ''),
        // Người đã từ chối thì không chọn sẵn: chọn lại nghĩa là hỏi lại từ đầu
        staff: t ? t.staff.filter((s) => s.user_id && s.status !== 'declined').map((s) => s.user_id) : [],
        date: t?.date ?? data.today,
        time: t?.time ?? '',
        customer_id: t ? t.customer_id : (data.sale?.customer_id ?? null),
        customer_name: (t ? t.customer_name : data.sale?.customer_name) ?? '',
        customer_phone: (t ? t.customer_phone : data.sale?.customer_phone) ?? '',
        address: (t ? t.address : data.sale?.address) ?? '',
        note: t?.note ?? '',
        line_ids: t ? t.items.map((i) => i.line_id) : (data.sale?.items ?? []).map((i) => i.line_id),
    });
    options.value = data;
}

/* ---------- Nhân viên ---------- */
const plain = (s) => String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase();
const staffList = computed(() => {
    const all = options.value?.staff ?? [];
    const q = plain(staffQuery.value.trim());
    return q ? all.filter((s) => plain(s.name).includes(q) || form.staff.includes(s.id)) : all;
});
const answerOf = (id) => props.task?.staff.find((s) => s.user_id === id) ?? null;
function toggleStaff(id) {
    const i = form.staff.indexOf(id);
    if (i >= 0) form.staff.splice(i, 1);
    else form.staff.push(id);
    clear('staff');
}

/* ---------- Ngày ---------- */
const dayChips = computed(() => {
    const today = options.value?.today;
    return today ? [{ label: 'Hôm nay', value: today }, { label: 'Ngày mai', value: addDays(today, 1) }, { label: 'Ngày kia', value: addDays(today, 2) }] : [];
});
// Việc cũ đã qua ngày: vẫn giữ được ngày cũ khi chỉ sửa ghi chú
const minDate = computed(() => (props.task && props.task.date < options.value?.today ? props.task.date : options.value?.today));

/* ---------- Khách: gõ tay (khách lẻ) hoặc chọn khách có sẵn để điền nhanh ---------- */
const fromSale = computed(() => !!(props.saleId || props.task?.sale_code));
async function searchCustomers(e) {
    try {
        suggestions.value = await getJson(route('tasks.customers', { q: e.query }));
    } catch {
        suggestions.value = [];
    }
}
function pickCustomer(e) {
    const c = e.value;
    Object.assign(form, { customer_id: c.id, customer_name: c.name, customer_phone: c.phone ?? '', address: c.address ?? '' });
    clear('customer_name', 'customer_phone', 'address');
}
// AutoComplete không tự viết hoa tên như ô thường (utils/autoCapitalize.js): viết hoa khi rời ô, trừ khách có sẵn
function capName() {
    if (!form.customer_id) form.customer_name = form.customer_name.replace(/(^|\s)(\p{Ll})/gu, (m, sp, ch) => sp + ch.toLocaleUpperCase('vi'));
}
// Sửa tên bằng tay thì không còn là khách vừa chọn
function onCustomerName(value) {
    if (value && typeof value === 'object') return; // AutoComplete đang chọn một dòng, pickCustomer sẽ điền
    form.customer_name = value ?? '';
    if (!fromSale.value) form.customer_id = null;
}

/* ---------- Hàng cần làm (việc từ hóa đơn) ---------- */
const saleItems = computed(() => {
    const list = [...(options.value?.sale?.items ?? [])];
    for (const i of props.task?.items ?? []) if (!list.some((x) => x.line_id === i.line_id)) list.push(i); // hóa đơn đã trả hàng / đã xóa
    return list;
});

/* ---------- Lưu ---------- */
const clear = (...names) => names.forEach((n) => delete errors.value[n]);
const errorOf = (name) => errors.value[name] ?? Object.entries(errors.value).find(([k]) => k.startsWith(`${name}.`))?.[1];
const otherError = computed(() => {
    const shown = ['title', 'staff', 'date', 'time', 'customer_name', 'customer_phone', 'address', 'note'];
    return errors.value._ ?? Object.entries(errors.value).find(([k]) => !shown.includes(k.split('.')[0]))?.[1] ?? '';
});
const box = ref(null);

async function submit() {
    if (saving.value) return;
    saving.value = true;
    errors.value = {};
    const body = { ...form, time: form.time || null, line_ids: saleItems.value.length ? form.line_ids : null };
    const res = props.task
        ? await postJson(route('tasks.update', props.task.id), { ...body, _method: 'PUT', revision: props.task.revision })
        : await postJson(route('tasks.store'), { ...body, sale_id: props.saleId, idempotency_key: key });
    saving.value = false;
    if (!res.ok) {
        errors.value = res.errors ?? { _: res.message };
        await nextTick();
        box.value?.querySelector('.field-error')?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        return;
    }
    visible.value = false;
    toast.add({ severity: 'success', summary: res.message, life: 3000 });
    emit('saved', { id: res.id, code: res.code });
}
</script>

<template>
    <AppDialog
        v-model:visible="visible"
        :focusFirst="false"
        :header="task ? `Sửa việc ${task.code}` : 'Giao việc'"
        :style="{ width: '44rem' }"
        :breakpoints="{ '767px': '96vw' }"
    >
        <div v-if="loadError" class="ta-state">
            <p class="app-desc">{{ loadError }}</p>
            <Button label="Thử lại" icon="pi pi-refresh" severity="secondary" outlined @click="load" />
        </div>
        <p v-else-if="!options" class="ta-state app-desc" role="status"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải...</p>

        <form v-else ref="box" novalidate @submit.prevent="submit">
            <p v-if="options.sale?.existing" class="ta-warn" role="status">
                <i class="pi pi-info-circle" aria-hidden="true" /> Hóa đơn {{ options.sale.code }} đã giao {{ options.sale.existing }} việc trước đó.
            </p>

            <div class="field">
                <label for="ta-title">Việc cần làm <span class="app-req" aria-hidden="true">*</span></label>
                <InputText id="ta-title" v-model="form.title" maxlength="150" autocomplete="off" placeholder="Ví dụ: Lắp đặt" fluid aria-required="true" :invalid="!!errorOf('title')" @update:modelValue="clear('title')" />
                <div class="ta-chips" role="group" aria-label="Chọn nhanh việc cần làm">
                    <button v-for="t in options.titles" :key="t" type="button" class="app-chip" :class="{ 'is-on': form.title === t }" :aria-pressed="form.title === t" @click="((form.title = t), clear('title'))">{{ t }}</button>
                </div>
                <small v-if="errorOf('title')" class="field-error" role="alert">{{ errorOf('title') }}</small>
            </div>

            <fieldset class="field ta-fieldset">
                <legend>Người làm <span class="app-req" aria-hidden="true">*</span> <small v-if="form.staff.length">đã chọn {{ form.staff.length }}</small></legend>
                <InputText v-if="options.staff.length > 8" v-model="staffQuery" data-nocap type="search" placeholder="Tìm nhân viên" aria-label="Tìm nhân viên" autocomplete="off" fluid />
                <div v-if="staffList.length" class="ta-staff" :class="{ 'is-long': options.staff.length > 8 }">
                    <button v-for="s in staffList" :key="s.id" type="button" class="ta-person" :class="{ 'is-on': form.staff.includes(s.id) }" :aria-pressed="form.staff.includes(s.id)" @click="toggleStaff(s.id)">
                        <UserAvatar :name="s.name" :url="s.avatar_url" />
                        <span class="ta-person-text">
                            <strong>{{ s.name }}</strong>
                            <small v-if="answerOf(s.id)">{{ answerOf(s.id).label }}<template v-if="answerOf(s.id).reason">: {{ answerOf(s.id).reason }}</template></small>
                            <small v-else-if="s.technician">Kỹ thuật</small>
                        </span>
                        <i :class="form.staff.includes(s.id) ? 'pi pi-check-circle' : 'pi pi-circle'" aria-hidden="true" />
                    </button>
                </div>
                <p v-else class="app-desc">{{ options.staff.length ? 'Không thấy nhân viên nào.' : 'Chưa ai có quyền "Nhận và làm việc được giao". Bật ở Hệ thống → Vai trò & quyền.' }}</p>
                <small v-if="errorOf('staff')" class="field-error" role="alert">{{ errorOf('staff') }}</small>
            </fieldset>

            <div class="ta-grid">
                <div class="field">
                    <label for="ta-date">Ngày làm <span class="app-req" aria-hidden="true">*</span></label>
                    <DateInput v-model="form.date" inputId="ta-date" :min="minDate" :max="options.max_date" :invalid="!!errorOf('date')" @update:modelValue="clear('date')" />
                    <div class="ta-chips" role="group" aria-label="Chọn nhanh ngày làm">
                        <button v-for="d in dayChips" :key="d.value" type="button" class="app-chip" :class="{ 'is-on': form.date === d.value }" :aria-pressed="form.date === d.value" @click="((form.date = d.value), clear('date'))">{{ d.label }}</button>
                    </div>
                    <small v-if="errorOf('date')" class="field-error" role="alert">{{ errorOf('date') }}</small>
                </div>
                <div class="field">
                    <FieldLabel for="ta-time">Giờ làm
                        <template #help>Có giờ thì app nhắc người làm trước 60 phút. Bỏ trống nếu chưa hẹn giờ.</template>
                    </FieldLabel>
                    <TimeSelect v-model="form.time" inputId="ta-time" :invalid="!!errorOf('time')" />
                    <small v-if="errorOf('time')" class="field-error" role="alert">{{ errorOf('time') }}</small>
                </div>
            </div>

            <div class="ta-grid">
                <div class="field">
                    <label for="ta-customer">Tên khách</label>
                    <InputText v-if="fromSale" id="ta-customer" v-model="form.customer_name" data-cap="words" maxlength="255" autocomplete="off" fluid :invalid="!!errorOf('customer_name')" />
                    <AutoComplete
                        v-else
                        :modelValue="form.customer_name"
                        inputId="ta-customer"
                        :suggestions="suggestions"
                        optionLabel="name"
                        placeholder="Gõ tên mới, hoặc tìm khách cũ"
                        :minLength="1"
                        :delay="250"
                        :showEmptyMessage="false"
                        :pt="{ pcInputText: { root: { maxlength: 255 } } }"
                        fluid
                        autocomplete="off"
                        :invalid="!!errorOf('customer_name')"
                        @update:modelValue="onCustomerName"
                        @blur="capName"
                        @complete="searchCustomers"
                        @item-select="pickCustomer"
                    >
                        <template #option="{ option }">
                            <div class="ta-opt">
                                <strong>{{ option.name }}</strong>
                                <small>{{ option.code }}<template v-if="option.phone"> · {{ formatPhone(option.phone) }}</template><template v-if="option.address"> · {{ option.address }}</template></small>
                            </div>
                        </template>
                    </AutoComplete>
                    <small v-if="errorOf('customer_name')" class="field-error" role="alert">{{ errorOf('customer_name') }}</small>
                </div>
                <div class="field">
                    <label for="ta-phone">Số điện thoại</label>
                    <PhoneInput id="ta-phone" v-model="form.customer_phone" :invalid="!!errorOf('customer_phone')" @update:modelValue="clear('customer_phone')" />
                    <small v-if="errorOf('customer_phone')" class="field-error" role="alert">{{ errorOf('customer_phone') }}</small>
                </div>
            </div>
            <div class="field">
                <FieldLabel for="ta-address">Địa chỉ
                    <template #help>Ghi đủ số nhà, đường, phường xã để người làm bấm Chỉ đường là mở đúng bản đồ.</template>
                </FieldLabel>
                <InputText id="ta-address" v-model="form.address" maxlength="255" autocomplete="off" fluid :invalid="!!errorOf('address')" />
                <small v-if="errorOf('address')" class="field-error" role="alert">{{ errorOf('address') }}</small>
            </div>

            <fieldset v-if="saleItems.length" class="field ta-fieldset">
                <legend>Hàng cần làm</legend>
                <label v-for="i in saleItems" :key="i.line_id" class="ta-item">
                    <Checkbox v-model="form.line_ids" :value="i.line_id" />
                    <span>{{ itemText(i) }}</span>
                </label>
            </fieldset>

            <div class="field">
                <label for="ta-note">Ghi chú cho người làm</label>
                <Textarea id="ta-note" v-model="form.note" rows="2" autoResize maxlength="1000" fluid :invalid="!!errorOf('note')" />
                <small v-if="errorOf('note')" class="field-error" role="alert">{{ errorOf('note') }}</small>
            </div>

            <p v-if="otherError" class="field-error" role="alert">{{ otherError }}</p>
            <div class="dialog-actions">
                <Button type="button" label="Đóng" severity="secondary" outlined @click="visible = false" />
                <Button type="submit" :label="task ? 'Lưu thay đổi' : 'Giao việc'" icon="pi pi-check" :loading="saving" />
            </div>
        </form>
    </AppDialog>
</template>

<style>
.ta-state { display: flex; flex-direction: column; align-items: flex-start; gap: var(--app-gap-sm); }
p.ta-state { display: block; padding: var(--app-gap-md) 0; }
.ta-warn { margin: 0 0 var(--app-gap-md); padding: var(--app-gap-sm); border-radius: 12px; background: #fef3c7; color: #92400e; font-size: 0.9rem; }
.ta-chips { display: flex; flex-wrap: wrap; gap: var(--app-gap-xs); }
.ta-chips .app-chip { min-height: 2.75rem; border-color: var(--app-line); }
.ta-fieldset { min-width: 0; padding: 0; border: 0; }
.ta-fieldset > legend { padding: 0; margin-bottom: var(--app-gap-xs); font-size: 0.88rem; font-weight: 500; }
.ta-fieldset > legend small { margin-left: var(--app-gap-xs); color: var(--app-muted); font-weight: 400; }
.ta-staff { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 12.5rem), 1fr)); gap: var(--app-gap-xs); }
.ta-staff.is-long { max-height: 21rem; overflow-y: auto; }
.ta-person { display: flex; align-items: center; gap: var(--app-gap-btn); min-height: 3.25rem; padding: var(--app-gap-xs) var(--app-gap-sm); border: 1px solid var(--app-line); border-radius: 12px; background: #fff; color: var(--app-text); font: inherit; text-align: left; cursor: pointer; }
.ta-person:hover { border-color: var(--app-primary); }
.ta-person.is-on { border-color: var(--app-primary); background: var(--app-primary-soft); }
.ta-person:focus-visible { outline: 2px solid var(--app-primary); outline-offset: -2px; }
.ta-person > :is(.pi, .app-avatar, .app-avatar-img) { flex: none; }
.ta-person > .pi { margin-left: auto; color: var(--app-muted); font-size: 1.15rem; }
.ta-person.is-on > .pi { color: var(--app-primary); }
.ta-person-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.3; overflow-wrap: anywhere; }
.ta-person-text strong { font-size: 0.95rem; font-weight: 600; }
.ta-person-text small { color: var(--app-muted); font-size: 0.8rem; }
.ta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: 0 var(--app-gap-md); }
.ta-opt { display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.ta-opt small { color: var(--app-muted); }
.field .ta-item { display: flex; align-items: center; gap: var(--app-gap-btn); min-height: 2.75rem; font-size: 0.95rem; font-weight: 400; cursor: pointer; overflow-wrap: anywhere; }
</style>
