<script setup>
import { computed, nextTick, ref } from 'vue';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputNumber from 'primevue/inputnumber';
import InputText from 'primevue/inputtext';
import RadioButton from 'primevue/radiobutton';
import SelectButton from 'primevue/selectbutton';
import HelpTip from '@/Components/HelpTip.vue';
import { useMoney } from '@/composables/useMoney';
import { configurations, extraPrice, partsCost, partsOf, setsLeft } from '@/utils/assembly';
import PartList from './PartList.vue';

/**
 * Khai báo cấu tạo của sản phẩm ghép: linh kiện cố định, các nhóm lựa chọn (giống khai báo biến thể) và bảng giá từng cấu hình.
 * v-model: công thức như utils/assembly.js; nhóm và lựa chọn mới mang id âm tạm thời, server cấp id thật khi lưu.
 */
const recipe = defineModel({ type: Object, required: true });
const props = defineProps({
    productId: { type: Number, default: null },
    basePrice: { type: Number, default: 0 },
    canCost: { type: Boolean, default: false },
    unit: { type: String, default: 'bộ' },
    errors: { type: Object, default: () => ({}) },
});

const { money, config } = useMoney();
const decimals = computed(() => Number(config.value.decimals) || 0);
const KINDS = [
    { value: false, label: 'Chọn một' },
    { value: true, label: 'Chọn nhiều' },
];
const nextId = () => Math.min(0, ...recipe.value.groups.flatMap((g) => [g.id, ...g.options.map((o) => o.id)])) - 1;

function addGroup(multiple) {
    const id = nextId();
    recipe.value.groups.push({ id, name: '', multiple, required: !multiple, options: [newOption(id - 1, !multiple)] });
    focusName(id);
}
// Vừa thêm nhóm / lựa chọn thì đưa con trỏ vào ô tên để gõ luôn
const root = ref();
const focusName = (id) => nextTick(() => root.value?.querySelector(`[data-name="${id}"]`)?.focus());
const newOption = (id, isDefault = false) => ({ id, name: '', price: null, is_default: isDefault, components: [] });
function addOption(g) {
    const id = nextId();
    g.options.push(newOption(id, !g.multiple && g.required && !g.options.some((o) => o.is_default)));
    focusName(id);
}
function removeOption(g, i) {
    const [gone] = g.options.splice(i, 1);
    if (gone.is_default && !g.multiple && g.required && g.options.length) g.options[0].is_default = true;
}
const move = (list, i, step) => list.splice(i + step, 0, ...list.splice(i, 1));
function setKind(g, multiple) {
    g.multiple = multiple;
    if (!multiple) setDefault(g, g.options.find((o) => o.is_default));
}
// Nhóm chọn một: chỉ một lựa chọn được chọn sẵn
const setDefault = (g, option) => g.options.forEach((o) => (o.is_default = o === option));
// Chưa đặt tên lựa chọn thì lấy tên linh kiện
const onPicked = (o, part) => {
    if (!o.name.trim()) o.name = part.name.slice(0, 100);
};
const err = (key) => props.errors[`assembly.${key}`];

/* ---------- Bảng giá các cấu hình ---------- */
const SHOWN = 12;
const all = computed(() => configurations(recipe.value));
const rows = computed(() =>
    all.value.slice(0, SHOWN).map((c) => {
        const parts = partsOf(recipe.value, c.picks);
        const price = (props.basePrice || 0) + extraPrice(recipe.value, c.picks);
        const cost = partsCost(parts);
        return { key: c.picks.join('-'), label: c.label || 'Bộ tiêu chuẩn', price, cost, profit: price - cost, sets: setsLeft(parts) };
    }),
);
const extras = computed(() => recipe.value.groups.filter((g) => g.multiple).flatMap((g) => g.options.filter((o) => o.name).map((o) => ({ id: o.id, name: o.name, price: Number(o.price) || 0, cost: partsCost(partsOf({ components: o.components, groups: [] }, [])) }))));
const hasParts = computed(() => recipe.value.components.length || recipe.value.groups.some((g) => g.options.length));
</script>

<template>
    <section ref="root" class="pr-section ae" aria-labelledby="ae-title">
        <h3 id="ae-title" class="pr-section-title">
            Cấu tạo sản phẩm
            <HelpTip>
                Khi bán, hệ thống trừ kho các linh kiện khai ở đây. Linh kiện là sản phẩm thường đã có trong danh sách; linh kiện không bán lẻ thì tắt "Đang bán" ở sản phẩm đó, vẫn dùng để ghép được.
            </HelpTip>
        </h3>
        <small v-if="errors.assembly" class="field-error ae-error" role="alert">{{ errors.assembly }}</small>

        <div class="ae-box">
            <h4 class="ae-sub">Linh kiện cố định <HelpTip>Bộ nào cũng có, khách không chọn. Ví dụ: vật liệu lọc, ống nối. Số lượng tính cho một bộ.</HelpTip></h4>
            <PartList v-model="recipe.components" label="Linh kiện cố định" :productId="productId" errorKey="assembly.components" :errors="errors" />
        </div>

        <div v-for="(g, gi) in recipe.groups" :key="g.id" class="ae-box" role="group" :aria-label="`Nhóm lựa chọn ${g.name || gi + 1}`">
            <div class="ae-group-head">
                <div class="ae-group-name">
                    <InputText v-model="g.name" :data-name="g.id" :placeholder="g.multiple ? 'Tên nhóm, ví dụ: Phụ kiện' : 'Tên nhóm, ví dụ: Loại cột'" aria-label="Tên nhóm lựa chọn" maxlength="100" fluid :invalid="!!err(`groups.${gi}.name`)" />
                    <small v-if="err(`groups.${gi}.name`)" class="field-error">{{ err(`groups.${gi}.name`) }}</small>
                </div>
                <span class="ae-tools">
                    <Button v-if="gi > 0" type="button" icon="pi pi-arrow-up" text rounded severity="secondary" aria-label="Đưa nhóm lên trên" title="Đưa lên trên" @click="move(recipe.groups, gi, -1)" />
                    <Button type="button" icon="pi pi-trash" text rounded severity="danger" :aria-label="`Xóa nhóm ${g.name || gi + 1}`" title="Xóa nhóm" @click="recipe.groups.splice(gi, 1)" />
                </span>
            </div>
            <div class="ae-group-kind">
                <SelectButton :modelValue="g.multiple" :options="KINDS" optionLabel="label" optionValue="value" :allowEmpty="false" aria-label="Kiểu chọn" @update:modelValue="(v) => setKind(g, v)" />
                <span class="ae-check"><Checkbox v-model="g.required" :inputId="`ae-req-${g.id}`" binary /><label :for="`ae-req-${g.id}`">Bắt buộc chọn</label></span>
            </div>

            <ul class="ae-options">
                <li v-for="(o, oi) in g.options" :key="o.id" class="ae-option">
                    <div class="ae-option-main">
                        <label class="ae-default" :title="'Chọn sẵn khi bán'">
                            <Checkbox v-if="g.multiple" v-model="o.is_default" binary :aria-label="`Chọn sẵn ${o.name}`" />
                            <RadioButton v-else :modelValue="o.is_default" :value="true" :name="`ae-def-${g.id}`" :aria-label="`Chọn sẵn ${o.name}`" @click="setDefault(g, o)" />
                            <small>Chọn sẵn</small>
                        </label>
                        <div class="ae-option-name">
                            <InputText v-model="o.name" :data-name="o.id" placeholder="Tên lựa chọn" :aria-label="`Tên lựa chọn ${oi + 1}`" maxlength="100" fluid :invalid="!!err(`groups.${gi}.options.${oi}.name`)" />
                            <small v-if="err(`groups.${gi}.options.${oi}.name`)" class="field-error">{{ err(`groups.${gi}.options.${oi}.name`) }}</small>
                        </div>
                        <div class="ae-option-price">
                            <InputNumber
                                v-model="o.price"
                                :min="0"
                                :maxFractionDigits="decimals"
                                locale="vi-VN"
                                prefix="+ "
                                placeholder="+ giá cộng thêm"
                                :aria-label="`Giá cộng thêm của ${o.name || `lựa chọn ${oi + 1}`}`"
                                :input-props="{ inputmode: 'numeric' }"
                                fluid
                                :invalid="!!err(`groups.${gi}.options.${oi}.price`)"
                            />
                            <small v-if="err(`groups.${gi}.options.${oi}.price`)" class="field-error">{{ err(`groups.${gi}.options.${oi}.price`) }}</small>
                        </div>
                        <Button type="button" class="ae-option-x" icon="pi pi-trash" text rounded severity="danger" :aria-label="`Xóa lựa chọn ${o.name || oi + 1}`" :disabled="g.options.length === 1" @click="removeOption(g, oi)" />
                    </div>
                    <PartList v-model="o.components" :label="`Linh kiện của ${o.name || 'lựa chọn'}`" :productId="productId" :errorKey="`assembly.groups.${gi}.options.${oi}.components`" :errors="errors" addLabel="Linh kiện trừ kho" @picked="(p) => onPicked(o, p)" />
                </li>
            </ul>
            <small v-if="err(`groups.${gi}.options`)" class="field-error">{{ err(`groups.${gi}.options`) }}</small>
            <button type="button" class="ae-add" @click="addOption(g)"><i class="pi pi-plus" aria-hidden="true" /> Thêm lựa chọn</button>
        </div>

        <div class="app-btnrow">
            <Button type="button" icon="pi pi-plus" label="Nhóm chọn một" severity="secondary" outlined @click="addGroup(false)" />
            <Button type="button" icon="pi pi-plus" label="Nhóm chọn nhiều" severity="secondary" outlined @click="addGroup(true)" />
            <HelpTip>Chọn một: khách lấy đúng một loại, ví dụ Loại cột, Loại van. Chọn nhiều: khách lấy thêm tùy ý, ví dụ khung đỡ, mái che.</HelpTip>
        </div>

        <div v-if="hasParts" class="ae-box ae-prices">
            <h4 class="ae-sub">Giá từng cấu hình</h4>
            <ul>
                <li v-for="r in rows" :key="r.key">
                    <span class="ae-price-name">
                        {{ r.label }}
                        <small>
                            <template v-if="r.sets !== null">ghép được {{ r.sets }} {{ unit }}</template>
                            <template v-if="canCost && r.cost > 0">{{ r.sets !== null ? ' · ' : '' }}vốn {{ money(r.cost) }} · <span :class="{ 'ae-loss': r.profit < 0 }">{{ r.profit < 0 ? 'lỗ' : 'lãi' }} {{ money(Math.abs(r.profit)) }}</span></template>
                        </small>
                    </span>
                    <strong>{{ money(r.price) }}</strong>
                </li>
            </ul>
            <p v-if="all.length > rows.length" class="app-desc">và {{ all.length - rows.length }} cấu hình khác.</p>
            <template v-if="extras.length">
                <h4 class="ae-sub ae-extra">Chọn thêm</h4>
                <ul>
                    <li v-for="e in extras" :key="e.id">
                        <span class="ae-price-name">{{ e.name }}<small v-if="canCost && e.cost > 0">vốn {{ money(e.cost) }}</small></span>
                        <strong>+{{ money(e.price) }}</strong>
                    </li>
                </ul>
            </template>
        </div>
    </section>
</template>

<style>
.ae { display: flex; flex-direction: column; gap: var(--app-gap-md); }
.ae > .pr-section-title { margin-bottom: 0; }
.ae-error { font-size: 0.88rem; }
.ae-box { display: flex; flex-direction: column; gap: var(--app-gap-sm); padding: var(--app-gap-md); border: 1px solid var(--app-line); border-radius: 14px; background: var(--app-fill, rgba(20, 35, 42, 0.025)); }
.ae-sub { display: flex; align-items: center; margin: 0; font-size: 0.92rem; font-weight: 600; }
.ae-group-head { display: flex; align-items: flex-start; gap: var(--app-gap-xs); }
.ae-group-name { flex: 1; min-width: 0; }
.ae-group-name .p-inputtext { font-weight: 600; }
.ae-tools { flex: none; display: flex; }
.ae-group-kind { display: flex; flex-wrap: wrap; align-items: center; gap: var(--app-gap-xs) var(--app-gap-md); }
.ae-check { display: inline-flex; align-items: center; gap: 0.5rem; min-height: 2.75rem; }
.ae-options { display: flex; flex-direction: column; gap: var(--app-gap-sm); margin: 0; padding: 0; list-style: none; }
.ae-option { display: flex; flex-direction: column; gap: var(--app-gap-xs); padding: var(--app-gap-sm); border: 1px solid var(--app-line); border-radius: 12px; background: #fff; }
.ae-option-main { display: grid; grid-template-columns: auto minmax(0, 1.5fr) minmax(0, 1fr) auto; align-items: start; gap: var(--app-gap-xs) var(--app-gap-sm); }
.ae-default { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.15rem; min-width: 3.4rem; min-height: 2.75rem; cursor: pointer; }
.ae-default small { color: var(--app-muted); font-size: 0.7rem; white-space: nowrap; }
.ae-parts { display: flex; flex-direction: column; gap: var(--app-gap-xs); min-width: 0; }
.ae-option .ae-parts { padding-left: calc(3.4rem + var(--app-gap-sm)); }
.ae-part { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: var(--app-gap-xs) var(--app-gap-sm); }
.ae-part-name { display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; font-size: 0.92rem; }
.ae-part-name small { color: var(--app-muted); font-size: 0.8rem; }
.ae-qty .p-inputnumber-input { width: 6.5rem; text-align: right; }
.ae-wide { grid-column: 1 / -1; }
.ae-add { align-self: flex-start; display: inline-flex; align-items: center; gap: 0.45rem; min-height: 2.75rem; padding: 0; border: 0; background: none; color: var(--app-primary); font: inherit; font-size: 0.92rem; font-weight: 600; cursor: pointer; }
.ae-add:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; border-radius: 6px; }
.ae-opt { display: flex; flex-direction: column; min-width: 0; white-space: normal; overflow-wrap: anywhere; } /* khung gợi ý rộng đúng bằng ô tìm (PrimeVue tự đặt min-width) */
.ae-opt small { color: var(--app-muted); }
.ae-prices ul { margin: 0; padding: 0; list-style: none; }
.ae-prices li { display: flex; align-items: center; justify-content: space-between; gap: var(--app-gap-md); padding: var(--app-gap-xs) 0; border-top: 1px solid var(--app-line); }
.ae-prices li:first-child { border-top: 0; }
.ae-prices strong { flex: none; font-variant-numeric: tabular-nums; }
.ae-price-name { display: flex; flex-direction: column; min-width: 0; overflow-wrap: anywhere; }
.ae-price-name small { color: var(--app-muted); font-size: 0.82rem; font-variant-numeric: tabular-nums; }
.ae-loss { color: #b91c1c; font-weight: 600; }
.ae-extra { padding-top: var(--app-gap-xs); }
@media (max-width: 560px) {
    .ae-box { padding: var(--app-gap-sm); }
    .ae-option-main { grid-template-columns: minmax(0, 1fr) auto; }
    .ae-option-name { grid-column: 1; grid-row: 1; }
    .ae-option-x { grid-column: 2; grid-row: 1; }
    .ae-option-price { grid-column: 1 / -1; grid-row: 2; }
    .ae-default { grid-column: 1 / -1; grid-row: 3; flex-direction: row; justify-content: flex-start; gap: 0.5rem; }
    .ae-default small { font-size: 0.86rem; }
    .ae-option .ae-parts { padding-left: 0; }
}
</style>
