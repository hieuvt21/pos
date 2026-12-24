<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Tag from 'primevue/tag';
import { formatPhone } from '@/utils/phone';
import { itemText, TASK_SEVERITY } from '@/utils/tasks';
import TaskButtons from './TaskButtons.vue';
import TaskStaffList from './TaskStaffList.vue';

// Một việc ở trang Công việc. Bấm tên việc để mở chi tiết.
const props = defineProps({
    task: { type: Object, required: true },
    dialogs: { type: Object, default: null },
});
const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }) : '');
const closed = computed(() => ({ done: `Xong lúc ${timeOf(props.task.completed_at)}`, cancelled: `Hủy: ${props.task.cancel_reason ?? ''}` })[props.task.status] ?? null);
const waitingMe = computed(() => props.task.can.accept && props.task.my_status === 'pending');
</script>

<template>
    <article class="app-panel tk-card" :class="[`is-${task.status}`, { 'is-waiting': waitingMe }]">
        <div class="tk-card-top">
            <span class="tk-time">{{ task.time ?? 'Chưa hẹn giờ' }}</span>
            <Tag v-if="task.late" value="Trễ hẹn" severity="danger" />
            <Tag :value="waitingMe ? 'Chờ bạn nhận' : task.status_label" :severity="TASK_SEVERITY[task.status]" />
        </div>
        <h3 class="tk-name"><Link :href="route('tasks.show', task.id)">{{ task.title }}<template v-if="task.customer_name">, {{ task.customer_name }}</template></Link></h3>
        <p v-if="task.address" class="tk-line"><i class="pi pi-map-marker" aria-hidden="true" /> <span>{{ task.address }}</span></p>
        <p v-if="task.customer_phone" class="tk-line"><i class="pi pi-phone" aria-hidden="true" /> <span>{{ formatPhone(task.customer_phone) }}</span></p>
        <p v-if="task.items.length" class="tk-line"><i class="pi pi-box" aria-hidden="true" /> <span>{{ task.items.map(itemText).join('; ') }}</span></p>
        <p v-if="task.note" class="tk-line"><i class="pi pi-comment" aria-hidden="true" /> <span>{{ task.note }}</span></p>
        <TaskStaffList :task="task" />
        <p class="tk-meta"><span>{{ task.code }}</span><span v-if="task.sale_code">{{ task.sale_code }}</span><span v-if="closed">{{ closed }}</span></p>
        <TaskButtons :task="task" :dialogs="dialogs" />
    </article>
</template>
