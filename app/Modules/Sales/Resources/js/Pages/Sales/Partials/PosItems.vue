<script setup>
import { useMoney } from '@/composables/useMoney';
import { hasPriceRange } from '@/utils/assembly';
import { KINDS, fmtQty, initialsOf, kindOf } from '../pos';

/**
 * Các mặt hàng để chọn ở trang Bán hàng. `mode` = cards (thẻ ảnh to) | list (mỗi mặt hàng một dòng, ảnh nhỏ).
 * Giá luôn nằm bên phải. Chưa có ảnh thì hiện chữ cái đầu của tên. Bấm một mặt hàng thì phát `add`.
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
// Ảnh riêng của mặt hàng, không có thì ảnh mặc định của loại, không có nữa thì chữ cái đầu của tên
const imageOf = (item) => item.image_url || props.defaultImages?.[kindOf(item)] || null;
const count = (item) => props.inCart.get(`${item.type}:${item.id}`) || 0; // số lượng đang có trong đơn
const soldOut = (item) => item.track_stock && item.on_hand <= 0;
const stockLow = (item) => !!item.min_stock && item.on_hand <= item.min_stock;
const priceText = (item) => (item.price === null ? 'Chưa có giá' : `${item.assembly && hasPriceRange(item.assembly) ? 'Từ ' : ''}${money(item.price)}`);
const limitText = (item) => (item.type !== 'package' ? '' : item.validity_label || 'Không hạn');
const label = (item) => `Thêm ${item.name}, ${priceText(item)}${count(item) ? `, trong đơn có ${fmtQty(count(item))}` : ''}`;
</script>

<template>
    <div v-if="mode === 'list'" class="pos-rows">
        <button
            v-for="item in items"
            :key="item.type + item.id"
            type="button"
            class="pos-item"
            :class="{ 'is-in': count(item), 'is-off': item.price === null }"
            :aria-label="label(item)"
            @click="$emit('add', item)"
        >
            <span class="pos-item-pic" :data-kind="kindOf(item)">
                <img v-if="imageOf(item)" :src="imageOf(item)" alt="" loading="lazy" />
                <span v-else aria-hidden="true">{{ initialsOf(item.name) }}</span>
                <b v-if="count(item)" class="pos-n" aria-hidden="true">{{ fmtQty(count(item)) }}</b>
            </span>
            <span class="pos-item-name">
                {{ item.name }}
                <small>
                    {{ kind(item).label }}<template v-if="limitText(item)"> · {{ limitText(item) }}</template>
                    <template v-if="item.track_stock">
                        · <b v-if="soldOut(item)" class="pos-low">Hết hàng</b><b v-else class="pos-stock" :class="{ low: stockLow(item) }">Còn {{ fmtQty(item.on_hand) }}</b>
                    </template>
                </small>
            </span>
            <strong class="pos-item-price">{{ priceText(item) }}</strong>
        </button>
    </div>

    <div v-else class="pos-grid">
        <button
            v-for="item in items"
            :key="item.type + item.id"
            type="button"
            class="pos-card"
            :class="{ 'is-in': count(item), 'is-off': item.price === null }"
            :aria-label="label(item)"
            @click="$emit('add', item)"
        >
            <span class="pos-card-img" :data-kind="kindOf(item)">
                <img v-if="imageOf(item)" :src="imageOf(item)" alt="" loading="lazy" />
                <span v-else class="pos-card-init" aria-hidden="true">{{ initialsOf(item.name) }}</span>
                <b v-if="count(item)" class="pos-n" aria-hidden="true">{{ fmtQty(count(item)) }}</b>
                <span class="pos-card-kind" :data-kind="kindOf(item)">
                    <i :class="['pi', kind(item).icon]" aria-hidden="true" />{{ kind(item).label }}<em v-if="item.validity_label">· {{ item.validity_label }}</em>
                </span>
                <span v-if="soldOut(item)" class="pos-card-flag">Hết hàng</span>
            </span>
            <span class="pos-card-body">
                <span class="pos-card-name">{{ item.name }}</span>
                <span class="pos-card-foot">
                    <small v-if="item.track_stock && !soldOut(item)" class="pos-stock" :class="{ low: stockLow(item) }">Còn {{ fmtQty(item.on_hand) }}</small>
                    <strong class="pos-card-price">{{ priceText(item) }}</strong>
                </span>
            </span>
        </button>
    </div>
</template>
