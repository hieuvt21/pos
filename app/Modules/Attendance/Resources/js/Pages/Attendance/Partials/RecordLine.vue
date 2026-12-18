<script setup>
import { computed } from 'vue';
import Tag from 'primevue/tag';
import { formatYmd } from '@/utils/date';
import { PLACE_ICON, PLACE_SEVERITY, duration, mapUrl, meters, num } from '../attendance';

/**
 * Một lượt chấm công: giờ vào → ra, nơi bấm (địa chỉ + link bản đồ), muộn / về sớm / giờ làm, nửa công, trạng thái.
 * Dùng ở trang Chấm công, Theo ngày, Bảng công.
 */
const props = defineProps({
    record: { type: Object, required: true },
    showName: { type: Boolean, default: false },
    showDate: { type: Boolean, default: false },
    showHistory: { type: Boolean, default: false },
});

const r = computed(() => props.record);
const rejected = computed(() => r.value.status === 'rejected');

const ACTION_LABEL = {
    reject: 'Từ chối',
    restore: 'Bỏ từ chối',
    confirm: 'Xác nhận',
    place: 'Đổi nơi làm việc',
    edit: 'Sửa giờ',
    manual: 'Quản lý thêm công',
    request: 'Duyệt yêu cầu sửa',
};
const CHANGE_LABEL = { in: 'Giờ vào', out: 'Giờ ra', shift: 'Ca', place: 'Nơi làm việc', workday: 'Công', status: 'Trạng thái' };
const VALUE_TEXT = {
    place: { office: 'Tại cửa hàng', away: 'Công tác', unknown: 'Chưa rõ vị trí' },
    status: { valid: 'Hợp lệ', rejected: 'Bị từ chối' },
};
const valueText = (k, v) => (VALUE_TEXT[k] ? VALUE_TEXT[k][v] : k === 'workday' && v != null ? num(v) : v) ?? 'trống';
const changeText = (k, [a, b]) => `${CHANGE_LABEL[k] ?? k}: ${valueText(k, a)} → ${valueText(k, b)}`;
const SOURCE_TAG = { manual: 'Quản lý thêm', request: 'Theo yêu cầu sửa' };
</script>

<template>
    <div class="cc-rec" :class="{ 'is-rejected': rejected }">
        <div class="cc-rec-main">
            <p v-if="showName || showDate" class="cc-rec-who">
                <strong v-if="showName">{{ r.user_name }}</strong>
                <span v-if="showDate">{{ formatYmd(r.date) }}</span>
            </p>
            <p class="cc-rec-time">
                <span v-if="r.shift_name" class="cc-rec-shift">{{ r.shift_name }}</span>
                <span class="cc-rec-at">
                    <i class="pi pi-sign-in" aria-hidden="true" /><span class="app-sr">Vào</span>{{ r.in.at }}
                </span>
                <template v-if="r.mode !== 'daily'">
                    <i class="pi pi-arrow-right cc-rec-arrow" aria-hidden="true" />
                    <span v-if="r.out" class="cc-rec-at">
                        <i class="pi pi-sign-out" aria-hidden="true" /><span class="app-sr">Ra</span>{{ r.out.at }}<small v-if="r.out.next_day"> (hôm sau)</small>
                    </span>
                    <span v-else class="cc-rec-at is-empty">{{ r.state === 'missing_out' ? 'chưa chấm ra' : 'đang trong ca' }}</span>
                </template>
                <span v-if="r.worked_minutes != null" class="cc-rec-dur">· {{ duration(r.worked_minutes) }}</span>
                <span v-if="r.workday != null && r.mode !== 'daily'" class="cc-rec-dur">· {{ num(r.workday) }} công</span>
            </p>

            <p class="cc-rec-tags">
                <Tag :severity="PLACE_SEVERITY[r.place]" :value="r.place_label" :icon="PLACE_ICON[r.place]" />
                <Tag v-if="rejected" severity="danger" value="Bị từ chối" />
                <Tag v-else-if="r.state === 'missing_out'" severity="danger" value="Quên chấm ra" />
                <Tag v-else-if="r.state === 'open'" severity="info" value="Đang trong ca" />
                <Tag v-if="r.late_minutes > 0" severity="warn" :value="`Muộn ${duration(r.late_minutes)}`" />
                <Tag v-if="r.half && !rejected" severity="warn" value="Nửa công" />
                <Tag v-if="r.early_minutes > 0" severity="warn" :value="`Về sớm ${duration(r.early_minutes)}`" />
                <Tag v-if="SOURCE_TAG[r.source]" severity="secondary" :value="SOURCE_TAG[r.source]" />
            </p>

            <ul class="cc-rec-points">
                <li v-for="p in [r.in, r.out].filter(Boolean)" :key="p === r.in ? 'in' : 'out'">
                    <span v-if="p !== r.in" class="cc-rec-pt">Lúc ra:</span>
                    <span v-if="p.distance != null">{{ p === r.in ? 'Cách' : 'cách' }} cửa hàng {{ meters(p.distance) }}</span>
                    <span v-else-if="r.source !== 'self'">{{ p === r.in ? 'Quản lý ghi' : 'quản lý ghi' }}</span>
                    <span v-else>{{ p === r.in ? 'Không có vị trí' : 'không có vị trí' }}</span>
                    <span v-if="p.accuracy != null" class="cc-muted"> (sai số {{ meters(p.accuracy) }})</span>
                    <a v-if="p.lat != null" :href="mapUrl(p.lat, p.lng)" target="_blank" rel="noopener" class="cc-map">
                        <i class="pi pi-map" aria-hidden="true" /> Bản đồ
                    </a>
                    <span v-if="p.address && (p.lat != null || p.place === 'office')" class="cc-rec-addr"><i class="pi pi-map-marker" aria-hidden="true" /> {{ p.address }}</span>
                    <span v-if="p.note" class="cc-rec-note">“{{ p.note }}”</span>
                </li>
            </ul>

            <p v-if="r.review_note" class="cc-rec-review">
                <i class="pi pi-comment" aria-hidden="true" /> {{ rejected ? 'Lý do từ chối' : 'Quản lý ghi' }}: {{ r.review_note }}
            </p>

            <details v-if="showHistory && r.history?.length" class="cc-rec-history">
                <summary>Lịch sử sửa ({{ r.history.length }})</summary>
                <ul>
                    <li v-for="(h, i) in r.history" :key="i">
                        <strong>{{ h.at.slice(8, 10) }}/{{ h.at.slice(5, 7) }} {{ h.at.slice(11) }}</strong> · {{ h.by }} · {{ ACTION_LABEL[h.action] ?? h.action }}
                        <template v-if="h.requested_by"> của {{ h.requested_by }}</template>
                        <span v-if="h.note">: {{ h.note }}</span>
                        <span v-for="(v, k) in h.changes ?? {}" :key="k" class="cc-muted"> · {{ changeText(k, v) }}</span>
                    </li>
                </ul>
            </details>
        </div>
        <div v-if="$slots.actions" class="cc-rec-actions">
            <slot name="actions" />
        </div>
    </div>
</template>
