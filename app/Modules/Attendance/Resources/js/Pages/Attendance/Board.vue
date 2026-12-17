<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import DateInput from '@/Components/DateInput.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { addDays, longDate, relativeDay } from '@/utils/date';
import ManualDialog from './Partials/ManualDialog.vue';
import RecordActions from './Partials/RecordActions.vue';
import GeoCredit from './Partials/GeoCredit.vue';
import RecordLine from './Partials/RecordLine.vue';
import RequestItem from './Partials/RequestItem.vue';
import './attendance.css';

/**
 * Chấm công theo ngày: ai đã vào, ai đang trong ca, ai chưa chấm, ai công tác.
 * Quản lý thấy thêm "Yêu cầu sửa giờ" chờ duyệt, danh sách "Cần xem" (công tác, chưa rõ vị trí, quên chấm ra) và các thao tác.
 */
const props = defineProps({
    date: { type: String, required: true },
    today: { type: String, required: true },
    day: { type: Object, required: true }, // { rows, counts }
    closed: { type: String, default: null }, // cửa hàng nghỉ ngày này (Chủ nhật, Tết...)
    review: { type: Array, default: () => [] },
    requests: { type: Array, default: () => [] }, // yêu cầu sửa giờ đang chờ duyệt
    canManage: { type: Boolean, default: false },
    shifts: { type: Array, default: () => [] },
    staffOptions: { type: Array, default: () => [] },
    modeLabels: { type: Object, default: () => ({}) },
    geoCredit: { type: String, default: null }, // "OpenStreetMap": ghi nguồn địa chỉ
});

const STATE = computed(() => ({
    absent: { label: props.closed ? 'Nghỉ' : 'Chưa chấm', severity: 'secondary' },
    working: { label: 'Đang trong ca', severity: 'info' },
    done: { label: 'Đã chấm', severity: 'success' },
    missing_out: { label: 'Quên chấm ra', severity: 'danger' },
    rejected: { label: 'Bị từ chối', severity: 'danger' },
}));

const filter = ref('all');
const FILTERS = computed(() => [
    { key: 'all', label: 'Tất cả', n: props.day.counts.staff },
    { key: 'present', label: 'Có mặt', n: props.day.counts.present },
    { key: 'absent', label: 'Chưa chấm', n: props.day.counts.absent },
    { key: 'away', label: 'Công tác', n: props.day.counts.away },
    { key: 'late', label: 'Đi trễ', n: props.day.counts.late },
]);
const rows = computed(() =>
    props.day.rows.filter((r) => {
        if (filter.value === 'present') return ['working', 'done', 'missing_out'].includes(r.state);
        if (filter.value === 'absent') return r.state === 'absent';
        if (filter.value === 'away') return r.away;
        if (filter.value === 'late') return r.late_minutes > 0;
        return true;
    }),
);

function go(date) {
    if (!date || date > props.today) return;
    router.get(route('attendance.board'), date === props.today ? {} : { date }, { preserveScroll: true, preserveState: true });
}

const manualOpen = ref(false);
const manualUser = ref(null);
function addFor(userId = null) {
    manualUser.value = userId;
    manualOpen.value = true;
}
</script>

<template>
    <Head title="Chấm công theo ngày" />
    <AppLayout title="Chấm công theo ngày">
        <div class="cc-page cc-wide">
            <section class="app-panel">
                <div class="app-toolbar cc-toolbar">
                    <div class="cc-datenav">
                        <Button icon="pi pi-chevron-left" text rounded aria-label="Ngày trước" @click="go(addDays(date, -1))" />
                        <div class="cc-datenav-label">
                            <strong>{{ relativeDay(date, today) === 'Hôm nay' ? 'Hôm nay' : longDate(date) }}</strong>
                            <small v-if="date === today">{{ longDate(date) }}</small>
                        </div>
                        <Button icon="pi pi-chevron-right" text rounded aria-label="Ngày sau" :disabled="date >= today" @click="go(addDays(date, 1))" />
                        <DateInput :modelValue="date" :max="today" ariaLabel="Chọn ngày" :fluid="false" class="cc-dateinput" @update:modelValue="go" />
                        <Button v-if="date !== today" label="Hôm nay" size="small" outlined @click="go(today)" />
                    </div>
                    <div class="cc-toolbar-end">
                        <Link :href="route('attendance.timesheet', { month: date.slice(0, 7) })" class="cc-link"><i class="pi pi-table" aria-hidden="true" /> Bảng công</Link>
                        <Button v-if="canManage" label="Thêm công" icon="pi pi-plus" @click="addFor()" />
                    </div>
                </div>
                <p v-if="closed" class="cc-closed-note"><i class="pi pi-calendar-times" aria-hidden="true" /> Cửa hàng nghỉ: {{ closed }}. Không chấm công ngày này không tính là vắng.</p>
                <div class="cc-filters app-chips" role="group" aria-label="Lọc nhân viên">
                    <button
                        v-for="f in FILTERS"
                        :key="f.key"
                        type="button"
                        class="app-chip"
                        :class="{ 'is-on': filter === f.key }"
                        :aria-pressed="filter === f.key"
                        @click="filter = f.key"
                    >
                        {{ f.label }} <span class="cc-chip-n">{{ f.n }}</span>
                    </button>
                </div>
            </section>

            <section v-if="canManage && requests.length" id="yeu-cau" class="app-panel cc-review cc-reqs" aria-labelledby="cc-req-title">
                <h2 id="cc-req-title" class="cc-h"><i class="pi pi-inbox" aria-hidden="true" /> Yêu cầu sửa giờ ({{ requests.length }})</h2>
                <p class="cc-muted cc-review-note">Nhân viên xin sửa giờ hoặc xin thêm công khi quên chấm. Duyệt thì áp dụng ngay và đánh dấu chấm vàng trên Bảng công.</p>
                <RequestItem v-for="q in requests" :key="q.id" :request="q" showName canManage />
            </section>

            <section v-if="canManage && review.length" class="app-panel cc-review" aria-labelledby="cc-review-title">
                <h2 id="cc-review-title" class="cc-h"><i class="pi pi-flag" aria-hidden="true" /> Cần xem ({{ review.length }})</h2>
                <p class="cc-muted cc-review-note">Lượt công tác, chưa rõ vị trí hoặc quên chấm ra trong 31 ngày qua. Bấm “Đúng, công tác” nếu đúng, hoặc chọn thao tác khác ở nút ⋯.</p>
                <RecordLine v-for="r in review" :key="r.id" :record="r" showName showDate showHistory>
                    <template #actions><RecordActions :record="r" :shifts="shifts" quick /></template>
                </RecordLine>
            </section>

            <p v-if="!rows.length" class="app-panel cc-empty">Không có nhân viên nào.</p>
            <div v-else class="cc-staff">
                <article v-for="s in rows" :key="s.id ?? s.name" class="app-panel cc-person" :class="`is-${s.state}`">
                    <header class="cc-person-head">
                        <UserAvatar :name="s.name" :url="s.avatar_url" />
                        <div class="cc-person-name">
                            <strong>{{ s.name }}</strong>
                            <small>{{ modeLabels[s.mode] ?? '' }}</small>
                        </div>
                        <Tag :severity="STATE[s.state].severity" :value="STATE[s.state].label" />
                    </header>
                    <RecordLine v-for="r in s.records" :key="r.id" :record="r" :showHistory="canManage">
                        <template v-if="canManage" #actions><RecordActions :record="r" :shifts="shifts" /></template>
                    </RecordLine>
                    <p v-if="!s.records.length" class="cc-muted cc-person-empty">
                        Chưa chấm công.
                        <Button v-if="canManage && s.id" label="Thêm công" size="small" text icon="pi pi-plus" @click="addFor(s.id)" />
                    </p>
                </article>
            </div>
            <GeoCredit :source="geoCredit" />
        </div>

        <ManualDialog v-if="canManage" v-model:visible="manualOpen" :staff="staffOptions" :shifts="shifts" :date="date" :today="today" :userId="manualUser" />
    </AppLayout>
</template>
