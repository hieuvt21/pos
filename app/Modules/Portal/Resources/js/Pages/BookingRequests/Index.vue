<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import MultiSelect from 'primevue/multiselect';
import SelectButton from 'primevue/selectbutton';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import DateInput from '@/Components/DateInput.vue';
import PackagePicker from '@/Components/PackagePicker.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { addDays, formatYmd, longDate, relativeDay } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import './requests.css';

/** Nhân viên duyệt yêu cầu đặt lịch khách gửi từ trang khách hàng: sửa ngày giờ, dịch vụ rồi Duyệt (vào Lịch hẹn) hoặc Từ chối. */
const props = defineProps({
    pending: { type: Array, default: () => [] },
    handled: { type: Array, default: () => [] },
    services: { type: Array, default: () => [] }, // dịch vụ đang bán
    today: { type: String, required: true },
    maxDaysAhead: { type: Number, default: 730 },
});

const tab = ref('pending');
const tabs = computed(() => [
    { value: 'pending', label: `Chờ duyệt (${props.pending.length})` },
    { value: 'handled', label: 'Đã xử lý' },
]);
const shown = computed(() => (tab.value === 'pending' ? props.pending : props.handled));
const SEVERITY = { pending: 'warn', approved: 'success', rejected: 'danger', cancelled: 'secondary' };

const when = (r) => `${longDate(r.date)}${r.time ? ` lúc ${r.time}` : ''}`;
const near = (r) => (['Hôm nay', 'Ngày mai'].includes(relativeDay(r.date, props.today)) ? relativeDay(r.date, props.today) : '');
const past = (r) => r.status === 'pending' && r.date < props.today;

/* ---------- Duyệt ---------- */
const approveOpen = ref(false);
const target = ref(null);
const picked = ref([]); // dịch vụ lấy từ gói
const looseIds = ref([]); // dịch vụ lẻ
const packages = ref([]);
const upcoming = ref([]);
const loading = ref(false);
const form = useForm({ date: null, time: '', note: '' });
const error = (key) => form.errors[key] ?? Object.entries(form.errors).find(([k]) => k.startsWith(`${key}.`))?.[1] ?? null;
const serviceOptions = computed(() => props.services.map((s) => ({ value: s.id, label: s.name, sub: s.category })));
const lateText = computed(() => {
    if (!form.date) return '';
    const pk = packages.value.find((x) => x.expires_on && x.expires_on < form.date && picked.value.some((p) => p.customer_package_id === x.id));
    return pk ? `Gói "${pk.name}" hết hạn ngày ${formatYmd(pk.expires_on)}: chọn ngày hẹn từ ngày này trở về trước.` : '';
});

async function openApprove(r) {
    target.value = r;
    form.clearErrors();
    form.date = r.date >= props.today ? r.date : null; // ngày khách xin đã qua thì phải chọn lại
    form.time = r.time ?? '';
    form.note = r.note ?? '';
    picked.value = r.items.filter((i) => i.customer_package_id && i.service_id).map((i) => ({ ...i }));
    looseIds.value = r.items.filter((i) => !i.customer_package_id && i.service_id).map((i) => i.service_id);
    packages.value = [];
    upcoming.value = [];
    loading.value = true;
    approveOpen.value = true;
    try {
        const res = await fetch(route('booking_requests.options', r.id), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        const data = res.ok ? await res.json() : {};
        if (target.value !== r) return;
        packages.value = data.packages ?? [];
        upcoming.value = data.upcoming ?? [];
    } catch {
        // không tải được gói: vẫn chọn được dịch vụ lẻ
    } finally {
        if (target.value === r) loading.value = false;
    }
}
function approve() {
    form.transform((d) => ({
        ...d,
        time: d.time || null,
        items: [
            ...picked.value.map((p) => ({ service_id: p.service_id, customer_package_id: p.customer_package_id })),
            ...looseIds.value.map((id) => ({ service_id: id, customer_package_id: null })),
        ],
    })).post(route('booking_requests.approve', target.value.id), { preserveScroll: true, preserveState: true, onSuccess: () => (approveOpen.value = false) });
}

/* ---------- Từ chối ---------- */
const rejectOpen = ref(false);
const rejectForm = useForm({ reason: '' });
function openReject(r) {
    target.value = r;
    rejectForm.reset();
    rejectForm.clearErrors();
    rejectOpen.value = true;
}
const reject = () => rejectForm.post(route('booking_requests.reject', target.value.id), { preserveScroll: true, preserveState: true, onSuccess: () => (rejectOpen.value = false) });
</script>

<template>
    <Head title="Yêu cầu đặt lịch" />

    <AppLayout title="Yêu cầu đặt lịch">
        <div class="br-wrap">
            <SelectButton v-model="tab" :options="tabs" optionLabel="label" optionValue="value" :allowEmpty="false" aria-label="Lọc yêu cầu" />

            <div v-if="!shown.length" class="app-panel br-empty">
                <i class="pi pi-inbox" aria-hidden="true" />
                {{ tab === 'pending' ? 'Không có yêu cầu nào chờ duyệt.' : 'Chưa xử lý yêu cầu nào.' }}
            </div>

            <div v-else class="br-list">
                <article v-for="r in shown" :key="r.id" class="app-panel br-item">
                    <header class="app-lcard-top">
                        <div class="user-cell app-lcard-who">
                            <UserAvatar :name="r.customer?.name ?? 'Khách'" :url="r.customer?.avatar_url" />
                            <div>
                                <h2 class="app-lcard-name">{{ r.customer?.name ?? 'Khách đã xóa' }}</h2>
                                <p class="app-lcard-sub"><a v-if="r.customer?.phone" :href="`tel:${r.customer.phone}`">{{ formatPhone(r.customer.phone) }}</a></p>
                            </div>
                        </div>
                        <Tag :value="r.status_label" :severity="SEVERITY[r.status]" />
                    </header>

                    <div>
                        <p class="br-when"><template v-if="near(r)">{{ near(r) }}, </template>{{ when(r) }}</p>
                        <p v-if="past(r)" class="br-sub br-late">Ngày khách xin đã qua, hãy chọn ngày khác khi duyệt.</p>
                        <p v-if="r.status === 'approved' && r.appointment && (r.appointment.date !== r.date || r.appointment.time !== r.time)" class="br-sub">Đã hẹn: {{ when(r.appointment) }}</p>
                    </div>
                    <ul v-if="r.items.length" class="br-svcs">
                        <li v-for="(i, idx) in r.items" :key="idx">{{ i.service_name }} <small v-if="i.package_name">({{ i.package_name }})</small></li>
                    </ul>
                    <p v-if="r.note" class="br-note">{{ r.note }}</p>
                    <p v-if="r.reject_reason" class="br-sub br-late">Lý do từ chối: {{ r.reject_reason }}</p>
                    <p class="br-sub">
                        Gửi lúc {{ r.created_at }}<template v-if="r.handled_at">, xử lý lúc {{ r.handled_at }}<template v-if="r.handled_by_name"> bởi {{ r.handled_by_name }}</template></template>
                    </p>

                    <div v-if="r.status === 'pending'" class="br-foot">
                        <Button label="Từ chối" icon="pi pi-times" severity="danger" outlined :aria-label="`Từ chối yêu cầu của ${r.customer?.name ?? 'khách'}`" @click="openReject(r)" />
                        <Button label="Duyệt" icon="pi pi-check" :aria-label="`Duyệt yêu cầu của ${r.customer?.name ?? 'khách'}`" @click="openApprove(r)" />
                    </div>
                </article>
            </div>
        </div>

        <AppDialog v-model:visible="approveOpen" header="Duyệt yêu cầu đặt lịch" :focusFirst="false" :style="{ width: '38rem' }" :breakpoints="{ '640px': '96vw' }">
            <form v-if="target" novalidate @submit.prevent="approve">
                <div class="br-ask">
                    <p><strong>{{ target.customer?.name ?? 'Khách' }}</strong> xin hẹn {{ when(target) }}</p>
                    <p v-if="target.note">{{ target.note }}</p>
                </div>
                <p v-if="error('booking') || error('customer_id')" class="br-warn" role="alert">{{ error('booking') || error('customer_id') }}</p>
                <p v-if="upcoming.length" class="br-warn" role="status">
                    Khách đã có lịch: <template v-for="(u, i) in upcoming" :key="u.id">{{ i ? '; ' : '' }}{{ when(u) }} ({{ u.services }})</template>
                </p>

                <div class="field">
                    <label for="br-services">Dịch vụ <span class="app-req" aria-hidden="true">*</span></label>
                    <p v-if="loading" class="br-sub">Đang tải gói của khách…</p>
                    <PackagePicker v-else v-model="picked" :packages="packages" @change="form.clearErrors('items', 'date')" />
                    <MultiSelect
                        v-model="looseIds"
                        inputId="br-services"
                        :options="serviceOptions"
                        optionLabel="label"
                        optionValue="value"
                        display="chip"
                        filter
                        filterPlaceholder="Tìm dịch vụ"
                        :placeholder="packages.length ? 'Thêm dịch vụ lẻ' : 'Chọn dịch vụ'"
                        :maxSelectedLabels="20"
                        fluid
                        class="br-loose"
                        :invalid="!!error('items')"
                        @change="form.clearErrors('items')"
                    />
                    <small v-if="error('items')" class="field-error" role="alert">{{ error('items') }}</small>
                </div>

                <div class="field">
                    <label for="br-date">Ngày hẹn <span class="app-req" aria-hidden="true">*</span></label>
                    <DateInput v-model="form.date" inputId="br-date" :min="today" :max="addDays(today, maxDaysAhead)" :invalid="!!(form.errors.date || lateText)" @update:modelValue="form.clearErrors('date')" />
                    <small v-if="lateText || form.errors.date" class="field-error" role="alert">{{ lateText || form.errors.date }}</small>
                </div>
                <div class="field">
                    <label for="br-time">Giờ hẹn</label>
                    <TimeSelect v-model="form.time" inputId="br-time" :invalid="!!form.errors.time" />
                    <small v-if="form.errors.time" class="field-error" role="alert">{{ form.errors.time }}</small>
                </div>
                <div class="field">
                    <label for="br-note">Ghi chú</label>
                    <Textarea id="br-note" v-model="form.note" rows="2" maxlength="500" autoResize fluid :invalid="!!form.errors.note" />
                    <small v-if="form.errors.note" class="field-error" role="alert">{{ form.errors.note }}</small>
                </div>

                <div class="dialog-actions">
                    <Button type="button" label="Đóng" severity="secondary" outlined @click="approveOpen = false" />
                    <Button type="submit" label="Duyệt, thêm vào Lịch hẹn" icon="pi pi-check" :loading="form.processing" :disabled="!!lateText || loading" />
                </div>
            </form>
        </AppDialog>

        <AppDialog v-model:visible="rejectOpen" header="Từ chối yêu cầu" :style="{ width: '28rem' }" :breakpoints="{ '640px': '96vw' }">
            <form novalidate @submit.prevent="reject">
                <p v-if="rejectForm.errors.booking" class="br-warn" role="alert">{{ rejectForm.errors.booking }}</p>
                <div class="field">
                    <label for="br-reason">Lý do (khách đọc được) <span class="app-req" aria-hidden="true">*</span></label>
                    <Textarea id="br-reason" v-model="rejectForm.reason" rows="3" maxlength="500" autoResize fluid :invalid="!!rejectForm.errors.reason" @update:modelValue="rejectForm.clearErrors('reason')" />
                    <small v-if="rejectForm.errors.reason" class="field-error" role="alert">{{ rejectForm.errors.reason }}</small>
                </div>
                <div class="dialog-actions">
                    <Button type="button" label="Đóng" severity="secondary" outlined @click="rejectOpen = false" />
                    <Button type="submit" label="Từ chối" icon="pi pi-times" severity="danger" :loading="rejectForm.processing" />
                </div>
            </form>
        </AppDialog>
    </AppLayout>
</template>
