<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import DateInput from '@/Components/DateInput.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import PackagePicker from '@/Components/PackagePicker.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import { addDays, formatYmd, longDate } from '@/utils/date';
import './portal.css';

/** Khách gửi yêu cầu đặt lịch (dịch vụ trong gói và / hoặc ghi chú, ngày giờ mong muốn), xem trả lời và lịch đã đặt. */
const props = defineProps({
    requests: { type: Array, default: () => [] },
    appointments: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    today: { type: String, required: true },
    maxDays: { type: Number, default: 180 },
});
const confirm = useConfirm();

const REQ = { pending: 'warn', approved: 'success', rejected: 'danger', cancelled: 'secondary' };
const REQ_TEXT = { cancelled: 'Bạn đã rút' };
const APP = { booked: 'info', arrived: 'success', cancelled: 'secondary', missed: 'warn' };
const when = (r) => `${longDate(r.date)}${r.time ? ` lúc ${r.time}` : ''}`;
const services = (r) => r.items.map((i) => i.service_name).join(', ');
// Cửa hàng chốt ngày giờ khác lúc khách xin thì ghi rõ
const moved = (r) => r.appointment && (r.appointment.date !== r.date || r.appointment.time !== r.time);

/* ---------- Gửi yêu cầu ---------- */
const open = ref(false);
const picked = ref([]);
const form = useForm({ date: null, time: '', note: '' });
const error = (key) => form.errors[key] ?? Object.entries(form.errors).find(([k]) => k.startsWith(`${key}.`))?.[1] ?? null;
const lateText = computed(() => {
    if (!form.date) return '';
    const pk = props.packages.find((x) => x.expires_on && x.expires_on < form.date && picked.value.some((p) => p.customer_package_id === x.id));
    return pk ? `Gói "${pk.name}" hết hạn ngày ${formatYmd(pk.expires_on)}. Hãy chọn ngày sớm hơn.` : '';
});
function openForm() {
    form.reset();
    form.clearErrors();
    picked.value = [];
    open.value = true;
}
function submit() {
    form.transform((d) => ({
        ...d,
        time: d.time || null,
        items: picked.value.map((p) => ({ service_id: p.service_id, customer_package_id: p.customer_package_id })),
    })).post(route('portal.bookings.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
function withdraw(r) {
    confirm.require({
        header: 'Rút yêu cầu',
        message: `Rút yêu cầu ngày ${formatYmd(r.date)}? Cửa hàng sẽ không xét yêu cầu này nữa.`,
        icon: 'pi pi-exclamation-triangle',
        rejectLabel: 'Không',
        acceptLabel: 'Rút yêu cầu',
        rejectProps: { severity: 'secondary', outlined: true },
        accept: () => router.post(route('portal.bookings.cancel', r.id), {}, { preserveScroll: true }),
    });
}
// Bấm "Yêu cầu đặt lịch" ở trang khác (?new=1): mở form luôn
onMounted(() => new URLSearchParams(window.location.search).has('new') && openForm());
</script>

<template>
    <Head title="Lịch hẹn" />

    <div class="pt-headrow">
        <h1 class="pt-h1">Lịch hẹn</h1>
        <Button label="Yêu cầu đặt lịch" icon="pi pi-calendar-plus" @click="openForm" />
    </div>

    <div class="pt-two">
        <section class="app-panel pt-card" aria-labelledby="pt-rq">
            <h2 id="pt-rq">Yêu cầu đã gửi</h2>
            <ul v-if="requests.length" class="pt-rows">
                <li v-for="r in requests" :key="r.id">
                    <div>
                        <strong>{{ when(r) }}</strong>
                        <p v-if="r.items.length" class="pt-sub">{{ services(r) }}</p>
                        <p v-if="r.note" class="pt-sub">Ghi chú: {{ r.note }}</p>
                        <p v-if="moved(r)"><strong>Cửa hàng hẹn: {{ when(r.appointment) }}</strong></p>
                        <p v-if="r.status === 'rejected'" class="pt-late" style="margin: 0">Lý do: {{ r.reject_reason }}</p>
                    </div>
                    <div class="pt-side">
                        <Tag :value="REQ_TEXT[r.status] ?? r.status_label" :severity="REQ[r.status]" />
                        <Button v-if="r.status === 'pending'" label="Rút lại" severity="secondary" text size="small" :aria-label="`Rút yêu cầu ngày ${formatYmd(r.date)}`" @click="withdraw(r)" />
                    </div>
                </li>
            </ul>
            <p v-else class="pt-empty" style="margin-top: var(--app-gap-sm)">Bạn chưa gửi yêu cầu nào.</p>
        </section>

        <section class="app-panel pt-card" aria-labelledby="pt-ap">
            <h2 id="pt-ap">Lịch đã đặt</h2>
            <ul v-if="appointments.length" class="pt-rows">
                <li v-for="a in appointments" :key="a.id">
                    <div>
                        <strong>{{ when(a) }}</strong>
                        <p class="pt-sub">{{ a.services }}</p>
                    </div>
                    <Tag :value="a.status_label" :severity="APP[a.status]" />
                </li>
            </ul>
            <p v-else class="pt-empty" style="margin-top: var(--app-gap-sm)">Bạn chưa có lịch hẹn nào.</p>
        </section>
    </div>

    <AppDialog v-model:visible="open" header="Yêu cầu đặt lịch" :focusFirst="false" :style="{ width: '34rem' }" :breakpoints="{ '640px': '96vw' }">
        <form novalidate @submit.prevent="submit">
            <div v-if="packages.length" class="field">
                <FieldLabel>Dịch vụ trong gói của bạn<template #help>Chọn dịch vụ, hoặc bỏ trống và viết ghi chú bên dưới.</template></FieldLabel>
                <PackagePicker v-model="picked" :packages="packages" @change="form.clearErrors('items', 'date')" />
            </div>

            <div class="field">
                <label for="bk-note">{{ packages.length ? 'Ghi chú' : 'Bạn muốn làm dịch vụ gì?' }} <span v-if="!packages.length" class="app-req" aria-hidden="true">*</span></label>
                <Textarea id="bk-note" v-model="form.note" rows="3" maxlength="500" autoResize fluid :invalid="!!(error('note') || error('items'))" @update:modelValue="form.clearErrors('items')" />
                <small v-if="error('note') || error('items')" class="field-error" role="alert">{{ error('note') || error('items') }}</small>
            </div>

            <div class="pt-when">
                <div class="field">
                    <label for="bk-date">Ngày mong muốn <span class="app-req" aria-hidden="true">*</span></label>
                    <DateInput v-model="form.date" inputId="bk-date" :min="today" :max="addDays(today, maxDays)" :invalid="!!(form.errors.date || lateText)" @update:modelValue="form.clearErrors('date', 'time')" />
                    <small v-if="lateText || form.errors.date" class="field-error" role="alert">{{ lateText || form.errors.date }}</small>
                </div>
                <div class="field">
                    <label for="bk-time">Giờ mong muốn</label>
                    <TimeSelect v-model="form.time" inputId="bk-time" placeholder="Giờ nào cũng được" :invalid="!!form.errors.time" @update:modelValue="form.clearErrors('time')" />
                    <small v-if="form.errors.time" class="field-error" role="alert">{{ form.errors.time }}</small>
                </div>
            </div>

            <p class="app-desc">Cửa hàng xem và trả lời tại trang này. Ngày giờ có thể được đổi cho phù hợp.</p>
            <div class="dialog-actions">
                <Button type="button" label="Hủy" severity="secondary" outlined @click="open = false" />
                <Button type="submit" label="Gửi yêu cầu" icon="pi pi-send" :loading="form.processing" :disabled="!!lateText" />
            </div>
        </form>
    </AppDialog>
</template>
