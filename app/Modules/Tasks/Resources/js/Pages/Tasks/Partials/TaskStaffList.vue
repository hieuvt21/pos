<script setup>
import { STAFF_ICON } from '@/utils/tasks';

// Những người trong một việc, dạng nhãn nhỏ (thẻ ở danh sách). Việc đã xong thì chỉ hiện người thật sự đã làm.
defineProps({ task: { type: Object, required: true } });
</script>

<template>
    <ul class="tk-staff" aria-label="Người làm">
        <li v-for="(s, i) in task.status === 'done' ? task.staff.filter((x) => x.worked) : task.staff" :key="i" :class="`is-${task.status === 'done' ? 'accepted' : s.status}`">
            <i :class="task.status === 'done' ? 'pi pi-check-circle' : STAFF_ICON[s.status]" aria-hidden="true" />
            {{ s.name }}<span v-if="task.status !== 'done'" class="app-sr">: {{ s.label }}</span>
        </li>
    </ul>
</template>
