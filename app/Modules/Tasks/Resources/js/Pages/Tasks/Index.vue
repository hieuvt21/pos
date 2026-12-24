<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import AppPaginator from '@/Components/AppPaginator.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/composables/usePermission';
import { formatYmd, longDate, relativeDay, toYmd } from '@/utils/date';
import TaskCard from './Partials/TaskCard.vue';
import TaskDialogs from './Partials/TaskDialogs.vue';
import './tasks.css';

/** Trang Công việc: việc được giao cho mình, việc mình giao, hoặc mọi việc (tùy quyền), gom theo ngày. */
const props = defineProps({
    tasks: { type: Object, required: true }, // phân trang của TaskQuery::toArray
    counts: { type: Object, required: true }, // { open, waiting, done, cancelled }
    filters: { type: Object, required: true }, // { state, scope, staff, q }
    staffOptions: { type: Array, default: () => [] },
    today: { type: String, required: true },
});

const { can } = usePermission();
const canAssign = computed(() => can('tasks.assign'));
const dlg = ref(null);

const states = [
    { value: 'open', label: 'Cần làm' },
    { value: 'waiting', label: 'Chưa ai nhận' },
    { value: 'done', label: 'Đã xong' },
    { value: 'cancelled', label: 'Đã hủy' },
];
// Người chỉ nhận việc thì mọi việc thấy được đều là việc của mình, không cần chọn
const scopes = computed(() => {
    const list = [{ value: 'all', label: 'Tất cả' }];
    if (can('tasks.work')) list.push({ value: 'mine', label: 'Giao cho tôi' });
    if (canAssign.value) list.push({ value: 'assigned', label: 'Tôi giao' });
    return canAssign.value || can('tasks.view') ? list : [];
});

const ALL = 'all'; // Select không hiện lựa chọn có giá trị null
const search = ref(props.filters.q);
function visit(change = {}) {
    const f = { ...props.filters, q: search.value.trim(), per_page: props.tasks.per_page, ...change };
    const query = {};
    if (f.state !== 'open') query.state = f.state;
    if (f.scope !== 'all') query.scope = f.scope;
    if (f.staff) query.staff = f.staff;
    if (f.q) query.q = f.q;
    if (f.per_page !== 15) query.per_page = f.per_page;
    if (f.page > 1) query.page = f.page;
    router.get(route('tasks.index'), query, { preserveState: true, preserveScroll: !('page' in change), replace: true });
}
let timer = null;
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(() => search.value.trim() !== props.filters.q && visit(), 350);
});
const onPage = (e) => visit({ page: e.page + 1, per_page: e.rows });

// Nhớ danh sách đang xem để trang chi tiết quay lại đúng chỗ
const page = usePage();
watch(() => page.url, (url) => url.startsWith('/tasks') && !/^\/tasks\/\d/.test(url) && sessionStorage.setItem('pos.tasks.list', url), { immediate: true });

const dayTitle = (ymd) => (['Hôm nay', 'Ngày mai', 'Hôm qua'].includes(relativeDay(ymd, props.today)) ? `${relativeDay(ymd, props.today)}, ${formatYmd(ymd)}` : longDate(ymd));
const groups = computed(() => {
    const out = [];
    for (const t of props.tasks.data) {
        const day = t.status === 'done' ? toYmd(new Date(t.completed_at)) : t.status === 'cancelled' ? toYmd(new Date(t.cancelled_at)) : t.date;
        const late = !['done', 'cancelled'].includes(t.status) && day < props.today;
        const key = late ? 'late' : day;
        if (out.at(-1)?.key !== key) out.push({ key, title: late ? 'Quá ngày hẹn' : dayTitle(day), rows: [] });
        out.at(-1).rows.push(t);
    }
    return out;
});
const filtered = computed(() => !!(props.filters.q || props.filters.staff || props.filters.scope !== 'all'));
const emptyText = computed(() => {
    if (filtered.value) return 'Không có việc nào khớp bộ lọc.';
    return { open: 'Không còn việc nào cần làm.', waiting: 'Việc nào cũng đã có người nhận.', done: 'Chưa có việc nào làm xong.', cancelled: 'Chưa có việc nào bị hủy.' }[props.filters.state];
});
</script>

<template>
    <Head title="Công việc" />

    <AppLayout title="Công việc">
        <div class="tk-wrap">
            <section class="app-panel tk-bar">
                <div class="tk-bar-row">
                    <IconField class="tk-search">
                        <InputIcon class="pi pi-search" />
                        <InputText v-model="search" data-nocap type="search" placeholder="Tìm khách, địa chỉ, mã việc" aria-label="Tìm việc" autocomplete="off" fluid />
                    </IconField>
                    <Select
                        v-if="staffOptions.length"
                        :modelValue="filters.staff ?? ALL"
                        :options="[{ id: ALL, name: 'Mọi nhân viên' }, ...staffOptions]"
                        optionLabel="name"
                        optionValue="id"
                        class="tk-pick"
                        aria-label="Lọc theo nhân viên"
                        @update:modelValue="(v) => visit({ staff: v === ALL ? null : v })"
                    />
                    <Button v-if="canAssign" label="Thêm việc" icon="pi pi-plus" @click="dlg.create()" />
                </div>
                <div class="app-chips" role="group" aria-label="Lọc theo trạng thái">
                    <button v-for="s in states" :key="s.value" type="button" class="app-chip" :class="{ 'is-on': filters.state === s.value }" :aria-pressed="filters.state === s.value" @click="visit({ state: s.value })">
                        {{ s.label }} <small>{{ counts[s.value] }}</small>
                    </button>
                </div>
                <div v-if="scopes.length" class="app-chips" role="group" aria-label="Lọc theo người giao, người làm">
                    <button v-for="s in scopes" :key="s.value" type="button" class="app-chip" :class="{ 'is-on': filters.scope === s.value }" :aria-pressed="filters.scope === s.value" @click="visit({ scope: s.value })">{{ s.label }}</button>
                </div>
            </section>

            <div v-if="!tasks.data.length" class="app-panel tk-empty">
                <i class="pi pi-wrench" aria-hidden="true" />
                <p>{{ emptyText }}</p>
                <Button v-if="canAssign && !filtered && filters.state === 'open'" label="Thêm việc" icon="pi pi-plus" severity="secondary" outlined @click="dlg.create()" />
            </div>

            <section v-for="g in groups" :key="g.key" class="tk-group" :class="{ 'is-late': g.key === 'late' }">
                <h2 class="tk-day">{{ g.title }} <small>{{ g.rows.length }} việc</small></h2>
                <div class="tk-cards">
                    <TaskCard v-for="t in g.rows" :key="t.id" :task="t" :dialogs="dlg" />
                </div>
            </section>

            <div v-if="tasks.total > 10" class="app-panel">
                <AppPaginator :first="(tasks.from ?? 1) - 1" :rows="tasks.per_page" :total="tasks.total" @page="onPage" />
            </div>
        </div>

        <TaskDialogs ref="dlg" />
    </AppLayout>
</template>
