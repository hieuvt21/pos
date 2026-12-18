<script setup>
import { useFeatures } from '@/composables/useFeatures';
import HelpTip from './HelpTip.vue';

/**
 * Icon (i) đặt cạnh giá: hoa hồng nhân viên không hiện thẳng ra danh sách (khách có thể nhìn màn hình),
 * rê chuột (máy tính) hoặc chạm (máy tính bảng, điện thoại) vào icon mới hiện.
 *   <CommissionTip :rows="[{ label: 'Hoa hồng bán', value: '100.000 ₫', note: '5% giá gói' }]" />
 * Mỗi dòng: `label`, `value` (chữ đã định dạng), `note` (tùy chọn, dòng nhỏ dưới).
 * Tự ẩn khi cửa hàng tắt Hoa hồng nhân viên.
 */
defineProps({
    rows: { type: Array, required: true },
    title: { type: String, default: 'Hoa hồng nhân viên' },
});

const { on } = useFeatures();
</script>

<template>
    <HelpTip v-if="on('commission')" label="Xem hoa hồng" icon="pi pi-info-circle" hover>
        <strong class="cm-tip-title">{{ title }}</strong>
        <dl class="cm-tip">
            <div v-for="(r, i) in rows" :key="i">
                <dt>{{ r.label }}<small v-if="r.note">{{ r.note }}</small></dt>
                <dd>{{ r.value }}</dd>
            </div>
        </dl>
    </HelpTip>
</template>

<style>
.cm-tip-title { display: block; margin-bottom: 0.35rem; font-weight: 700; }
.cm-tip { display: grid; gap: 0.3rem; min-width: 13rem; margin: 0; }
.cm-tip > div { display: flex; align-items: baseline; justify-content: space-between; gap: 0.75rem; }
.cm-tip dt { color: var(--app-muted); }
.cm-tip dt small { display: block; font-size: 0.78rem; }
.cm-tip dd { margin: 0; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--app-primary); white-space: nowrap; }
</style>
