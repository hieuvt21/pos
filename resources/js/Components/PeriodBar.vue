<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import DatePicker from 'primevue/datepicker';
import HelpTip from '@/Components/HelpTip.vue';
import { parseYmd, toYmd } from '@/utils/date';

/**
 * Dải nút chọn kỳ (Hôm nay / Hôm qua / 7 ngày / Tháng này / Tháng trước / Tự chọn / Mọi ngày), dùng chung cho
 * trang Cửa hàng và trang Hóa đơn. Server tính khoảng ngày bằng `Core\Support\Period`.
 * Phát sự kiện `change` với { period, from?, to? }; trang tự gọi router.
 */
const props = defineProps({
    period: { type: Object, required: true }, // { key, from, to } (key 'all' = mọi ngày, không có from/to)
    presets: { type: Array, default: () => ['today', 'yesterday', '7d', 'month', 'last_month', 'custom'] },
    today: { type: String, required: true }, // 'YYYY-MM-DD'
    maxDays: { type: Number, default: 366 },
    idPrefix: { type: String, default: 'period' },
});
const emit = defineEmits(['change']);

const LABELS = { today: 'Hôm nay', yesterday: 'Hôm qua', '7d': '7 ngày', month: 'Tháng này', last_month: 'Tháng trước', custom: 'Tự chọn', all: 'Mọi ngày' };

const showCustom = ref(props.period.key === 'custom');
const range = ref(props.period.key === 'custom' ? [parseYmd(props.period.from), parseYmd(props.period.to)] : null);
const maxDate = computed(() => parseYmd(props.today));

watch(
    () => props.period.key,
    (k) => (showCustom.value = k === 'custom'),
);

const isOn = (key) => (key === 'custom' ? showCustom.value : !showCustom.value && props.period.key === key);

// Điện thoại: dải nút cuộn ngang, đưa nút đang chọn vào tầm nhìn
const box = ref(null);
function revealChip() {
    nextTick(() => {
        const el = box.value;
        const on = el?.querySelector('.is-on');
        if (el && on && el.scrollWidth > el.clientWidth) el.scrollLeft = on.offsetLeft - el.offsetLeft - 8;
    });
}
onMounted(revealChip);
watch(showCustom, revealChip);

function pick(key) {
    if (key === 'custom') {
        // Điền sẵn kỳ đang xem (nếu có) để chỉnh tiếp
        if (!range.value && props.period.from && props.period.to) range.value = [parseYmd(props.period.from), parseYmd(props.period.to)];
        showCustom.value = true;
        return;
    }
    showCustom.value = false;
    emit('change', { period: key });
}

function onRange(value) {
    if (Array.isArray(value) && value[0] && value[1]) {
        emit('change', { period: 'custom', from: toYmd(value[0]), to: toYmd(value[1]) });
    }
}
</script>

<template>
    <div class="app-period">
        <div ref="box" class="app-chips" role="group" aria-label="Chọn kỳ">
            <button
                v-for="key in presets"
                :key="key"
                type="button"
                class="app-chip"
                :class="{ 'is-on': isOn(key) }"
                :aria-pressed="isOn(key)"
                @click="pick(key)"
            >
                {{ LABELS[key] }}
            </button>
        </div>
        <div v-if="showCustom" class="app-period-custom">
            <label :for="`${idPrefix}-range`" class="app-sr">Từ ngày đến ngày</label>
            <DatePicker
                v-model="range"
                :inputId="`${idPrefix}-range`"
                selectionMode="range"
                hideOnRangeSelection
                :manualInput="false"
                :maxDate="maxDate"
                dateFormat="dd/mm/yy"
                placeholder="Từ ngày – đến ngày"
                showIcon
                iconDisplay="input"
                fluid
                @update:modelValue="onRange"
            />
            <HelpTip label="Giới hạn kỳ tự chọn">Chọn ngày bắt đầu rồi ngày kết thúc, tối đa {{ maxDays }} ngày, không quá hôm nay.</HelpTip>
        </div>
    </div>
</template>
