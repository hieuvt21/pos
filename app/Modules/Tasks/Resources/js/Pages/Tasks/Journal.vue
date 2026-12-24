<script setup>
import { computed, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import AppPaginator from '@/Components/AppPaginator.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { longDate, relativeDay } from '@/utils/date';
import { TASK_SEVERITY } from '@/utils/tasks';
import './tasks.css';

/** Nhật ký công việc: mỗi ngày từng nhân viên làm gì (TaskJournal::build). Tự ghi từ giờ bấm nút, không phải nhập. */
const props = defineProps({
    journal: { type: Object, required: true }, // { people, days, total_days, page, per_page }
    period: { type: Object, required: true },
    today: { type: String, required: true },
    maxDays: { type: Number, default: 366 },
    staffId: { type: Number, default: null },
    staffOptions: { type: Array, default: () => [] }, // rỗng = chỉ xem của mình
});

const MARKS = {
    assigned: 'Được giao', accepted: 'Nhận', declined: 'Từ chối', returned: 'Trả lại', done: 'Xong',
    skipped: 'Việc xong, không tham gia', cancelled: 'Bị hủy', planned: 'Hẹn làm',
};
const ALL = 'all';

const page = usePage();
watch(() => page.url, (url) => url.startsWith('/task-journal') && sessionStorage.setItem('pos.tasks.list', url), { immediate: true });

function visit(change = {}) {
    const custom = props.period.key === 'custom' ? { from: props.period.from, to: props.period.to } : {};
    const f = { period: props.period.key, ...custom, staff: props.staffId, ...change };
    const query = {};
    if (f.period !== 'today') query.period = f.period;
    if (f.period === 'custom') Object.assign(query, { from: f.from, to: f.to });
    if (f.staff) query.staff = f.staff;
    if (f.page > 1) query.page = f.page;
    router.get(route('task_journal.index'), query, { preserveState: true, preserveScroll: !('page' in change), replace: true });
}

const dayTitle = (ymd) => {
    const rel = relativeDay(ymd, props.today);
    return ['Hôm nay', 'Hôm qua'].includes(rel) ? `${rel}, ${longDate(ymd)}` : longDate(ymd);
};
const picked = computed(() => props.staffId !== null);
const pick = (p) => props.staffOptions.length && p.id && visit({ staff: props.staffId === p.id ? null : p.id });
</script>

<template>
    <Head title="Nhật ký công việc" />

    <AppLayout title="Nhật ký công việc">
        <div class="tk-wrap">
            <section class="app-panel tk-bar">
                <div class="tk-bar-row">
                    <PeriodBar :period="period" :today="today" :maxDays="maxDays" idPrefix="tj" @change="(p) => visit({ ...p, page: 1 })" />
                    <Select
                        v-if="staffOptions.length"
                        :modelValue="staffId ?? ALL"
                        :options="[{ id: ALL, name: 'Mọi nhân viên' }, ...staffOptions]"
                        optionLabel="name"
                        optionValue="id"
                        class="tk-pick"
                        aria-label="Lọc theo nhân viên"
                        @update:modelValue="(v) => visit({ staff: v === ALL ? null : v })"
                    />
                </div>
            </section>

            <div v-if="!journal.people.length" class="app-panel tk-empty">
                <i class="pi pi-book" aria-hidden="true" />
                <p>{{ picked ? 'Nhân viên này không có việc nào trong kỳ.' : 'Không có việc nào trong kỳ này.' }}</p>
            </div>

            <ul v-else class="tj-people" aria-label="Tổng số việc của từng người">
                <li v-for="p in journal.people" :key="p.key">
                    <component
                        :is="staffOptions.length && p.id ? 'button' : 'div'"
                        :type="staffOptions.length && p.id ? 'button' : undefined"
                        class="app-panel tj-person"
                        :class="{ 'is-on': staffId === p.id && picked }"
                        :aria-pressed="staffOptions.length && p.id ? staffId === p.id : undefined"
                        @click="pick(p)"
                    >
                        <span class="tj-who"><UserAvatar :name="p.name" :url="p.avatar_url" /> <strong>{{ p.name }}</strong></span>
                        <span class="tj-nums">
                            <span class="is-done"><b>{{ p.done }}</b> xong</span>
                            <span class="is-doing"><b>{{ p.doing }}</b> đang làm</span>
                            <span><b>{{ p.cancelled }}</b> hủy</span>
                        </span>
                    </component>
                </li>
            </ul>

            <section v-for="d in journal.days" :key="d.date" class="app-panel tj-day">
                <h2 class="tk-day">{{ dayTitle(d.date) }}</h2>
                <div v-for="g in d.groups" :key="g.key" class="tj-group">
                    <h3><UserAvatar :name="g.name" :url="g.avatar_url" /> {{ g.name }} <small>{{ g.entries.length }} việc</small></h3>
                    <ul>
                        <li v-for="e in g.entries" :key="e.id">
                            <Link :href="route('tasks.show', e.id)" class="tj-entry">
                                <span class="tj-top">
                                    <strong>{{ e.title }}<template v-if="e.customer_name">, {{ e.customer_name }}</template></strong>
                                    <Tag v-if="e.late" value="Trễ hẹn" severity="danger" />
                                    <Tag :value="e.status_label" :severity="TASK_SEVERITY[e.status]" />
                                </span>
                                <span class="tj-marks">
                                    <span v-for="(m, i) in e.marks" :key="i" :class="`is-${m.type}`"><b v-if="m.time">{{ m.time }}</b> {{ MARKS[m.type] }}</span>
                                </span>
                                <small>{{ e.code }}<template v-if="e.address"> · {{ e.address }}</template><template v-if="e.with.length"> · cùng {{ e.with.join(', ') }}</template></small>
                            </Link>
                        </li>
                    </ul>
                </div>
            </section>

            <div v-if="journal.total_days > journal.per_page" class="app-panel">
                <AppPaginator :first="(journal.page - 1) * journal.per_page" :rows="journal.per_page" :total="journal.total_days" :sizes="[]" @page="(e) => visit({ page: e.page + 1 })" />
            </div>
        </div>
    </AppLayout>
</template>
