<script setup>
import { Link } from '@inertiajs/vue3';
import SaleTasks from '@/Components/SaleTasks.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { formatPhone } from '@/utils/phone';
import PackageUses from './PackageUses.vue';
import TypeTag from './TypeTag.vue';

// Nội dung một hóa đơn (dùng ở trang chi tiết và panel xem nhanh của trang Hóa đơn). Dữ liệu từ SaleService::detail.
defineProps({
    sale: { type: Object, required: true },
    returns: { type: Array, default: () => [] },
    compact: { type: Boolean, default: false }, // panel hẹp: thông tin chung xếp 1 cột
});

const { on } = useFeatures();
const { money } = useMoney();
const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const time = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' }) : '');
const discountText = (type, value) => (value > 0 ? (type === 'percent' ? `${nf.format(value)}%` : money(value)) : '');
</script>

<template>
    <div class="sd" :class="{ 'is-compact': compact }">
        <dl class="sd-facts">
            <div><dt>Thời gian</dt><dd>{{ time(sale.sold_at) }}</dd></div>
            <div>
                <dt>Khách hàng</dt>
                <dd>
                    <Link
                        v-if="sale.customer_id"
                        :href="route('sales.index', { customer: sale.customer_id, period: 'all' })"
                        class="sd-link"
                        title="Xem mọi hóa đơn của khách này"
                    >{{ sale.customer_name }}</Link>
                    <template v-else>{{ sale.customer_name || 'Khách lẻ' }}</template>
                    <small v-if="sale.customer_phone">{{ formatPhone(sale.customer_phone) }}</small>
                </dd>
            </div>
            <div><dt>Nhân viên bán</dt><dd>{{ sale.seller || '—' }}</dd></div>
            <div><dt>Thu ngân</dt><dd>{{ sale.cashier || '—' }}</dd></div>
            <div v-if="sale.note" class="sd-wide"><dt>Ghi chú</dt><dd>{{ sale.note }}</dd></div>
        </dl>

        <section aria-label="Mặt hàng">
            <h3 class="sd-title">Mặt hàng <small>{{ sale.lines.length }}</small></h3>
            <ul class="sd-lines">
                <li v-for="l in sale.lines" :key="l.id">
                    <div class="sd-line-main">
                        <strong>{{ l.name }}</strong>
                        <span v-if="l.options" class="sd-options">{{ l.options }}</span>
                        <small class="sd-meta">
                            <TypeTag :tag="l.tag" />
                            <span v-if="l.code">{{ l.code }}</span>
                            <span v-if="l.staff && on('commission')">{{ l.type === 'service' ? 'Thực hiện' : 'NV' }}: {{ l.staff }}</span>
                        </small>
                        <small>
                            {{ nf.format(l.quantity) }} {{ l.unit }} × {{ money(l.unit_price) }}
                            <span v-if="l.list_price !== null" class="sd-warn">(giá gốc {{ money(l.list_price) }})</span>
                            <template v-if="l.discount_amount + l.invoice_discount > 0">
                                · giảm {{ money(l.discount_amount + l.invoice_discount) }}<template v-if="discountText(l.discount_type, l.discount_value)"> ({{ discountText(l.discount_type, l.discount_value) }})</template>
                            </template>
                        </small>
                        <small v-if="l.returned_qty > 0" class="sd-warn">Đã trả {{ nf.format(l.returned_qty) }} {{ l.unit }}</small>
                        <details v-if="l.components?.length" class="sd-parts">
                            <summary>Linh kiện đã xuất kho ({{ l.components.length }})</summary>
                            <ul>
                                <li v-for="(c, i) in l.components" :key="i"><span>{{ c.name }}</span><span>{{ nf.format(c.quantity) }} {{ c.unit }}</span></li>
                            </ul>
                        </details>
                    </div>
                    <strong class="sd-num">{{ money(l.line_total) }}</strong>
                    <!-- Combo / liệu trình: các lượt khách đã sử dụng, bảo hành -->
                    <div v-if="l.package" class="sd-pkg">
                        <h4>Gói {{ l.package.code }} <span>{{ l.package.status_label }}</span></h4>
                        <PackageUses :uses="l.package.uses" />
                    </div>
                </li>
            </ul>
        </section>

        <dl class="sd-totals">
            <div><dt>Tổng giá trị hàng</dt><dd>{{ money(sale.gross_total) }}</dd></div>
            <div v-if="sale.line_discount_total > 0"><dt>Giảm giá theo dòng</dt><dd>-{{ money(sale.line_discount_total) }}</dd></div>
            <div v-if="sale.tier_discount > 0"><dt>Giảm hạng {{ sale.tier_name }} ({{ sale.tier_percent }}%)</dt><dd>-{{ money(sale.tier_discount) }}</dd></div>
            <div v-if="sale.discount_amount > 0">
                <dt>Giảm giá hóa đơn<template v-if="sale.discount_type === 'percent'"> ({{ sale.discount_value }}%)</template></dt>
                <dd>-{{ money(sale.discount_amount) }}</dd>
            </div>
            <div v-if="sale.tax_total > 0"><dt>Thuế</dt><dd>{{ money(sale.tax_total) }}</dd></div>
            <div v-if="sale.rounding_amount !== 0"><dt>Làm tròn</dt><dd>{{ sale.rounding_amount > 0 ? '+' : '' }}{{ money(sale.rounding_amount) }}</dd></div>
            <div class="sd-grand"><dt>Tổng cộng</dt><dd>{{ money(sale.total) }}</dd></div>
            <div v-for="p in sale.payments" :key="p.method"><dt>{{ p.label }}</dt><dd>{{ money(p.amount) }}</dd></div>
            <div v-if="sale.change_amount > 0"><dt>Tiền thừa trả khách</dt><dd>{{ money(sale.change_amount) }}</dd></div>
            <div v-if="sale.debt_amount > 0" class="sd-debt"><dt>Ghi nợ</dt><dd>{{ money(sale.debt_amount) }}</dd></div>
            <div v-if="sale.returned_total > 0" class="sd-warn"><dt>Đã trả hàng</dt><dd>-{{ money(sale.returned_total) }}</dd></div>
        </dl>

        <!-- Việc đã giao từ hóa đơn này (lắp đặt, giao hàng...) và nút Giao việc -->
        <SaleTasks v-if="on('tasks')" :saleId="sale.id" />

        <section v-if="returns.length" aria-label="Phiếu trả hàng">
            <h3 class="sd-title">Phiếu trả hàng <small>{{ returns.length }}</small></h3>
            <ul class="sd-returns">
                <li v-for="r in returns" :key="r.id">
                    <div class="sd-ret-head">
                        <strong>{{ r.code }}</strong>
                        <small>{{ time(r.returned_at) }}</small>
                    </div>
                    <small v-for="(l, i) in r.lines" :key="i">{{ l.name }} × {{ nf.format(l.quantity) }} · {{ money(l.amount) }}</small>
                    <span>
                        Hoàn {{ money(r.refund_total) }}
                        <template v-if="r.debt_offset > 0"> (trừ nợ {{ money(r.debt_offset) }}<template v-if="r.cash_refund > 0">, trả lại {{ money(r.cash_refund) }} {{ r.refund_method }}</template>)</template>
                        <template v-else-if="r.refund_method"> · {{ r.refund_method }}</template>
                    </span>
                    <small v-if="r.note">{{ r.note }}</small>
                </li>
            </ul>
        </section>
    </div>
</template>
