<script setup>
import { useMoney } from '@/composables/useMoney';
import { KINDS, fmtQty, kindOf } from '../pos';

/**
 * Các mặt hàng để chọn ở trang Bán hàng. `mode` = cards (thẻ có ảnh) | list (mỗi mặt hàng một dòng, không ảnh).
 * Giá luôn nằm bên phải. Bấm một mặt hàng thì phát `add`.
 */
const props = defineProps({
    items: { type: Array, default: () => [] },
    mode: { type: String, default: 'cards' },
    inCart: { type: Map, required: true }, // "loại:id" → số lượng đang có trong đơn
    defaultImages: { type: Object, default: () => ({}) },
});
defineEmits(['add']);

const { money } = useMoney();
const kind = (item) => KINDS[kindOf(item)];
// Ảnh riêng của mặt hàng, không có thì ảnh mặc định của loại, không có nữa thì biểu tượng
const imageOf = (item) => item.image_url || props.defaultImages?.[kindOf(item)] || null;
const has = (item) => (props.inCart.get(`${item.type}:${item.id}`) || 0) > 0;
const soldOut = (item) => item.track_stock && item.on_hand <= 0;
const priceText = (item) => (item.price === null ? 'Chưa có giá' : money(item.price));
</script>

<template>
    <div v-if="mode === 'list'" class="pos-rows">
        <button
            v-for="item in items"
            :key="item.type + item.id"
            type="button"
            class="pos-item"
            :class="{ 'is-in': has(item), 'is-off': item.price === null }"
            :aria-label="`Thêm ${item.name}, ${priceText(item)}`"
            @click="$emit('add', item)"
        >
            <i :class="['pi', has(item) ? 'pi-check' : kind(item).icon]" class="pos-item-icon" :data-kind="kindOf(item)" aria-hidden="true" />
            <span class="pos-item-name">
                {{ item.name }}
                <small>{{ kind(item).label }}<template v-if="item.type === 'package'"> · {{ item.validity_label ? `Hạn ${item.validity_label}` : 'Không hạn' }}</template></small>
            </span>
            <small v-if="soldOut(item)" class="pos-item-stock pos-low">Hết hàng</small>
            <small v-else-if="item.track_stock" class="pos-item-stock pos-card-stock" :class="{ low: item.min_stock && item.on_hand <= item.min_stock }">Còn {{ fmtQty(item.on_hand) }}</small>
            <strong class="pos-item-price">{{ priceText(item) }}</strong>
        </button>
    </div>

    <div v-else class="pos-grid">
        <article v-for="item in items" :key="item.type + item.id" class="pos-card" :class="{ 'is-in': has(item), 'is-off': item.price === null }">
            <button type="button" class="pos-card-hit" :aria-label="`Thêm ${item.name}, ${priceText(item)}`" @click="$emit('add', item)">
                <span class="pos-card-img" :class="{ 'is-icon': !imageOf(item) }" :data-kind="kindOf(item)">
                    <img v-if="imageOf(item)" :src="imageOf(item)" alt="" loading="lazy" />
                    <i v-else :class="['pi', kind(item).icon]" aria-hidden="true" />
                    <span v-if="soldOut(item)" class="pos-card-flag">Hết hàng</span>
                </span>
                <span class="pos-card-kind" :data-kind="kindOf(item)">
                    {{ kind(item).label }}
                    <b v-if="item.track_stock && item.on_hand > 0" class="pos-card-stock" :class="{ low: item.min_stock && item.on_hand <= item.min_stock }">· Còn {{ fmtQty(item.on_hand) }}</b>
                    <template v-if="item.type === 'package'">· {{ item.validity_label ? `Hạn ${item.validity_label}` : 'Không hạn' }}</template>
                </span>
                <span class="pos-card-name">{{ item.name }}</span>
                <strong class="pos-card-price">{{ priceText(item) }}</strong>
            </button>
            <i v-if="has(item)" class="pi pi-check pos-card-tick" aria-label="Đã thêm vào đơn" />
        </article>
    </div>
</template>
