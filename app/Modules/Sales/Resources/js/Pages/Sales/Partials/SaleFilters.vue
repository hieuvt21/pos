<script setup>
import { ref, watch } from 'vue';
import AutoComplete from 'primevue/autocomplete';
import Select from 'primevue/select';
import { useFeatures } from '@/composables/useFeatures';
import { formatPhone } from '@/utils/phone';

/**
 * Các ô lọc của trang Hóa đơn. v-model là đối tượng bộ lọc:
 * { seller, customer, customer_label, item, item_label, type, method, status } (customer = id | 'walkin', item = 'type:id').
 * Mỗi lần đổi phát ra bản mới (trang quyết định áp dụng ngay hay đợi bấm "Xem kết quả").
 */
const props = defineProps({
    modelValue: { type: Object, required: true },
    options: { type: Object, required: true }, // { staff: [{id,name}], methods: [{value,label}] }
    canReport: { type: Boolean, default: false },
    stacked: { type: Boolean, default: false }, // điện thoại: xếp dọc, hiện nhãn
    idPrefix: { type: String, default: 'sf' },
});
const emit = defineEmits(['update:modelValue']);

const { on } = useFeatures();
const TYPES = [
    { value: 'product', label: 'Sản phẩm' },
    { value: 'service', label: 'Dịch vụ' },
    ...(on('packages') ? [{ value: 'package', label: 'Combo / liệu trình' }] : []),
];
const STATUSES = [
    { value: 'debt', label: 'Có ghi nợ' },
    { value: 'returned', label: 'Có trả hàng' },
];
const TYPE_TAG = { product: 'Sản phẩm', service: 'Dịch vụ', package: 'Gói' };
const WALKIN = { id: 'walkin', name: 'Khách lẻ', phone: null, hint: 'Hóa đơn không chọn khách' };

const set = (patch) => emit('update:modelValue', { ...props.modelValue, ...patch });

/* ---- Ô chọn có gợi ý (khách, mặt hàng) ---- */
const custOf = (v) => (v.customer ? { id: v.customer, name: v.customer_label || '' } : null);
const itemOf = (v) => (v.item ? { key: v.item, name: v.item_label || '' } : null);
const cust = ref(custOf(props.modelValue));
const item = ref(itemOf(props.modelValue));
watch(
    () => [props.modelValue.customer, props.modelValue.customer_label],
    () => (cust.value = custOf(props.modelValue)),
);
watch(
    () => [props.modelValue.item, props.modelValue.item_label],
    () => (item.value = itemOf(props.modelValue)),
);

const custSug = ref([]);
const itemSug = ref([]);
let seq = 0;
async function lookup(kind, q) {
    const mine = ++seq;
    try {
        const res = await fetch(route('sales.lookup', { kind, q }), { headers: { Accept: 'application/json' } });
        const data = res.ok ? await res.json() : [];
        return mine === seq ? data : null;
    } catch {
        return null;
    }
}
async function searchCustomers(e) {
    const q = (e.query || '').trim();
    const walkin = q === '' || 'khách lẻ'.includes(q.toLowerCase()) ? [WALKIN] : [];
    if (q === '') {
        custSug.value = walkin;
        return;
    }
    const data = await lookup('customer', q);
    if (data) custSug.value = [...walkin, ...data];
}
async function searchItems(e) {
    const q = (e.query || '').trim();
    if (q === '') {
        itemSug.value = [];
        return;
    }
    const data = await lookup('item', q);
    if (data) itemSug.value = data;
}

const pickCustomer = (e) => set({ customer: e.value.id, customer_label: e.value.name });
const pickItem = (e) => set({ item: e.value.key, item_label: e.value.name });
// Xóa hết chữ trong ô (hoặc bấm ×) = bỏ lọc
function onCustInput(v) {
    if ((v === null || v === '') && props.modelValue.customer) set({ customer: null, customer_label: null });
}
function onItemInput(v) {
    if ((v === null || v === '') && props.modelValue.item) set({ item: null, item_label: null });
}
</script>

<template>
    <div class="sf" :class="{ 'is-stacked': stacked }">
        <div v-if="canReport" class="sf-field">
            <label :for="`${idPrefix}-seller`" :class="stacked ? 'sf-label' : 'app-sr'">Nhân viên</label>
            <Select
                :modelValue="modelValue.seller"
                :inputId="`${idPrefix}-seller`"
                :options="options.staff"
                optionLabel="name"
                optionValue="id"
                placeholder="Nhân viên"
                filter
                filterPlaceholder="Tìm nhân viên"
                showClear
                fluid
                @update:modelValue="(v) => set({ seller: v ?? null })"
            />
        </div>

        <div class="sf-field">
            <label :for="`${idPrefix}-customer`" :class="stacked ? 'sf-label' : 'app-sr'">Khách hàng</label>
            <AutoComplete
                v-model="cust"
                :inputId="`${idPrefix}-customer`"
                :suggestions="custSug"
                optionLabel="name"
                placeholder="Khách hàng"
                :minLength="1"
                :delay="250"
                dropdown
                forceSelection
                showClear
                fluid
                autocomplete="off"
                @complete="searchCustomers"
                @item-select="pickCustomer"
                @clear="set({ customer: null, customer_label: null })"
                @update:modelValue="onCustInput"
            >
                <template #option="{ option }">
                    <div class="sf-opt">
                        <strong>{{ option.name }}</strong>
                        <small v-if="option.phone">{{ formatPhone(option.phone) }}<template v-if="option.code"> · {{ option.code }}</template></small>
                        <small v-else-if="option.hint">{{ option.hint }}</small>
                    </div>
                </template>
            </AutoComplete>
        </div>

        <div class="sf-field">
            <label :for="`${idPrefix}-item`" :class="stacked ? 'sf-label' : 'app-sr'">Mặt hàng</label>
            <AutoComplete
                v-model="item"
                :inputId="`${idPrefix}-item`"
                :suggestions="itemSug"
                optionLabel="name"
                placeholder="Mặt hàng đã bán"
                :minLength="1"
                :delay="250"
                forceSelection
                showClear
                fluid
                autocomplete="off"
                @complete="searchItems"
                @item-select="pickItem"
                @clear="set({ item: null, item_label: null })"
                @update:modelValue="onItemInput"
            >
                <template #option="{ option }">
                    <div class="sf-opt">
                        <strong>{{ option.name }}</strong>
                        <small><span class="sd-type" :class="`is-${option.type}`">{{ TYPE_TAG[option.type] }}</span><template v-if="option.code"> {{ option.code }}</template></small>
                    </div>
                </template>
                <template #empty>Không thấy mặt hàng nào đã bán.</template>
            </AutoComplete>
        </div>

        <div class="sf-field">
            <label :for="`${idPrefix}-type`" :class="stacked ? 'sf-label' : 'app-sr'">Loại hàng</label>
            <Select
                :modelValue="modelValue.type"
                :inputId="`${idPrefix}-type`"
                :options="TYPES"
                optionLabel="label"
                optionValue="value"
                placeholder="Loại hàng"
                showClear
                fluid
                @update:modelValue="(v) => set({ type: v ?? null })"
            />
        </div>

        <div class="sf-field">
            <label :for="`${idPrefix}-method`" :class="stacked ? 'sf-label' : 'app-sr'">Thanh toán</label>
            <Select
                :modelValue="modelValue.method"
                :inputId="`${idPrefix}-method`"
                :options="options.methods"
                optionLabel="label"
                optionValue="value"
                placeholder="Thanh toán"
                showClear
                fluid
                @update:modelValue="(v) => set({ method: v ?? null })"
            />
        </div>

        <div class="sf-field">
            <label :for="`${idPrefix}-status`" :class="stacked ? 'sf-label' : 'app-sr'">Trạng thái</label>
            <Select
                :modelValue="modelValue.status"
                :inputId="`${idPrefix}-status`"
                :options="STATUSES"
                optionLabel="label"
                optionValue="value"
                placeholder="Trạng thái"
                showClear
                fluid
                @update:modelValue="(v) => set({ status: v ?? null })"
            />
        </div>
    </div>
</template>
