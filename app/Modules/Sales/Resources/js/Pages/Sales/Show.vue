<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import AppLayout from '@/Layouts/AppLayout.vue';
import SaleDetail from './Partials/SaleDetail.vue';
import './sales.css';

const props = defineProps({
    sale: { type: Object, required: true },
    returns: { type: Array, default: () => [] },
    canReturn: { type: Boolean, default: false },
});

const statusLabel = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };
const canReturnMore = computed(() => props.canReturn && props.sale.status !== 'returned' && props.sale.lines.some((l) => l.type !== 'package'));
const goReturn = () => router.visit(route('sales.return', props.sale.id));
const print = () => window.open(route('sales.print', { sale: props.sale.id, auto: 1 }), '_blank', 'noopener');
// Về đúng danh sách đang lọc (trang Hóa đơn ghi lại địa chỉ vào sessionStorage)
function back() {
    const saved = sessionStorage.getItem('pos.sales.list');
    router.visit(saved && saved.startsWith('/sales') ? saved : route('sales.index'));
}
</script>

<template>
    <Head :title="`Hóa đơn ${sale.code}`" />

    <AppLayout :title="`Hóa đơn ${sale.code}`">
        <div class="app-panel sl-doc">
            <header class="sl-doc-head">
                <div class="sl-doc-title">
                    <h2>{{ sale.code }}</h2>
                    <Tag v-if="statusLabel[sale.status]" :value="statusLabel[sale.status]" severity="info" />
                    <Tag v-if="sale.debt_amount > 0" value="Có ghi nợ" severity="warn" />
                    <Tag v-else value="Đã thanh toán" severity="success" />
                </div>
                <div class="sl-doc-actions">
                    <Button v-if="canReturnMore" icon="pi pi-undo" label="Trả hàng" severity="warn" outlined @click="goReturn" />
                    <Button icon="pi pi-print" label="In hóa đơn" outlined @click="print" />
                    <Button icon="pi pi-arrow-left" label="Về danh sách" severity="secondary" text @click="back" />
                </div>
            </header>

            <SaleDetail :sale="sale" :returns="returns" />
        </div>
    </AppLayout>
</template>
