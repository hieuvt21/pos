<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import Tag from 'primevue/tag';
import AppPaginator from '@/Components/AppPaginator.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { longDate, relativeDay } from '@/utils/date';
import { TASK_SEVERITY } from '@/utils/tasks';
import { xsrfFetch } from '@/utils/xsrfFetch';
import JournalSales from './Partials/JournalSales.vue';
import { periodQuery, rememberList } from './journal';
import './tasks.css';

/**
 * Nhật ký công việc của một người: việc từng ngày và hóa đơn tự bán (TaskJournal::person). Tự ghi từ giờ bấm nút, không phải nhập.
 * Việc người xem không được mở thì chỉ là một dòng chữ, server không gửi địa chỉ khách.
 */
const props = defineProps({
    journal: { type: Object, required: true }, // { person, days, total_days, page, per_page }
    period: { type: Object, required: true },
    today: { type: String, required: true },
    maxDays: { type: Number, default: 366 },
    mine: { type: Boolean, default: false },
    canList: { type: Boolean, default: false }, // xem được của mọi người: có nút về danh sách
    canViewSales: { type: Boolean, default: false },
});

const MARKS = {
    assigned: 'Được giao', accepted: 'Nhận', declined: 'Từ chối', returned: 'Trả lại', done: 'Xong',
    skipped: 'Việc xong, không tham gia', cancelled: 'Bị hủy', planned: 'Hẹn làm',
};

const page = usePage();
watch(() => page.url, rememberList, { immediate: true });

const key = props.journal.person.key;
const visit = (p, pageNo = 1) =>
    router.get(route('task_journal.show', key), { ...periodQuery(p), ...(pageNo > 1 ? { page: pageNo } : {}) }, { preserveState: true, preserveScroll: pageNo === 1, replace: true });

const dayTitle = (ymd) => {
    const rel = relativeDay(ymd, props.today);
    return ['Hôm nay', 'Hôm qua'].includes(rel) ? `${rel}, ${longDate(ymd)}` : longDate(ymd);
};

/* ---------- Ngày có nhiều hóa đơn: gom một nhóm, bấm mới tải ---------- */
const opened = reactive({}); // { ngày: { rows, loading, error } }
watch(() => props.journal, () => Object.keys(opened).forEach((d) => delete opened[d]));
async function toggleSales(date) {
    if (opened[date] && !opened[date].error) {
        delete opened[date];
        return;
    }
    opened[date] = { rows: [], loading: true, error: false };
    let rows = null;
    try {
        const res = await xsrfFetch(route('task_journal.sales', { person: key, date }), { headers: { Accept: 'application/json' } });
        rows = res.ok ? await res.json() : null;
    } catch {
        // mất mạng: báo bên dưới
    }
    if (opened[date]) opened[date] = { rows: rows ?? [], loading: false, error: rows === null };
}
</script>

<template>
    <Head :title="`Nhật ký công việc: ${journal.person.name}`" />

    <AppLayout title="Nhật ký công việc">
        <div class="tk-wrap">
            <section class="app-panel tk-bar">
                <div class="tj-head">
                    <Link v-if="canList" :href="route('task_journal.index', periodQuery(period))" class="p-button p-button-text p-button-secondary tk-link"><i class="pi pi-arrow-left" aria-hidden="true" /> Mọi nhân viên</Link>
                    <h2><UserAvatar :name="journal.person.name" :url="journal.person.avatar_url" /> {{ journal.person.name }}</h2>
                </div>
                <PeriodBar :period="period" :today="today" :maxDays="maxDays" idPrefix="tj" @change="visit" />
                <dl class="tj-total" aria-label="Tổng số việc trong kỳ">
                    <div class="is-done">
                        <dt>Xong</dt>
                        <dd>{{ journal.person.done }} <small v-if="journal.person.sales">trong đó {{ journal.person.sales }} hóa đơn tự bán</small></dd>
                    </div>
                    <div class="is-doing">
                        <dt>Đang làm</dt>
                        <dd>{{ journal.person.doing }}</dd>
                    </div>
                    <div>
                        <dt>Hủy</dt>
                        <dd>{{ journal.person.cancelled }}</dd>
                    </div>
                </dl>
            </section>

            <div v-if="!journal.days.length" class="app-panel tk-empty">
                <i class="pi pi-book" aria-hidden="true" />
                <p>{{ mine ? 'Bạn không có việc nào trong kỳ này.' : 'Không có việc nào trong kỳ này.' }}</p>
            </div>

            <section v-for="d in journal.days" :key="d.date" class="app-panel tj-day">
                <h2 class="tk-day">{{ dayTitle(d.date) }}</h2>

                <ul v-if="d.entries.length" class="tj-list">
                    <li v-for="e in d.entries" :key="e.id">
                        <component :is="e.open ? Link : 'div'" :href="e.open ? route('tasks.show', e.id) : undefined" class="tj-entry">
                            <span class="tj-top">
                                <strong>{{ e.title }}<template v-if="e.customer_name">, {{ e.customer_name }}</template></strong>
                                <Tag v-if="e.late" value="Trễ hẹn" severity="danger" />
                                <Tag :value="e.status_label" :severity="TASK_SEVERITY[e.status]" />
                            </span>
                            <span class="tj-marks">
                                <span v-for="(m, i) in e.marks" :key="i" :class="`is-${m.type}`"><b v-if="m.time">{{ m.time }}</b> {{ MARKS[m.type] }}</span>
                            </span>
                            <small>{{ e.code }}<template v-if="e.address"> · {{ e.address }}</template><template v-if="e.with.length"> · cùng {{ e.with.join(', ') }}</template></small>
                        </component>
                    </li>
                </ul>

                <template v-if="d.sales.count">
                    <button v-if="d.sales.rows === null" type="button" class="tj-sold" :aria-expanded="!!opened[d.date]" @click="toggleSales(d.date)">
                        <i class="pi pi-receipt" aria-hidden="true" />
                        <span>Tự bán <b>{{ d.sales.count }}</b> hóa đơn</span>
                        <i :class="['pi', opened[d.date]?.loading ? 'pi-spin pi-spinner' : opened[d.date] ? 'pi-angle-up' : 'pi-angle-down']" aria-hidden="true" />
                    </button>
                    <p v-if="opened[d.date]?.error" class="field-error" role="alert">Không tải được. Kiểm tra mạng rồi bấm lại.</p>
                    <JournalSales v-else-if="d.sales.rows ?? opened[d.date]?.rows.length" :rows="d.sales.rows ?? opened[d.date].rows" :total="d.sales.count" :link="canViewSales" />
                </template>
            </section>

            <div v-if="journal.total_days > journal.per_page" class="app-panel">
                <AppPaginator :first="(journal.page - 1) * journal.per_page" :rows="journal.per_page" :total="journal.total_days" :sizes="[]" @page="(e) => visit(period, e.page + 1)" />
            </div>
        </div>
    </AppLayout>
</template>
