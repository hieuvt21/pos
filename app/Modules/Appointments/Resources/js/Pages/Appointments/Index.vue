<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import DatePicker from 'primevue/datepicker';
import InputText from 'primevue/inputtext';
import MultiSelect from 'primevue/multiselect';
import SelectButton from 'primevue/selectbutton';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import DateAfterPicker from '@/Components/DateAfterPicker.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useFeatures } from '@/composables/useFeatures';
import { usePermission } from '@/composables/usePermission';
import { daysBetween, formatYmd, longDate, parseYmd, toYmd } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { daysAfter, daysLeftLabel, durationLabel } from '@/utils/validity';
import { xsrfFetch } from '@/utils/xsrfFetch';
import './appointments.css';

/**
 * Lịch hẹn: mặc định xem lịch hôm nay; lịch tháng bên cạnh có chấm ở ngày có lịch.
 * Đặt lịch = chọn khách + chọn dịch vụ (dịch vụ lẻ, hoặc bấm chọn nhanh dịch vụ còn buổi trong combo / liệu trình của khách)
 * + chọn ngày trên lịch hoặc "sau N ngày". Không có nhân viên, không có thời lượng.
 */
const props = defineProps({
    date: { type: String, required: true }, // ngày đang xem 'YYYY-MM-DD'
    today: { type: String, required: true },
    appointments: { type: Array, default: () => [] },
    monthCounts: { type: Object, default: () => ({}) }, // { 'YYYY-MM-DD': số lịch } của tháng đang xem
    services: { type: Array, default: () => [] }, // dịch vụ đang bán [{ id, code, name, category }]
    maxDaysAhead: { type: Number, default: 730 },
});

const { can } = usePermission();
const { on } = useFeatures(); // tắt Combo & liệu trình thì không có phần chọn nhanh từ gói
const confirm = useConfirm();
const canManage = computed(() => can('appointments.manage'));
const canNewCustomer = computed(() => can('customers.create') && canManage.value);
const canOpenPackages = computed(() => can('customer_packages.view') && route().has('customer_packages.index'));

const two = (n) => String(n).padStart(2, '0');
const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }) : '');

async function getJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
}
async function postJson(url, body) {
    const res = await xsrfFetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const err = new Error(String(res.status));
        err.status = res.status;
        err.data = data;
        throw err;
    }
    return data;
}

/* ---------- Ngày đang xem ---------- */
const isToday = computed(() => props.date === props.today);
// Hôm nay / Ngày mai / Hôm qua làm tiêu đề, ngày đầy đủ ở dòng dưới; ngày khác thì ngày đầy đủ làm tiêu đề, "sau N ngày" ở dòng dưới
const dayLong = computed(() => longDate(props.date));
const dayDiff = computed(() => daysBetween(props.today, props.date));
const dayTitle = computed(() => ({ 0: 'Hôm nay', 1: 'Ngày mai', '-1': 'Hôm qua' })[dayDiff.value] ?? dayLong.value);
const daySub = computed(() => {
    const d = dayDiff.value;
    if (Math.abs(d) <= 1) return dayLong.value;
    return d > 0 ? `Sau ${d} ngày nữa` : `${-d} ngày trước`;
});

function goTo(ymd) {
    if (!ymd) return;
    calOpen.value = false;
    router.get(route('appointments.index'), ymd === props.today ? {} : { date: ymd }, { preserveState: true, preserveScroll: true });
}
const shiftDay = (n) => {
    const d = parseYmd(props.date);
    d.setDate(d.getDate() + n);
    goTo(toYmd(d));
};

/* ---------- Lịch tháng: chấm ở ngày có lịch ---------- */
const calOpen = ref(false); // máy tính bảng / điện thoại: lịch tháng ẩn, bấm "Chọn ngày" để mở
const counts = reactive({});
const loadedMonths = new Set();
const monthKey = (ymd) => ymd.slice(0, 7);

function applyMonth(key, data) {
    for (const k of Object.keys(counts)) if (k.startsWith(key)) delete counts[k];
    Object.assign(counts, data ?? {});
    loadedMonths.add(key);
}
watch(
    () => props.monthCounts,
    (v) => {
        // dữ liệu mới từ server: tháng khác có thể đã cũ, tải lại khi xem tới
        loadedMonths.clear();
        applyMonth(monthKey(props.date), v);
    },
    { immediate: true },
);
async function onMonthChange(e) {
    const key = `${e.year}-${two(e.month)}`;
    if (loadedMonths.has(key)) return;
    try {
        applyMonth(key, await getJson(route('appointments.month', { month: key })));
    } catch {
        // không tải được thì thôi, chỉ thiếu chấm đánh dấu
    }
}
const cellKey = (d) => `${d.year}-${two(d.month + 1)}-${two(d.day)}`;
const calValue = computed(() => parseYmd(props.date));

/* ---------- Danh sách ---------- */
const STATUS_ORDER = ['booked', 'missed', 'arrived', 'cancelled'];
const STATUS_LABELS = { booked: 'Chờ đến', missed: 'Lỡ hẹn', arrived: 'Đã đến', cancelled: 'Đã hủy' };
const STATUS_SEVERITY = { booked: 'warn', missed: 'danger', arrived: 'success', cancelled: 'secondary' };

const filter = ref('all');
const statusCounts = computed(() => props.appointments.reduce((m, a) => ((m[a.status] = (m[a.status] ?? 0) + 1), m), {}));
const activeCount = computed(() => props.appointments.filter((a) => a.status !== 'cancelled').length);
const filterOptions = computed(() => [
    { value: 'all', label: `Tất cả (${props.appointments.length})` },
    ...STATUS_ORDER.filter((s) => statusCounts.value[s]).map((s) => ({ value: s, label: `${STATUS_LABELS[s]} (${statusCounts.value[s]})` })),
]);
watch(filterOptions, (opts) => {
    if (!opts.some((o) => o.value === filter.value)) filter.value = 'all';
});
watch(
    () => props.date,
    () => {
        filter.value = 'all';
        calOpen.value = false;
    },
);
// Lịch đã hủy xếp cuối
const shown = computed(() => {
    const rows = filter.value === 'all' ? props.appointments : props.appointments.filter((a) => a.status === filter.value);
    return [...rows].sort((a, b) => (a.status === 'cancelled') - (b.status === 'cancelled'));
});
const emptyText = computed(() =>
    isToday.value ? 'Hôm nay chưa có lịch hẹn nào.' : `Không có lịch hẹn nào ngày ${formatYmd(props.date)}.`,
);
const hasPackageItems = (a) => a.items.some((i) => i.customer_package_id);

/* ---------- Đổi trạng thái ---------- */
const arrive = (a) => router.post(route('appointments.arrive', a.id), {}, { preserveScroll: true, preserveState: true });
function reopen(a) {
    confirm.require({
        header: 'Mở lại lịch hẹn',
        message: `Đưa lịch của ${a.customer?.name ?? 'khách'} về trạng thái "Chờ đến"?`,
        icon: 'pi pi-replay',
        acceptLabel: 'Mở lại',
        rejectLabel: 'Không',
        rejectProps: { severity: 'secondary', outlined: true },
        accept: () => router.post(route('appointments.reopen', a.id), {}, { preserveScroll: true, preserveState: true }),
    });
}
const cancelDlg = ref(false);
const cancelTarget = ref(null);
const cancelForm = useForm({ reason: '' });
function openCancel(a) {
    cancelTarget.value = a;
    cancelForm.reset();
    cancelForm.clearErrors();
    cancelDlg.value = true;
}
function submitCancel() {
    cancelForm.post(route('appointments.cancel', cancelTarget.value.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => (cancelDlg.value = false),
    });
}
const openPackages = (a) => router.get(route('customer_packages.index'), { customer: a.customer_id });

/* ---------- Đặt / sửa lịch ---------- */
const formDlg = ref(false);
const formKey = ref(0); // mở lại hộp thoại thì làm mới ô chọn ngày
const editing = ref(null);
const form = useForm({ date: null, time: '', note: '' });
const customer = ref(null); // { id, code, name, phone }
const custQuery = ref('');
const suggestions = ref([]);
const opts = reactive({ packages: [], upcoming: [], loading: false });
const picked = ref([]); // dịch vụ lấy từ gói: [{ service_id, customer_package_id, service_name, package_name }]
const looseIds = ref([]); // dịch vụ lẻ (id)
const extraServices = ref([]); // dịch vụ đã ngừng bán nhưng có sẵn trong lịch đang sửa

const serviceOptions = computed(() => [
    ...props.services.map((s) => ({ value: s.id, label: s.name, sub: s.category })),
    ...extraServices.value,
]);
const formError = (key) => form.errors[key] ?? Object.entries(form.errors).find(([k]) => k.startsWith(`${key}.`))?.[1] ?? null;

let searchSeq = 0;
async function searchCustomers(e) {
    const seq = ++searchSeq;
    const term = (e.query ?? '').trim();
    if (!term) {
        suggestions.value = [];
        return;
    }
    try {
        const rows = await getJson(route('appointments.customers', { q: term }));
        if (seq === searchSeq) suggestions.value = rows;
    } catch {
        if (seq === searchSeq) suggestions.value = [];
    }
}

let optSeq = 0;
async function loadOptions(customerId, exceptId = null) {
    const seq = ++optSeq;
    opts.packages = [];
    opts.upcoming = [];
    opts.loading = true;
    try {
        const data = await getJson(route('appointments.customer_options', { customer: customerId, ...(exceptId ? { except: exceptId } : {}) }));
        if (seq !== optSeq) return;
        opts.packages = data.packages ?? [];
        opts.upcoming = data.upcoming ?? [];
    } catch {
        // không tải được: vẫn đặt được dịch vụ lẻ
    } finally {
        if (seq === optSeq) opts.loading = false;
    }
}

function setCustomer(c) {
    customer.value = c;
    form.clearErrors('customer_id');
    picked.value = [];
    newCust.open = false;
    loadOptions(c.id, editing.value?.id ?? null);
}
const onPickCustomer = (e) => setCustomer(e.value);
function changeCustomer() {
    customer.value = null;
    custQuery.value = '';
    picked.value = [];
    opts.packages = [];
    opts.upcoming = [];
    nextTick(() => document.getElementById('lh-customer')?.focus());
}

function resetForm() {
    form.reset();
    form.clearErrors();
    customer.value = null;
    custQuery.value = '';
    suggestions.value = [];
    opts.packages = [];
    opts.upcoming = [];
    picked.value = [];
    looseIds.value = [];
    extraServices.value = [];
    newCust.open = false;
    formKey.value++;
}
function openCreate() {
    editing.value = null;
    resetForm();
    form.date = props.date >= props.today ? props.date : props.today;
    formDlg.value = true;
}
function openEdit(a) {
    editing.value = a;
    resetForm();
    form.date = a.date;
    form.time = a.time ?? '';
    form.note = a.note ?? '';
    picked.value = a.items
        .filter((i) => i.customer_package_id)
        .map((i) => ({ service_id: i.service_id, customer_package_id: i.customer_package_id, service_name: i.service_name, package_name: i.package_name }));
    const loose = a.items.filter((i) => !i.customer_package_id && i.service_id);
    looseIds.value = loose.map((i) => i.service_id);
    extraServices.value = loose
        .filter((i) => !props.services.some((s) => s.id === i.service_id))
        .map((i) => ({ value: i.service_id, label: `${i.service_name} (ngừng bán)`, sub: null }));
    if (a.customer) {
        customer.value = a.customer;
        loadOptions(a.customer.id, a.id);
    }
    formDlg.value = true;
}

const isPicked = (pkgId, svcId) => picked.value.some((p) => p.customer_package_id === pkgId && p.service_id === svcId);
function togglePick(pkg, item) {
    if (isPicked(pkg.id, item.service_id)) {
        picked.value = picked.value.filter((p) => !(p.customer_package_id === pkg.id && p.service_id === item.service_id));
    } else {
        picked.value = [...picked.value, { service_id: item.service_id, customer_package_id: pkg.id, service_name: item.service_name, package_name: pkg.name }];
    }
    // Lỗi ngày từ server (vd. gói hết hạn trước ngày hẹn) có thể không còn đúng khi đổi dịch vụ
    form.clearErrors('items', 'date');
}
// Đổi ngày thì bỏ lỗi ngày cũ của server; lỗi hạn gói (nếu còn) vẫn hiện ngay nhờ pkgExpiryProblem
watch(
    () => form.date,
    () => form.clearErrors('date'),
);
// Dịch vụ đã chọn từ gói nhưng gói không còn trong danh sách (đã hết buổi, hết hạn): hiện để bỏ chọn
const stalePicked = computed(() =>
    opts.loading ? [] : picked.value.filter((p) => !opts.packages.some((pk) => pk.id === p.customer_package_id && pk.items.some((i) => i.service_id === p.service_id))),
);
const removePicked = (p) => (picked.value = picked.value.filter((x) => x !== p));
const itemLeft = (i) => (i.unlimited ? 'không giới hạn' : `còn ${i.remaining} buổi`);
// Gói đã chọn hết hạn trước ngày hẹn: báo ngay (server cũng chặn khi lưu)
const pkgExpiryProblem = computed(() => {
    if (!form.date) return '';
    const pk = opts.packages.find((x) => x.expires_on && x.expires_on < form.date && picked.value.some((p) => p.customer_package_id === x.id));
    return pk ? `Gói "${pk.name}" hết hạn ngày ${formatYmd(pk.expires_on)}: chọn ngày hẹn từ ngày này trở về trước.` : '';
});

// Gợi ý "sau N ngày": thời gian nhắc lại của gói đã chọn (nếu có, "1 tháng" đổi ra số ngày từ hôm nay) rồi 7 / 14 / 30
const datePresets = computed(() => {
    const fromPkg = opts.packages
        .filter((pk) => pk.remind && picked.value.some((p) => p.customer_package_id === pk.id))
        .map((pk) => ({ days: daysAfter(props.today, pk.remind), label: `${durationLabel(pk.remind)} (theo gói)` }))
        .filter((p, i, all) => all.findIndex((x) => x.days === p.days) === i);
    return [...fromPkg, ...[7, 14, 30].filter((n) => !fromPkg.some((p) => p.days === n)).map((n) => ({ days: n }))];
});

const itemCount = computed(() => picked.value.length + looseIds.value.length);
const itemSummary = computed(() => {
    const p = picked.value.length;
    const l = looseIds.value.length;
    if (!p) return `Đã chọn ${l} dịch vụ.`;
    if (!l) return `Đã chọn ${p} dịch vụ từ gói.`;
    return `Đã chọn ${p + l} dịch vụ (${p} từ gói, ${l} lẻ).`;
});
function submit() {
    const items = [
        ...picked.value.map((p) => ({ service_id: p.service_id, customer_package_id: p.customer_package_id })),
        ...looseIds.value.map((id) => ({ service_id: id, customer_package_id: null })),
    ];
    const extra = editing.value ? {} : { source: 'staff', redirect: 'index' };
    form.transform((d) => ({ customer_id: customer.value?.id ?? null, date: d.date, time: d.time || null, note: d.note, items, ...extra }));
    const options = { preserveScroll: true, preserveState: true, onSuccess: () => (formDlg.value = false) };
    if (editing.value) form.put(route('appointments.update', editing.value.id), options);
    else form.post(route('appointments.store'), options);
}

/* ---------- Thêm nhanh khách ---------- */
const newCust = reactive({ open: false, name: '', phone: '', errors: {}, saving: false });
function openNewCustomer() {
    const q = typeof custQuery.value === 'string' ? custQuery.value.trim() : '';
    const digits = q.replace(/\D/g, '');
    newCust.name = digits && digits.length === q.replace(/[\s.\-]/g, '').length ? '' : q;
    newCust.phone = digits.length === 10 ? digits : '';
    newCust.errors = {};
    newCust.open = true;
    nextTick(() => document.getElementById('lh-new-name')?.focus());
}
async function saveNewCustomer() {
    if (newCust.saving) return;
    newCust.saving = true;
    newCust.errors = {};
    try {
        const c = await postJson(route('appointments.customers.store'), { name: newCust.name, phone: newCust.phone });
        setCustomer(c);
    } catch (e) {
        if (e.status === 422 && e.data?.errors) {
            newCust.errors = Object.fromEntries(Object.entries(e.data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));
        } else {
            newCust.errors = { name: 'Không lưu được khách. Vui lòng thử lại.' };
        }
    } finally {
        newCust.saving = false;
    }
}
</script>

<template>
    <Head title="Lịch hẹn" />

    <AppLayout title="Lịch hẹn">
        <div class="lh-wrap">
            <!-- Thanh ngày -->
            <section class="app-panel lh-bar">
                <div class="lh-nav">
                    <Button icon="pi pi-chevron-left" text rounded severity="secondary" aria-label="Ngày trước" @click="shiftDay(-1)" />
                    <div class="lh-day" aria-live="polite">
                        <strong>{{ dayTitle }}</strong>
                        <span class="lh-sub">{{ daySub }}</span>
                    </div>
                    <Button icon="pi pi-chevron-right" text rounded severity="secondary" aria-label="Ngày sau" @click="shiftDay(1)" />
                </div>
                <div class="lh-bar-actions">
                    <Button v-if="!isToday" label="Hôm nay" icon="pi pi-home" severity="secondary" outlined @click="goTo(today)" />
                    <Button
                        class="lh-cal-toggle"
                        label="Chọn ngày"
                        icon="pi pi-calendar"
                        severity="secondary"
                        outlined
                        :aria-expanded="calOpen"
                        aria-controls="lh-cal"
                        @click="calOpen = !calOpen"
                    />
                    <Button v-if="canManage" label="Đặt lịch" icon="pi pi-plus" @click="openCreate" />
                </div>
            </section>

            <div class="lh-body">
                <!-- Lịch tháng -->
                <aside id="lh-cal" class="app-panel lh-cal" :class="{ 'is-open': calOpen }" aria-label="Lịch tháng">
                    <DatePicker
                        :modelValue="calValue"
                        inline
                        class="lh-calendar"
                        @update:modelValue="(d) => d && goTo(toYmd(d))"
                        @month-change="onMonthChange"
                        @year-change="onMonthChange"
                    >
                        <template #date="{ date: d }">
                            <span class="lh-cal-day" :title="counts[cellKey(d)] ? `${counts[cellKey(d)]} lịch hẹn` : undefined">
                                {{ d.day }}
                                <i v-if="counts[cellKey(d)]" class="lh-dot" aria-hidden="true" />
                            </span>
                        </template>
                    </DatePicker>
                    <p class="lh-legend"><i class="lh-dot lh-dot-static" aria-hidden="true" /> Ngày có lịch hẹn</p>
                </aside>

                <!-- Danh sách lịch trong ngày -->
                <section class="lh-list" aria-labelledby="lh-list-title">
                    <h2 id="lh-list-title" class="lh-visually-hidden">Lịch hẹn {{ dayLong }}</h2>

                    <div v-if="appointments.length" class="lh-summary">
                        <SelectButton v-model="filter" :options="filterOptions" optionLabel="label" optionValue="value" :allowEmpty="false" class="lh-filter" aria-label="Lọc theo trạng thái" />
                        <span class="lh-sub">{{ activeCount }} lịch (không tính lịch đã hủy)</span>
                    </div>

                    <div v-if="!appointments.length" class="app-panel lh-empty">
                        <i class="pi pi-calendar" aria-hidden="true" />
                        <p>{{ emptyText }}</p>
                        <Button v-if="canManage" label="Đặt lịch" icon="pi pi-plus" @click="openCreate" />
                    </div>

                    <article v-for="a in shown" :key="a.id" class="app-panel lh-item" :class="`lh-st-${a.status}`">
                        <div class="lh-time">
                            <strong>{{ a.time ?? '--:--' }}</strong>
                            <small v-if="!a.time">Chưa hẹn giờ</small>
                        </div>

                        <div class="lh-main">
                            <div class="lh-head">
                                <h3 class="lh-name">{{ a.customer?.name ?? 'Khách đã xóa' }}</h3>
                                <Tag :value="a.status_label" :severity="STATUS_SEVERITY[a.status]" />
                            </div>
                            <p class="lh-sub lh-contact">
                                <a v-if="a.customer?.phone" :href="`tel:${a.customer.phone}`" class="lh-phone" :aria-label="`Gọi ${formatPhone(a.customer.phone)}`">
                                    <i class="pi pi-phone" aria-hidden="true" /> {{ formatPhone(a.customer.phone) }}
                                </a>
                                <span v-if="a.customer?.code">{{ a.customer.code }}</span>
                                <span>{{ a.code }}</span>
                            </p>
                            <ul class="lh-svcs">
                                <li v-for="(i, idx) in a.items" :key="idx">
                                    <span>{{ i.service_name }}</span>
                                    <small v-if="i.package_name" class="lh-pkg"><i class="pi pi-ticket" aria-hidden="true" /> {{ i.package_name }}</small>
                                </li>
                            </ul>
                            <p v-if="a.note" class="lh-note"><i class="pi pi-comment" aria-hidden="true" /> {{ a.note }}</p>
                            <p class="lh-meta">
                                <span v-if="a.source === 'package_use'"><i class="pi pi-bell" aria-hidden="true" /> Nhắc sau khi dùng gói</span>
                                <span v-if="a.source === 'portal'"><i class="pi pi-user" aria-hidden="true" /> Khách yêu cầu</span>
                                <span v-if="a.status === 'arrived'">Đã đến lúc {{ timeOf(a.arrived_at) }}<template v-if="a.arrived_by_name"> · {{ a.arrived_by_name }} ghi nhận</template></span>
                                <span v-if="a.status === 'cancelled'">Lý do hủy: {{ a.cancel_reason }}</span>
                                <span v-if="a.created_by_name">{{ a.source === 'portal' ? 'Duyệt bởi' : 'Đặt bởi' }} {{ a.created_by_name }}</span>
                            </p>
                        </div>

                        <div v-if="canManage || (canOpenPackages && hasPackageItems(a))" class="lh-actions">
                            <template v-if="canManage && a.editable">
                                <Button v-if="a.date <= today" label="Đã đến" icon="pi pi-check" :aria-label="`Khách ${a.customer?.name ?? ''} đã đến`" @click="arrive(a)" />
                                <Button label="Sửa" icon="pi pi-pencil" severity="secondary" outlined @click="openEdit(a)" />
                                <Button label="Hủy lịch" icon="pi pi-times" severity="danger" text @click="openCancel(a)" />
                            </template>
                            <Button v-else-if="canManage" label="Mở lại" icon="pi pi-replay" severity="secondary" text @click="reopen(a)" />
                            <Button v-if="canOpenPackages && hasPackageItems(a)" label="Gói của khách" icon="pi pi-ticket" severity="secondary" text @click="openPackages(a)" />
                        </div>
                    </article>
                </section>
            </div>
        </div>

        <!-- Đặt / sửa lịch -->
        <AppDialog v-model:visible="formDlg" :header="editing ? `Sửa lịch hẹn ${editing.code}` : 'Đặt lịch hẹn'" :style="{ width: '38rem' }" :breakpoints="{ '640px': '96vw' }">
            <form novalidate @submit.prevent="submit">
                <!-- Khách -->
                <div class="field">
                    <template v-if="customer">
                        <span class="lh-flabel">Khách hàng <span class="app-req" aria-hidden="true">*</span></span>
                        <div class="lh-cust">
                            <div class="lh-cust-text">
                                <strong>{{ customer.name }}</strong>
                                <span class="lh-sub lh-cust-meta"><span>{{ customer.code }}</span><span v-if="customer.phone">{{ formatPhone(customer.phone) }}</span></span>
                            </div>
                            <Button label="Đổi khách" icon="pi pi-sync" severity="secondary" text size="small" @click="changeCustomer" />
                        </div>
                    </template>
                    <template v-else>
                        <label for="lh-customer">Khách hàng <span class="app-req" aria-hidden="true">*</span></label>
                        <div class="lh-cust-search">
                            <AutoComplete
                                v-model="custQuery"
                                inputId="lh-customer"
                                :suggestions="suggestions"
                                optionLabel="name"
                                placeholder="Gõ tên, 4 số cuối SĐT hoặc mã khách"
                                :minLength="1"
                                :delay="250"
                                fluid
                                autocomplete="off"
                                aria-required="true"
                                :invalid="!!form.errors.customer_id"
                                @complete="searchCustomers"
                                @item-select="onPickCustomer"
                            >
                                <template #option="{ option }">
                                    <div class="lh-opt">
                                        <strong>{{ option.name }}</strong>
                                        <span class="lh-sub">{{ option.code }}<template v-if="option.phone"> · {{ formatPhone(option.phone) }}</template></span>
                                    </div>
                                </template>
                                <template #empty>Không tìm thấy khách phù hợp.</template>
                            </AutoComplete>
                            <Button v-if="canNewCustomer && !newCust.open" label="Khách mới" icon="pi pi-user-plus" severity="secondary" outlined @click="openNewCustomer" />
                        </div>
                        <small v-if="form.errors.customer_id" class="field-error">{{ form.errors.customer_id }}</small>

                        <!-- Thêm nhanh khách -->
                        <div v-if="newCust.open" class="lh-newcust" role="group" aria-label="Thêm khách mới">
                            <div class="lh-newcust-grid">
                                <div class="field">
                                    <label for="lh-new-name">Họ tên <span class="app-req" aria-hidden="true">*</span></label>
                                    <InputText id="lh-new-name" v-model="newCust.name" data-cap="words" maxlength="255" autocomplete="off" fluid aria-required="true" :invalid="!!newCust.errors.name" @keydown.enter.prevent="saveNewCustomer" />
                                    <small v-if="newCust.errors.name" class="field-error">{{ newCust.errors.name }}</small>
                                </div>
                                <div class="field">
                                    <label for="lh-new-phone">Số điện thoại <span class="app-req" aria-hidden="true">*</span></label>
                                    <PhoneInput id="lh-new-phone" v-model="newCust.phone" aria-required="true" :invalid="!!newCust.errors.phone" @keydown.enter.prevent="saveNewCustomer" />
                                    <small v-if="newCust.errors.phone" class="field-error">{{ newCust.errors.phone }}</small>
                                </div>
                            </div>
                            <div class="lh-newcust-actions">
                                <Button label="Bỏ qua" severity="secondary" text size="small" @click="newCust.open = false" />
                                <Button label="Lưu khách" icon="pi pi-check" size="small" :loading="newCust.saving" @click="saveNewCustomer" />
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Khách đã có lịch sắp tới -->
                <div v-if="opts.upcoming.length" class="lh-upcoming" role="status">
                    <i class="pi pi-info-circle" aria-hidden="true" />
                    <div>
                        <strong>Khách đã có lịch:</strong>
                        <ul>
                            <li v-for="u in opts.upcoming" :key="u.id">{{ longDate(u.date) }}<template v-if="u.time"> lúc {{ u.time }}</template> · {{ u.services }}</li>
                        </ul>
                    </div>
                </div>

                <!-- Dịch vụ -->
                <fieldset class="field lh-fieldset">
                    <legend class="lh-flabel">Dịch vụ <span class="app-req" aria-hidden="true">*</span></legend>

                    <p v-if="customer && opts.loading && on('packages')" class="lh-sub">Đang tải gói của khách...</p>
                    <div v-if="opts.packages.length || stalePicked.length" class="lh-pkgs">
                        <p class="lh-pkgs-title"><i class="pi pi-ticket" aria-hidden="true" /> {{ on('packages') ? 'Chọn nhanh từ gói của khách' : 'Đã chọn từ gói của khách' }}</p>
                        <div v-for="pk in opts.packages" :key="pk.id" class="lh-pkg-group">
                            <span class="lh-pkg-name">{{ pk.type === 'combo' ? 'Combo' : 'Liệu trình' }} · {{ pk.name }}<template v-if="pk.days_left !== null"> · {{ daysLeftLabel(pk.days_left) }}</template></span>
                            <div class="lh-chips">
                                <button
                                    v-for="i in pk.items"
                                    :key="i.service_id"
                                    type="button"
                                    class="lh-chip"
                                    :aria-pressed="isPicked(pk.id, i.service_id)"
                                    @click="togglePick(pk, i)"
                                >
                                    <i :class="isPicked(pk.id, i.service_id) ? 'pi pi-check-circle' : 'pi pi-circle'" aria-hidden="true" />
                                    {{ i.service_name }} <small>({{ itemLeft(i) }})</small>
                                </button>
                            </div>
                        </div>
                        <div v-if="stalePicked.length" class="lh-chips">
                            <button v-for="(p, idx) in stalePicked" :key="`s${idx}`" type="button" class="lh-chip lh-chip-stale" aria-pressed="true" :aria-label="`Bỏ ${p.service_name} của gói ${p.package_name}`" @click="removePicked(p)">
                                <i class="pi pi-times" aria-hidden="true" /> {{ p.service_name }} <small>({{ p.package_name }}<template v-if="on('packages')">, gói không còn dùng được</template>)</small>
                            </button>
                        </div>
                    </div>

                    <label for="lh-services" :class="opts.packages.length || stalePicked.length ? 'lh-sublabel' : 'lh-visually-hidden'">{{ opts.packages.length || stalePicked.length ? 'Hoặc dịch vụ lẻ' : 'Dịch vụ' }}</label>
                    <MultiSelect
                        v-model="looseIds"
                        inputId="lh-services"
                        :options="serviceOptions"
                        optionLabel="label"
                        optionValue="value"
                        display="chip"
                        filter
                        filterPlaceholder="Tìm dịch vụ"
                        placeholder="Chọn dịch vụ"
                        :maxSelectedLabels="20"
                        fluid
                        :invalid="!!formError('items')"
                        @change="form.clearErrors('items')"
                    >
                        <template #option="{ option }">
                            <div class="lh-opt">
                                <span>{{ option.label }}</span>
                                <small v-if="option.sub" class="lh-sub">{{ option.sub }}</small>
                            </div>
                        </template>
                    </MultiSelect>
                    <small v-if="formError('items')" class="field-error">{{ formError('items') }}</small>
                    <small v-else-if="itemCount" class="lh-sub" aria-live="polite">{{ itemSummary }}</small>
                </fieldset>

                <!-- Ngày giờ -->
                <div class="field">
                    <DateAfterPicker
                        :key="formKey"
                        v-model="form.date"
                        :today="today"
                        :maxDays="maxDaysAhead"
                        :presets="datePresets"
                        idPrefix="lh-when"
                        label="Ngày hẹn"
                        required
                        :invalid="!!form.errors.date || !!pkgExpiryProblem"
                    />
                    <small v-if="form.errors.date" class="field-error">{{ form.errors.date }}</small>
                    <small v-else-if="pkgExpiryProblem" class="field-error" role="alert">{{ pkgExpiryProblem }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="lh-time">Giờ hẹn
                        <template #help>Để trống nếu khách chưa hẹn giờ cụ thể; lịch sẽ xếp cuối danh sách trong ngày.</template>
                    </FieldLabel>
                    <div class="lh-time-row">
                        <TimeSelect v-model="form.time" inputId="lh-time" :invalid="!!form.errors.time" />
                    </div>
                    <small v-if="form.errors.time" class="field-error">{{ form.errors.time }}</small>
                </div>

                <div class="field">
                    <label for="lh-note">Ghi chú</label>
                    <Textarea id="lh-note" v-model="form.note" rows="2" autoResize maxlength="500" fluid :invalid="!!form.errors.note" />
                    <small v-if="form.errors.note" class="field-error">{{ form.errors.note }}</small>
                </div>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined @click="formDlg = false" />
                    <Button type="submit" :label="editing ? 'Lưu thay đổi' : 'Đặt lịch'" icon="pi pi-check" :loading="form.processing" :disabled="!customer || !itemCount || !form.date" />
                </div>
            </form>
        </AppDialog>

        <!-- Hủy lịch -->
        <AppDialog v-model:visible="cancelDlg" header="Hủy lịch hẹn" :style="{ width: '28rem' }" :breakpoints="{ '640px': '96vw' }">
            <form v-if="cancelTarget" novalidate @submit.prevent="submitCancel">
                <p class="lh-confirm">
                    Hủy lịch của <strong>{{ cancelTarget.customer?.name ?? 'khách' }}</strong> ngày {{ formatYmd(cancelTarget.date) }}<template v-if="cancelTarget.time"> lúc {{ cancelTarget.time }}</template>.
                </p>
                <div class="field">
                    <label for="lh-cancel-reason">Lý do hủy <span class="app-req" aria-hidden="true">*</span></label>
                    <Textarea id="lh-cancel-reason" v-model="cancelForm.reason" rows="2" autoResize maxlength="500" fluid aria-required="true" :invalid="!!cancelForm.errors.reason" />
                    <small v-if="cancelForm.errors.reason" class="field-error">{{ cancelForm.errors.reason }}</small>
                </div>
                <div class="dialog-actions">
                    <Button type="button" label="Đóng" severity="secondary" outlined @click="cancelDlg = false" />
                    <Button type="submit" label="Hủy lịch" severity="danger" icon="pi pi-times" :loading="cancelForm.processing" :disabled="!cancelForm.reason.trim()" />
                </div>
            </form>
        </AppDialog>
    </AppLayout>
</template>
