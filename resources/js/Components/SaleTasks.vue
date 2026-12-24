<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import TaskAssignDialog from '@/Components/TaskAssignDialog.vue';
import { usePermission } from '@/composables/usePermission';
import { toYmd } from '@/utils/date';
import { TASK_SEVERITY, taskWhen } from '@/utils/tasks';
import { xsrfFetch } from '@/utils/xsrfFetch';

/**
 * Các việc đã giao của một hóa đơn + nút Giao việc (trang chi tiết và panel xem nhanh hóa đơn). Tự tải dữ liệu;
 * tắt tính năng Giao việc hoặc không có quyền thì không hiện gì.
 *   <SaleTasks :saleId="sale.id" />
 */
const props = defineProps({ saleId: { type: Number, required: true } });

const { can } = usePermission();
const usable = computed(() => route().has('tasks.for_sale') && ['tasks.assign', 'tasks.view', 'tasks.work'].some(can));
const canAssign = computed(() => can('tasks.assign'));

const data = ref(null); // { tasks, others }
const failed = ref(false);
const open = ref(false);
const today = toYmd(new Date());

async function load() {
    if (!usable.value) return;
    const id = props.saleId;
    failed.value = false;
    try {
        const res = await xsrfFetch(route('tasks.for_sale', id), { headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(String(res.status));
        const json = await res.json();
        if (id === props.saleId) data.value = json;
    } catch {
        if (id === props.saleId) failed.value = true;
    }
}
watch(() => props.saleId, () => ((data.value = null), load()), { immediate: true });

const names = (t) => t.staff.filter((s) => (t.status === 'done' ? s.worked : s.status !== 'declined')).map((s) => s.name).join(', ');
</script>

<template>
    <section v-if="usable && (canAssign || data?.tasks.length)" class="st" aria-label="Công việc của hóa đơn">
        <div class="app-sec-head st-head">
            <h3>Công việc <small v-if="data?.tasks.length">{{ data.tasks.length }}</small></h3>
            <Button v-if="canAssign" label="Giao việc" icon="pi pi-user-plus" severity="secondary" outlined @click="open = true" />
        </div>
        <p v-if="failed" class="app-desc">Không tải được công việc. <button type="button" class="st-retry" @click="load">Thử lại</button></p>
        <ul v-if="data?.tasks.length" class="st-list">
            <li v-for="t in data.tasks" :key="t.id">
                <Link :href="route('tasks.show', t.id)" class="st-item">
                    <span class="st-top"><strong>{{ t.title }}</strong> <Tag :value="t.status_label" :severity="TASK_SEVERITY[t.status]" /></span>
                    <small>{{ t.code }} · {{ taskWhen(t, today) }}</small>
                    <small v-if="names(t)">{{ names(t) }}</small>
                </Link>
            </li>
        </ul>
        <p v-if="data && data.others > 0" class="app-desc">{{ data.tasks.length ? 'Còn' : 'Có' }} {{ data.others }} việc do người khác giao.</p>
        <p v-else-if="data && !data.tasks.length" class="app-desc">Chưa giao việc nào cho hóa đơn này.</p>
        <TaskAssignDialog v-if="canAssign" v-model:visible="open" :saleId="saleId" @saved="load" />
    </section>
</template>

<style>
.st-head > h3 { display: flex; align-items: center; gap: var(--app-gap-xs); font-size: 0.95rem; font-weight: 600; }
.st-head small { padding: 0 var(--app-gap-xs); border-radius: 999px; background: rgba(20, 35, 42, 0.07); color: var(--app-muted); font-size: 0.75rem; }
.st-list { display: flex; flex-direction: column; gap: var(--app-gap-btn); margin: 0 0 var(--app-gap-sm); padding: 0; list-style: none; }
.st-list:last-child { margin-bottom: 0; }
.st-item { display: flex; flex-direction: column; gap: 0.2rem; padding: var(--app-gap-sm); border: 1px solid var(--app-line); border-radius: 12px; background: rgba(255, 255, 255, 0.45); color: var(--app-text); text-decoration: none; }
.st-item:hover { border-color: var(--app-primary); }
.st-item:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.st-item small { color: var(--app-muted); font-size: 0.84rem; overflow-wrap: anywhere; }
.st-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--app-gap-xs) var(--app-gap-sm); }
.st-retry { min-height: 2.75rem; padding: 0; border: 0; background: none; color: var(--app-primary); font: inherit; font-weight: 600; text-decoration: underline; cursor: pointer; }
</style>
