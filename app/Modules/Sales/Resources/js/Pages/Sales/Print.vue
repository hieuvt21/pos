<script setup>
import { onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import { formatPhone } from '@/utils/phone';
import './sales.css';

/** Bản in hóa đơn khổ 80mm. Trang riêng (không dùng AppLayout) để in sạch; `?auto=1` tự mở hộp thoại in. */
const props = defineProps({
    sale: { type: Object, required: true },
    store: { type: Object, default: () => ({}) },
    auto: { type: Boolean, default: false },
});

const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const vnd = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 2 });
const money = (n) => vnd.format(n ?? 0);
const when = new Date(props.sale.sold_at).toLocaleString('vi-VN');

const doPrint = () => window.print();

onMounted(() => {
    if (props.auto) setTimeout(() => window.print(), 300);
});
</script>

<template>
    <Head :title="`Hóa đơn ${sale.code}`" />

    <div class="rc-page">
        <div class="rc-actions">
            <button type="button" @click="doPrint">In hóa đơn</button>
        </div>

        <article class="rc">
            <img v-if="store.logo_url" :src="store.logo_url" alt="" class="rc-logo" />
            <h1>{{ store.name || 'Cửa hàng' }}</h1>
            <p v-if="store.address" class="rc-center">{{ store.address }}</p>
            <p v-if="store.phone" class="rc-center">ĐT: {{ formatPhone(store.phone) }}</p>
            <hr />
            <p class="rc-center rc-name">HÓA ĐƠN BÁN HÀNG</p>
            <p class="rc-center">{{ sale.code }} · {{ when }}</p>
            <p v-if="sale.customer_name" class="rc-center">Khách: {{ sale.customer_name }}</p>
            <p v-if="sale.seller" class="rc-center">NV: {{ sale.seller }}</p>
            <hr />

            <table>
                <thead>
                    <tr>
                        <th>Mặt hàng</th>
                        <th class="r">SL</th>
                        <th class="r">T.tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in sale.lines" :key="l.id">
                        <td>
                            <span class="rc-name">{{ l.name }}</span>
                            <span v-if="l.options" class="rc-sub">{{ l.options }}</span>
                            <span class="rc-sub">
                                {{ money(l.unit_price) }}<template v-if="l.discount_amount + l.invoice_discount > 0"> · giảm {{ money(l.discount_amount + l.invoice_discount) }}</template>
                            </span>
                        </td>
                        <td class="r">{{ nf.format(l.quantity) }}</td>
                        <td class="r">{{ money(l.line_total) }}</td>
                    </tr>
                </tbody>
            </table>
            <hr />

            <div class="rc-row"><span>Tạm tính</span><span>{{ money(sale.gross_total - sale.line_discount_total) }}</span></div>
            <div v-if="sale.tier_discount > 0" class="rc-row"><span>Giảm hạng {{ sale.tier_name }}</span><span>-{{ money(sale.tier_discount) }}</span></div>
            <div v-if="sale.discount_amount > 0" class="rc-row"><span>Giảm giá</span><span>-{{ money(sale.discount_amount) }}</span></div>
            <div v-if="sale.tax_total > 0" class="rc-row"><span>Thuế</span><span>{{ money(sale.tax_total) }}</span></div>
            <div v-if="sale.rounding_amount !== 0" class="rc-row"><span>Làm tròn</span><span>{{ money(sale.rounding_amount) }}</span></div>
            <div class="rc-row rc-total"><span>TỔNG CỘNG</span><span>{{ money(sale.total) }}</span></div>
            <div v-for="p in sale.payments" :key="p.method" class="rc-row"><span>{{ p.label }}</span><span>{{ money(p.amount) }}</span></div>
            <div v-if="sale.change_amount > 0" class="rc-row"><span>Tiền thừa</span><span>{{ money(sale.change_amount) }}</span></div>
            <div v-if="sale.debt_amount > 0" class="rc-row"><span>Ghi nợ</span><span>{{ money(sale.debt_amount) }}</span></div>
            <hr />
            <p class="rc-center">Cảm ơn quý khách!</p>
        </article>
    </div>
</template>
