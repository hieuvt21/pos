<script setup>
import { Link } from '@inertiajs/vue3';

/** Hóa đơn tự bán trong một ngày của nhật ký (SellerJournal::list). Không hiện số tiền. */
defineProps({
    rows: { type: Array, required: true }, // [{ id, code, time, customer_name, items }]
    total: { type: Number, required: true }, // số hóa đơn thật của ngày, nhiều hơn số dòng khi quá giới hạn
    link: { type: Boolean, default: false }, // người xem có quyền Xem hóa đơn
});
</script>

<template>
    <ul class="tj-sales">
        <li v-for="s in rows" :key="s.id">
            <component :is="link ? Link : 'div'" :href="link ? route('sales.show', s.id) : undefined" class="tj-sale">
                <b>{{ s.time }}</b>
                <span>{{ s.items }}<small>{{ s.code }} · {{ s.customer_name || 'Khách lẻ' }}</small></span>
            </component>
        </li>
    </ul>
    <p v-if="total > rows.length" class="app-desc">Còn {{ total - rows.length }} hóa đơn nữa. Xem đủ ở trang Hóa đơn.</p>
</template>
