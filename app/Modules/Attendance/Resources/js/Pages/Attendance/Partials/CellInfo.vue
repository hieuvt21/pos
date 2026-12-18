<script setup>
import { computed } from 'vue';
import Button from 'primevue/button';
import { formatYmd } from '@/utils/date';
import { PLACE_ICON, PLACE_LABEL, WEEKDAY_SHORT, duration, editText, mapUrl } from '../attendance';

/**
 * Chi tiết một ô ngày trên Bảng công: giờ, nơi chấm từng lần bấm (địa chỉ, khoảng cách, bản đồ), muộn / về sớm, lý do sửa,
 * yêu cầu đang chờ, nút Chi tiết và Sửa. Dùng chung cho khung nổi (máy tính) và khung trượt (điện thoại, máy tính bảng).
 */
const props = defineProps({
    sel: { type: Object, required: true }, // { row, day, cell, absent }
    canManage: { type: Boolean, default: false },
    editLabel: { type: String, default: '' }, // rỗng = không sửa được ngày này
});
const emit = defineEmits(['detail', 'edit']);

const cell = computed(() => props.sel.cell);
const locked = computed(() => !!props.sel.row.lock?.locked);
const tags = computed(() => {
    const c = cell.value;
    if (!c) return [];
    return [
        c.away && { text: 'Công tác', cls: 'is-away' },
        c.half && { text: 'Nửa công' },
        c.unknown && { text: 'Chưa rõ vị trí' },
        c.missing_out && { text: 'Quên chấm ra', cls: 'is-bad' },
        c.open && { text: 'Đang trong ca' },
        c.rejected && { text: 'Bị từ chối', cls: 'is-bad' },
    ].filter(Boolean);
});
</script>

<template>
    <div class="cc-pop-body">
        <p class="cc-pop-title">
            <strong>{{ sel.row.name }}</strong>
            <span>{{ WEEKDAY_SHORT[sel.day.weekday] }} {{ formatYmd(sel.day.date) }}</span>
        </p>
        <p v-if="sel.day.closed" class="cc-muted cc-pop-line">Cửa hàng nghỉ{{ sel.day.holiday ? `: ${sel.day.holiday}` : '' }}</p>

        <ul v-if="cell?.recs?.length" class="cc-pop-recs">
            <li v-for="x in cell.recs" :key="x.id" :class="{ 'is-rejected': x.rejected }">
                <p class="cc-pop-time">
                    <template v-if="x.shift_name">{{ x.shift_name }}: </template>
                    <template v-if="x.mode === 'daily'">Chấm công lúc <strong>{{ x.in }}</strong></template>
                    <template v-else>Vào <strong>{{ x.in }}</strong> · Ra <strong>{{ x.out ?? '…' }}</strong></template>
                    <span v-if="x.rejected" class="is-bad"> (bị từ chối)</span>
                    <span v-if="x.late" class="is-bad"> · muộn {{ duration(x.late) }}</span>
                    <span v-if="x.early" class="is-bad"> · về sớm {{ duration(x.early) }}</span>
                </p>
                <ul v-if="x.points.length" class="cc-pop-points" aria-label="Nơi chấm công">
                    <li v-for="pt in x.points" :key="pt.kind" :class="`is-${pt.place}`">
                        <i :class="PLACE_ICON[pt.place]" aria-hidden="true" />
                        <span>
                            <template v-if="x.points.length > 1">{{ pt.kind === 'in' ? 'Vào: ' : 'Ra: ' }}</template>{{ PLACE_LABEL[pt.place]
                            }}<template v-if="pt.distance">, cách cửa hàng {{ pt.distance }}</template>
                            <small v-if="pt.address">{{ pt.address }}</small>
                            <a v-if="pt.lat != null && pt.lng != null" :href="mapUrl(pt.lat, pt.lng)" target="_blank" rel="noopener" class="cc-map">
                                <i class="pi pi-map" aria-hidden="true" /> Bản đồ
                            </a>
                        </span>
                    </li>
                </ul>
            </li>
        </ul>
        <p v-else-if="sel.absent" class="cc-pop-line is-bad">Vắng: không chấm công.</p>
        <p v-else class="cc-muted cc-pop-line">Chưa chấm công.</p>

        <p v-if="tags.length" class="cc-pop-tags">
            <span v-for="t in tags" :key="t.text" class="cc-pop-tag" :class="t.cls">{{ t.text }}</span>
        </p>
        <ul v-if="cell?.edits?.length" class="cc-pop-edits" aria-label="Lý do sửa">
            <li v-for="(e, k) in cell.edits" :key="k"><span class="cc-dot is-inline" aria-hidden="true" /> {{ editText(e) }}</li>
        </ul>
        <p v-if="cell?.pending" class="cc-pop-pending">
            <span class="cc-ring" aria-hidden="true" />
            Chờ duyệt: {{ cell.pending.check_in }}{{ cell.pending.check_out ? ` → ${cell.pending.check_out}` : '' }} · “{{ cell.pending.reason }}”
        </p>
        <p v-if="locked" class="cc-muted cc-pop-line">
            <i class="pi pi-lock" aria-hidden="true" /> Tháng đã chốt công{{ canManage ? '. Mở chốt ở khung Chi tiết.' : ', không sửa được nữa.' }}
        </p>
        <div class="cc-pop-actions">
            <Button v-if="cell?.count || cell?.pending || (canManage && locked)" label="Chi tiết" icon="pi pi-list" size="small" text @click="emit('detail')" />
            <Button v-if="editLabel" :label="editLabel" icon="pi pi-pencil" size="small" @click="emit('edit')" />
        </div>
    </div>
</template>
