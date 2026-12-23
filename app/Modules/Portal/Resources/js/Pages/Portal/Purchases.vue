<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Tag from 'primevue/tag';
import AppDialog from '@/Components/AppDialog.vue';
import AppPaginator from '@/Components/AppPaginator.vue';
import { useMoney } from '@/composables/useMoney';
import './portal.css';

const props = defineProps({
    sales: { type: Object, required: true }, // phân trang
    debt: { type: Number, default: 0 },
    debtEntries: { type: Array, default: () => [] },
});
const { money } = useMoney();

const onPage = (e) => router.get(route('portal.purchases'), { page: e.page + 1 }, { preserveState: true });
const qtyFormat = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const qty = (n) => qtyFormat.format(n);

/* ---------- Chi tiết hóa đơn (tải khi bấm) ---------- */
const open = ref(false);
const sale = ref(null);
const failed = ref(false);
let seq = 0;
async function show(s) {
    const mine = ++seq;
    sale.value = s; // hiện phần đã có trước, chi tiết tới sau
    failed.value = false;
    open.value = true;
    try {
        const res = await fetch(route('portal.purchases.show', s.id), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!res.ok) throw new Error(String(res.status));
        const data = await res.json();
        if (mine === seq) sale.value = data;
    } catch {
        if (mine === seq) failed.value = true;
    }
}
const severity = (s) => (s === 'completed' ? 'success' : 'warn');
</script>

<template>
    <Head title="Mua hàng" />

    <h1 class="pt-h1">Mua hàng</h1>

    <section v-if="debt !== 0 || debtEntries.length" class="app-panel pt-card" aria-labelledby="pt-debt">
        <div class="pt-headrow">
            <h2 id="pt-debt">Công nợ</h2>
            <strong class="pt-num" :class="{ 'pt-late': debt > 0 }" style="font-size: 1.2rem">{{ money(debt) }}</strong>
        </div>
        <details v-if="debtEntries.length" class="pt-more" style="margin-top: var(--app-gap-sm)">
            <summary>Lịch sử công nợ <i class="pi pi-chevron-down" aria-hidden="true" /></summary>
            <ul class="pt-rows">
                <li v-for="e in debtEntries" :key="e.id">
                    <div>
                        <strong>{{ e.label }}</strong>
                        <p class="pt-sub">{{ e.date }}</p>
                    </div>
                    <div style="text-align: right">
                        <span class="pt-num">{{ money(Math.abs(e.amount)) }}</span>
                        <p class="pt-sub">Còn nợ {{ money(e.balance) }}</p>
                    </div>
                </li>
            </ul>
        </details>
    </section>

    <section class="app-panel" aria-label="Hóa đơn">
        <p v-if="!sales.data.length" class="app-cards-empty">Bạn chưa có hóa đơn nào.</p>
        <button v-for="s in sales.data" :key="s.id" type="button" class="pt-sale" aria-haspopup="dialog" @click="show(s)">
            <span>
                <strong>{{ s.code }}</strong>
                <span class="pt-sub">{{ s.sold_at }}</span>
                <span class="pt-sale-items">{{ s.items }}</span>
            </span>
            <span>
                <strong class="pt-num">{{ money(s.total) }}</strong>
                <Tag v-if="s.status !== 'completed'" :value="s.status_label" :severity="severity(s.status)" />
                <span v-if="s.debt_amount > 0" class="pt-sub pt-late">Ghi nợ {{ money(s.debt_amount) }}</span>
            </span>
        </button>
        <AppPaginator :first="(sales.current_page - 1) * sales.per_page" :rows="sales.per_page" :total="sales.total" :sizes="[]" @page="onPage" />
    </section>

    <AppDialog v-model:visible="open" :header="`Hóa đơn ${sale?.code ?? ''}`" :focusFirst="false" :style="{ width: '32rem' }" :breakpoints="{ '640px': '96vw' }">
        <template v-if="sale">
            <div class="pt-headrow">
                <p class="pt-sub">{{ sale.sold_at }}</p>
                <Tag :value="sale.status_label" :severity="severity(sale.status)" />
            </div>
            <p v-if="failed" class="field-error" role="alert">Không tải được chi tiết. Vui lòng thử lại.</p>
            <p v-else-if="!sale.lines" class="pt-sub">Đang tải…</p>
            <template v-else>
                <ul class="pt-lines">
                    <li v-for="(l, i) in sale.lines" :key="i">
                        <div>
                            <strong>{{ l.name }}</strong>
                            <span v-if="l.options" class="pt-sub">{{ l.options }}</span>
                            <span class="pt-sub">{{ qty(l.quantity) }}{{ l.unit ? ` ${l.unit}` : '' }} × {{ money(l.unit_price) }}<template v-if="l.discount_amount > 0">, giảm {{ money(l.discount_amount) }}</template></span>
                            <span v-if="l.returned_qty > 0" class="pt-sub pt-late">Đã trả {{ qty(l.returned_qty) }}</span>
                        </div>
                        <span class="pt-num">{{ money(l.unit_price * l.quantity - l.discount_amount) }}</span>
                    </li>
                </ul>
                <dl class="pt-sum">
                    <div v-if="sale.tier_discount > 0"><dt>Giảm hạng {{ sale.tier_name }}</dt><dd>−{{ money(sale.tier_discount) }}</dd></div>
                    <div v-if="sale.discount_amount > 0"><dt>Giảm giá hóa đơn</dt><dd>−{{ money(sale.discount_amount) }}</dd></div>
                    <div v-if="sale.tax_total > 0"><dt>Thuế</dt><dd>{{ money(sale.tax_total) }}</dd></div>
                    <div v-if="sale.rounding_amount !== 0"><dt>Làm tròn</dt><dd>{{ money(sale.rounding_amount) }}</dd></div>
                    <div class="is-total"><dt>Tổng tiền</dt><dd>{{ money(sale.total) }}</dd></div>
                    <div v-for="(p, i) in sale.payments" :key="i"><dt>{{ p.label }}</dt><dd>{{ money(p.amount) }}</dd></div>
                    <div v-if="sale.debt_amount > 0"><dt>Ghi nợ</dt><dd class="pt-late">{{ money(sale.debt_amount) }}</dd></div>
                    <div v-if="sale.returned_total > 0"><dt>Đã hoàn tiền hàng trả</dt><dd>{{ money(sale.returned_total) }}</dd></div>
                </dl>
            </template>
        </template>
    </AppDialog>
</template>
