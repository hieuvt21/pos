<script setup>
import { nextTick, ref } from 'vue';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import { useMoney } from '@/composables/useMoney';

/**
 * Danh sách linh kiện (tên, số lượng cho một bộ) và ô tìm để thêm. Dùng cho linh kiện cố định và linh kiện của từng lựa chọn.
 * v-model: [{ product_id, code, name, unit, allow_decimal, on_hand, cost_price, qty }]
 */
const parts = defineModel({ type: Array, required: true });
const props = defineProps({
    productId: { type: Number, default: null }, // sản phẩm đang sửa, không tự làm linh kiện của chính nó
    label: { type: String, required: true }, // tên cho trình đọc màn hình
    addLabel: { type: String, default: 'Thêm linh kiện' },
    errorKey: { type: String, required: true }, // assembly.components | assembly.groups.0.options.1.components
    errors: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['picked']);

const { money } = useMoney();
const query = ref('');
const suggestions = ref([]);
const adding = ref(false);
const finder = ref(null);
const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });

async function search(e) {
    try {
        const res = await fetch(route('assembled_products.components', { q: e.query, ignore: props.productId ?? undefined }), {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        const rows = res.ok ? await res.json() : [];
        suggestions.value = rows.filter((r) => !parts.value.some((p) => p.product_id === r.product_id));
    } catch {
        suggestions.value = [];
    }
}
function add(row) {
    parts.value = [...parts.value, { ...row, qty: 1 }];
    emit('picked', row);
    nextTick(() => {
        query.value = '';
        adding.value = false;
    });
}
const remove = (i) => (parts.value = parts.value.filter((_, n) => n !== i));
function openFinder() {
    adding.value = true;
    nextTick(() => finder.value?.$el?.querySelector('input')?.focus());
}
// Bỏ dở mà chưa gõ gì thì thu lại thành nút
function onBlur() {
    if (!query.value) adding.value = false;
}
const stockText = (p) => (p.on_hand === null || p.on_hand === undefined ? 'không quản lý tồn' : `tồn ${nf.format(p.on_hand)}`);
</script>

<template>
    <div class="ae-parts" role="group" :aria-label="label">
        <div v-for="(p, i) in parts" :key="p.product_id" class="ae-part">
            <div class="ae-part-name">
                <span>{{ p.name }}</span>
                <small>{{ p.code }} · {{ stockText(p) }}</small>
            </div>
            <InputNumber
                v-model="p.qty"
                class="ae-qty"
                :min="0"
                :maxFractionDigits="p.allow_decimal ? 3 : 0"
                locale="vi-VN"
                :suffix="p.unit ? ` ${p.unit}` : undefined"
                :aria-label="`Số lượng ${p.name}`"
                :input-props="{ inputmode: 'decimal' }"
                :invalid="!!errors[`${errorKey}.${i}`]"
            />
            <Button type="button" icon="pi pi-times" text rounded severity="secondary" :aria-label="`Bỏ ${p.name}`" @click="remove(i)" />
            <small v-if="errors[`${errorKey}.${i}`]" class="field-error ae-wide">{{ errors[`${errorKey}.${i}`] }}</small>
        </div>

        <AutoComplete
            v-if="adding"
            ref="finder"
            v-model="query"
            :suggestions="suggestions"
            optionLabel="name"
            placeholder="Tìm tên hoặc mã linh kiện"
            :aria-label="addLabel"
            data-nocap
            completeOnFocus
            :overlayStyle="{ width: 0 }"
            fluid
            @complete="search"
            @item-select="(e) => add(e.value)"
            @blur="onBlur"
        >
            <template #option="{ option }">
                <div class="ae-opt">
                    <span>{{ option.name }} <small>{{ option.code }}</small></span>
                    <small>{{ stockText(option) }}<template v-if="option.cost_price"> · vốn {{ money(option.cost_price) }}</template></small>
                </div>
            </template>
            <template #empty>Không có sản phẩm nào khớp.</template>
        </AutoComplete>
        <button v-else type="button" class="ae-add" @click="openFinder"><i class="pi pi-plus" aria-hidden="true" /> {{ addLabel }}</button>
        <small v-if="errors[errorKey]" class="field-error">{{ errors[errorKey] }}</small>
    </div>
</template>
