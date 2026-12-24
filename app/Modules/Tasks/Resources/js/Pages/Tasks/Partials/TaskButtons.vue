<script setup>
import { computed } from 'vue';
import Button from 'primevue/button';
import { mapsUrl } from '@/utils/tasks';

/** Hàng nút của một việc: việc chính (Nhận việc / Hoàn thành) đứng đầu. `full` = trang chi tiết, đủ nút của người giao. */
const props = defineProps({
    task: { type: Object, required: true },
    dialogs: { type: Object, default: null }, // ref của TaskDialogs
    full: { type: Boolean, default: false },
});
const busy = computed(() => props.dialogs?.busy === props.task.id);
const open = computed(() => !['done', 'cancelled'].includes(props.task.status));
const contact = computed(() => (props.full || open.value) && (props.task.customer_phone || props.task.address));
const any = computed(() => contact.value || Object.entries(props.task.can).some(([k, v]) => v && (props.full || !['cancel', 'reopen'].includes(k))));
</script>

<template>
    <div v-if="any" class="tk-actions">
        <Button v-if="task.can.accept" :label="task.my_status === 'declined' ? 'Nhận lại việc' : 'Nhận việc'" icon="pi pi-check" :outlined="task.my_status === 'declined'" :loading="busy" class="tk-main-btn" @click="dialogs.accept(task)" />
        <Button v-if="task.can.complete && task.my_status === 'accepted'" label="Hoàn thành" icon="pi pi-check-circle" :disabled="busy" class="tk-main-btn" @click="dialogs.complete(task)" />
        <Button v-if="task.can.edit && task.status === 'declined'" label="Chọn người khác" icon="pi pi-user-edit" class="tk-main-btn" @click="dialogs.edit(task)" />

        <a v-if="contact && task.customer_phone" :href="`tel:${task.customer_phone}`" class="p-button p-button-secondary p-button-outlined tk-link"><i class="pi pi-phone" aria-hidden="true" /> Gọi khách</a>
        <a v-if="contact && task.address" :href="mapsUrl(task.address)" target="_blank" rel="noopener noreferrer" class="p-button p-button-secondary p-button-outlined tk-link"><i class="pi pi-map-marker" aria-hidden="true" /> Chỉ đường</a>

        <Button v-if="task.can.complete && task.my_status !== 'accepted' && (full || !task.can.accept)" label="Hoàn thành" icon="pi pi-check-circle" severity="secondary" outlined :disabled="busy" @click="dialogs.complete(task)" />
        <Button v-if="task.can.edit && !(task.status === 'declined')" :label="full ? 'Sửa việc' : 'Sửa'" icon="pi pi-pencil" severity="secondary" outlined :disabled="busy" @click="dialogs.edit(task)" />
        <Button v-if="full && task.can.reopen" label="Mở lại việc" icon="pi pi-replay" severity="secondary" outlined :loading="busy" @click="dialogs.reopen(task)" />
        <Button v-if="task.can.decline" label="Từ chối" severity="danger" text :disabled="busy" @click="dialogs.decline(task)" />
        <Button v-if="task.can.give_back" label="Trả lại việc" severity="danger" text :disabled="busy" @click="dialogs.giveBack(task)" />
        <Button v-if="full && task.can.cancel" label="Hủy việc" icon="pi pi-times" severity="danger" text :disabled="busy" @click="dialogs.cancel(task)" />
    </div>
</template>
