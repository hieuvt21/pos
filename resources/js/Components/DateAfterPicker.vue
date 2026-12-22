<script setup>
import { computed, ref, watch } from 'vue';
import DatePicker from 'primevue/datepicker';
import InputNumber from 'primevue/inputnumber';
import SelectButton from 'primevue/selectbutton';
import { addDays, daysBetween, longDate, parseYmd, toYmd } from '@/utils/date';

/**
 * Chọn một ngày theo 2 cách: chọn trên lịch, hoặc gõ "sau N ngày" (có nút nhanh 7 / 14 / 30 ngày) rồi tự tính ra ngày.
 * v-model là chuỗi 'YYYY-MM-DD' (hoặc null). Dòng dưới luôn hiện ngày đã chọn kèm thứ.
 *   <DateAfterPicker v-model="form.date" :today="today" idPrefix="lh" label="Ngày hẹn" required />
 */
const model = defineModel({ type: String, default: null });

const props = defineProps({
    today: { type: String, required: true }, // 'YYYY-MM-DD' theo server
    minDate: { type: String, default: null }, // mặc định = hôm nay
    maxDays: { type: Number, default: 730 }, // tối đa bao nhiêu ngày tới
    presets: { type: Array, default: () => [{ days: 7 }, { days: 14 }, { days: 30 }] }, // [{ days, label? }]
    initialMode: { type: String, default: 'date' }, // 'date' | 'days'
    idPrefix: { type: String, default: 'dap' },
    label: { type: String, default: 'Ngày' },
    required: { type: Boolean, default: false },
    invalid: { type: Boolean, default: false },
});

const MODES = [
    { value: 'date', label: 'Chọn ngày' },
    { value: 'days', label: 'Sau số ngày' },
];
const mode = ref(props.initialMode === 'days' ? 'days' : 'date');
const inputId = computed(() => `${props.idPrefix}-${mode.value === 'date' ? 'date' : 'days'}`);

const min = computed(() => parseYmd(props.minDate ?? props.today));
const max = computed(() => parseYmd(addDays(props.today, props.maxDays)));

const asDate = computed({
    get: () => parseYmd(model.value),
    set: (d) => (model.value = d ? toYmd(d) : null),
});

// Số ngày tính từ hôm nay; giữ riêng để ô số không nhảy khi đang gõ
const days = ref(model.value ? daysBetween(props.today, model.value) : null);
watch(model, (v) => {
    const d = v ? daysBetween(props.today, v) : null;
    if (d !== days.value) days.value = d;
});
function setDays(n) {
    if (n === null || n === undefined || n === '' || Number.isNaN(Number(n))) {
        days.value = null;
        model.value = null;
        return;
    }
    const v = Math.max(0, Math.min(props.maxDays, Math.trunc(Number(n))));
    days.value = v;
    model.value = addDays(props.today, v);
}

const presetList = computed(() => {
    const seen = new Set();
    return props.presets.filter((p) => p && p.days > 0 && !seen.has(p.days) && seen.add(p.days));
});

const result = computed(() => {
    if (!model.value) return '';
    const diff = daysBetween(props.today, model.value);
    const rel = diff === 0 ? 'hôm nay' : diff === 1 ? 'ngày mai' : diff > 1 ? `sau ${diff} ngày` : `${-diff} ngày trước`;
    return `${longDate(model.value)} (${rel})`;
});
</script>

<template>
    <div class="dap">
        <div class="dap-head">
            <label :for="inputId" class="dap-label">{{ label }}<span v-if="required" class="app-req" aria-hidden="true"> *</span></label>
            <SelectButton v-model="mode" :options="MODES" optionLabel="label" optionValue="value" :allowEmpty="false" size="small" :aria-label="`Cách chọn ${label.toLowerCase()}`" />
        </div>

        <DatePicker
            v-if="mode === 'date'"
            v-model="asDate"
            :inputId="inputId"
            :minDate="min"
            :maxDate="max"
            dateFormat="dd/mm/yy"
            placeholder="dd/mm/yyyy"
            showIcon
            :showOnFocus="false"
            fluid
            :aria-required="required || undefined"
            :invalid="invalid"
        />
        <template v-else>
            <div class="dap-days">
                <span>Sau</span>
                <InputNumber
                    :modelValue="days"
                    :inputId="inputId"
                    :min="0"
                    :max="maxDays"
                    :useGrouping="false"
                    showButtons
                    placeholder="0"
                    :aria-required="required || undefined"
                    :invalid="invalid"
                    @input="(e) => setDays(e.value)"
                    @update:modelValue="setDays"
                />
                <span>ngày</span>
            </div>
            <div v-if="presetList.length" class="dap-presets" role="group" aria-label="Chọn nhanh số ngày">
                <button
                    v-for="p in presetList"
                    :key="p.days"
                    type="button"
                    class="dap-chip"
                    :aria-pressed="days === p.days"
                    @click="setDays(p.days)"
                >
                    {{ p.label ?? `${p.days} ngày` }}
                </button>
            </div>
        </template>

        <p class="dap-result" aria-live="polite">
            <template v-if="result"><i class="pi pi-calendar" aria-hidden="true" /> {{ result }}</template>
        </p>
    </div>
</template>

<style>
.dap { display: flex; flex-direction: column; gap: var(--app-gap-btn); min-width: 0; }
.dap-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.4rem 0.75rem; }
.dap-label { font-weight: 500; }
.dap-days { display: flex; align-items: center; gap: var(--app-gap-btn); }
.dap-days .p-inputnumber { flex: 0 1 9rem; min-width: 0; }
.dap-days .p-inputnumber-input { width: 100%; min-width: 0; } /* ô số không tràn đè lên chữ "ngày" */
.dap-presets { display: flex; flex-wrap: wrap; gap: var(--app-gap-btn); }
.dap-chip { min-height: 2.4rem; padding: 0.35rem 0.85rem; border: 1px solid var(--app-line); border-radius: 999px; background: rgba(255, 255, 255, 0.7); color: var(--app-text); font: inherit; font-size: 0.88rem; cursor: pointer; }
.dap-chip:hover { background: #fff; }
.dap-chip[aria-pressed='true'] { border-color: var(--app-primary); background: var(--app-primary-soft); color: var(--app-primary); font-weight: 600; }
.dap-chip:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.dap-result { margin: 0; min-height: 1.3rem; display: flex; align-items: center; gap: 0.4rem; color: var(--app-primary); font-weight: 600; font-size: 0.9rem; }
@media (max-width: 1023px) {
    .dap-chip { min-height: 2.75rem; }
}
</style>
