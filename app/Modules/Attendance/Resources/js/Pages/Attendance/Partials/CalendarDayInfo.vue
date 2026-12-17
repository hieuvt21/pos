<script setup>
import Button from 'primevue/button';
import { longDate } from '@/utils/date';
import { editText } from '../attendance';
import RecordLine from './RecordLine.vue';
import RequestItem from './RequestItem.vue';

/**
 * Chi tiết một ngày trên lịch tháng (trang Chấm công): các lượt chấm (giờ, nơi chấm, khoảng cách, địa chỉ, bản đồ,
 * trễ / về sớm), lý do sửa, yêu cầu sửa của ngày đó (đang chờ thì có nút Hủy) và nút Sửa / Xin sửa.
 * Dùng chung cho khung nổi khi rê chuột (máy tính) và khung trượt từ dưới lên (điện thoại, máy tính bảng).
 */
defineProps({
    day: { type: Object, required: true }, // một ô của month.days (server tính trạng thái)
    records: { type: Array, default: () => [] }, // các lượt của ngày (dạng đầy đủ, như RecordLine cần)
    requests: { type: Array, default: () => [] }, // yêu cầu sửa giờ của tôi trong ngày
    editLabel: { type: String, default: '' }, // 'Sửa' / 'Xin sửa'; rỗng = không sửa được ngày này
    locked: { type: Boolean, default: false }, // tháng đã chốt công: không sửa / xin sửa được
    showTitle: { type: Boolean, default: true },
});
const emit = defineEmits(['edit']);
</script>

<template>
    <div class="cc-dayinfo">
        <p class="cc-dayinfo-title">
            <strong v-if="showTitle">{{ longDate(day.date) }}</strong>
            <span class="cc-dayinfo-state" :class="`is-${day.state}`">{{ day.label }}</span>
            <span v-if="day.holiday" class="cc-dayinfo-state is-off">Lễ: {{ day.holiday }}</span>
            <span v-if="day.away" class="cc-dayinfo-state is-away">Công tác</span>
        </p>

        <RecordLine v-for="r in records" :key="r.id" :record="r" />
        <p v-if="!records.length" class="cc-muted cc-dayinfo-empty">
            {{ day.state === 'absent' ? 'Không chấm công ngày này.' : day.state === 'off' ? 'Cửa hàng nghỉ, không cần chấm công.' : 'Chưa có lượt chấm công.' }}
        </p>

        <ul v-if="day.edits.length" class="cc-pop-edits" aria-label="Lý do sửa">
            <li v-for="(e, i) in day.edits" :key="i"><i class="pi pi-pencil" aria-hidden="true" /> {{ editText(e) }}</li>
        </ul>

        <RequestItem v-for="q in requests" :key="q.id" :request="q" own />

        <p v-if="locked" class="cc-dayinfo-lock"><i class="pi pi-lock" aria-hidden="true" /> Tháng đã chốt công, không sửa được nữa.</p>
        <div v-else-if="editLabel" class="cc-dayinfo-actions">
            <Button :label="editLabel" icon="pi pi-pencil" size="small" @click="emit('edit')" />
        </div>
    </div>
</template>
