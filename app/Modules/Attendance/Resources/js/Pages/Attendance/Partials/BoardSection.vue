<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import DateInput from '@/Components/DateInput.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { addDays, longDate, relativeDay } from '@/utils/date';
import ManualDialog from './ManualDialog.vue';
import RecordActions from './RecordActions.vue';
import RecordLine from './RecordLine.vue';
import RequestItem from './RequestItem.vue';

/**
 * Phần "Theo ngày" cuối trang Chấm công (trước là trang riêng, gộp vào 17/12/2026, quyết định #89):
 * ai đã vào, ai đang trong ca, ai chưa chấm, ai công tác. Quản lý thấy thêm "Yêu cầu sửa giờ" chờ duyệt,
 * danh sách "Cần xem" (công tác của người chưa được cấp quyền, chưa rõ vị trí, quên chấm ra), nút Thêm công và các thao tác.
 * Dữ liệu tải sau khi trang đã hiện; đổi ngày chỉ tải lại phần này (?date=).
 */
const props = defineProps({
    board: { type: Object, required: true }, // { date, today, day, closed, review, requests, canManage, shifts, staffOptions, modeLabels }
});
const b = computed(() => props.board);

const STATE = computed(() => ({
    absent: { label: b.value.closed ? 'Nghỉ' : 'Chưa chấm', severity: 'secondary' },
    working: { label: 'Đang trong ca', severity: 'info' },
    done: { label: 'Đã chấm', severity: 'success' },
    missing_out: { label: 'Quên chấm ra', severity: 'danger' },
    rejected: { label: 'Bị từ chối', severity: 'danger' },
}));

const filter = ref('all');
const FILTERS = computed(() => [
    { key: 'all', label: 'Tất cả', n: b.value.day.counts.staff },
    { key: 'present', label: 'Có mặt', n: b.value.day.counts.present },
    { key: 'absent', label: 'Chưa chấm', n: b.value.day.counts.absent },
    { key: 'away', label: 'Công tác', n: b.value.day.counts.away },
    { key: 'late', label: 'Đi trễ', n: b.value.day.counts.late },
]);
const rows = computed(() =>
    b.value.day.rows.filter((r) => {
        if (filter.value === 'present') return ['working', 'done', 'missing_out'].includes(r.state);
        if (filter.value === 'absent') return r.state === 'absent';
        if (filter.value === 'away') return r.away;
        if (filter.value === 'late') return r.late_minutes > 0;
        return true;
    }),
);

// Đổi ngày: chỉ tải lại phần này, giữ tháng đang xem ở lịch (?month=)
const loading = ref(false);
function go(date) {
    if (!date || date > b.value.today) return;
    const q = Object.fromEntries(new URLSearchParams(window.location.search));
    if (date === b.value.today) delete q.date;
    else q.date = date;
    router.get(route('attendance.index'), q, {
        only: ['board'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
}

const manualOpen = ref(false);
const manualUser = ref(null);
function addFor(userId = null) {
    manualUser.value = userId;
    manualOpen.value = true;
}

// Mở từ thông báo / Bảng công (#theo-ngay, #yeu-cau): phần này tải sau nên tự cuộn tới khi đã có dữ liệu
onMounted(() => {
    const hash = window.location.hash;
    if (hash !== '#theo-ngay' && hash !== '#yeu-cau') return;
    nextTick(() => (document.querySelector(hash) ?? document.getElementById('theo-ngay'))?.scrollIntoView({ block: 'start' }));
});
</script>

<template>
    <div class="cc-board-body" :class="{ 'is-loading': loading }" :aria-busy="loading">
        <div class="cc-card cc-board-bar">
            <!-- Chọn ngày ở giữa: ‹ Hôm nay › rồi ô chọn ngày ngay dưới; Thêm công bên phải (điện thoại: dưới cùng) -->
            <div class="cc-board-nav">
                <div class="cc-board-pick">
                    <div class="cc-datenav">
                        <Button icon="pi pi-chevron-left" text rounded aria-label="Ngày trước" @click="go(addDays(b.date, -1))" />
                        <div class="cc-datenav-label">
                            <strong>{{ relativeDay(b.date, b.today) === 'Hôm nay' ? 'Hôm nay' : longDate(b.date) }}</strong>
                            <small v-if="b.date === b.today">{{ longDate(b.date) }}</small>
                        </div>
                        <Button icon="pi pi-chevron-right" text rounded aria-label="Ngày sau" :disabled="b.date >= b.today" @click="go(addDays(b.date, 1))" />
                    </div>
                    <div class="cc-board-date">
                        <DateInput :modelValue="b.date" :max="b.today" ariaLabel="Chọn ngày" :fluid="false" class="cc-dateinput" @update:modelValue="go" />
                        <Button v-if="b.date !== b.today" label="Hôm nay" size="small" outlined @click="go(b.today)" />
                    </div>
                </div>
                <Button v-if="b.canManage" label="Thêm công" icon="pi pi-plus" class="cc-board-add" @click="addFor()" />
            </div>
            <p v-if="b.closed" class="cc-closed-note"><i class="pi pi-calendar-times" aria-hidden="true" /> Cửa hàng nghỉ: {{ b.closed }}. Không chấm công ngày này không tính là vắng.</p>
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
        </div>

        <section v-if="b.canManage && b.requests.length" id="yeu-cau" class="cc-card cc-review cc-reqs" aria-labelledby="cc-req-title">
            <h3 id="cc-req-title" class="cc-h"><i class="pi pi-inbox" aria-hidden="true" /> Yêu cầu sửa giờ ({{ b.requests.length }})</h3>
            <p class="cc-muted cc-review-note">Nhân viên xin sửa giờ hoặc xin thêm công khi quên chấm. Duyệt thì áp dụng ngay và đánh dấu chấm vàng trên Bảng công.</p>
            <RequestItem v-for="q in b.requests" :key="q.id" :request="q" showName canManage />
        </section>

        <section v-if="b.canManage && b.review.length" class="cc-card cc-review" aria-labelledby="cc-review-title">
            <h3 id="cc-review-title" class="cc-h"><i class="pi pi-flag" aria-hidden="true" /> Cần xem ({{ b.review.length }})</h3>
            <p class="cc-muted cc-review-note">Lượt công tác của người chưa được cấp quyền đi công tác, chưa rõ vị trí hoặc quên chấm ra trong 31 ngày qua. Bấm “Đúng, công tác” nếu đúng, hoặc chọn thao tác khác ở nút ⋯.</p>
            <RecordLine v-for="r in b.review" :key="r.id" :record="r" showName showDate showHistory>
                <template #actions><RecordActions :record="r" :shifts="b.shifts" quick /></template>
            </RecordLine>
        </section>

        <p v-if="!rows.length" class="cc-card cc-empty">Không có nhân viên nào.</p>
        <div v-else class="cc-staff">
            <article v-for="s in rows" :key="s.id ?? s.name" class="cc-card cc-person" :class="`is-${s.state}`">
                <header class="cc-person-head">
                    <UserAvatar :name="s.name" :url="s.avatar_url" />
                    <div class="cc-person-name">
                        <strong>{{ s.name }}</strong>
                        <small>{{ b.modeLabels[s.mode] ?? '' }}</small>
                    </div>
                    <Tag :severity="STATE[s.state].severity" :value="STATE[s.state].label" />
                </header>
                <RecordLine v-for="r in s.records" :key="r.id" :record="r" :showHistory="b.canManage">
                    <template v-if="b.canManage" #actions><RecordActions :record="r" :shifts="b.shifts" /></template>
                </RecordLine>
                <p v-if="!s.records.length" class="cc-muted cc-person-empty">
                    Chưa chấm công.
                    <Button v-if="b.canManage && s.id" label="Thêm công" size="small" text icon="pi pi-plus" @click="addFor(s.id)" />
                </p>
            </article>
        </div>

        <ManualDialog
            v-if="b.canManage"
            v-model:visible="manualOpen"
            :staff="b.staffOptions"
            :shifts="b.shifts"
            :date="b.date"
            :today="b.today"
            :userId="manualUser"
        />
    </div>
</template>
