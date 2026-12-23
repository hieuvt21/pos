<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useMoney } from '@/composables/useMoney';
import { xsrfFetch } from '@/utils/xsrfFetch';
import './sales.css';

const props = defineProps({
    sale: { type: Object, required: true },
    items: { type: Array, required: true },
    paymentMethods: { type: Array, default: () => [] },
    customerDebt: { type: Number, default: 0 },
});

const { money } = useMoney();
const nf = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 3 });
const newKey = () => (globalThis.crypto?.randomUUID ? globalThis.crypto.randomUUID() : `${Date.now()}-${Math.random().toString(16).slice(2)}`);

const qty = reactive(Object.fromEntries(props.items.map((i) => [i.id, 0])));
const method = ref(props.paymentMethods[0]?.value ?? 'cash');
const note = ref('');
const idemKey = ref(newKey());
const preview = ref(null);
const error = ref('');
const busy = ref(false);

const picked = computed(() => props.items.filter((i) => (qty[i.id] || 0) > 0).map((i) => ({ line_id: i.id, quantity: qty[i.id] })));
const methodOptions = computed(() => props.paymentMethods.map((m) => ({ value: m.value, label: m.label })));

async function postJson(url, body) {
    const res = await xsrfFetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        const first = data.errors ? Object.values(data.errors)[0] : null;
        throw new Error((Array.isArray(first) ? first[0] : first) || data.message || 'Không tính được tiền hoàn.');
    }
    return data;
}

let timer = null;
let seq = 0;
watch(
    qty,
    () => {
        clearTimeout(timer);
        error.value = '';
        if (!picked.value.length) {
            preview.value = null;
            return;
        }
        timer = setTimeout(async () => {
            const mine = ++seq;
            try {
                const res = await postJson(route('sales.return.preview', props.sale.id), { items: picked.value });
                if (mine === seq) preview.value = res;
            } catch (e) {
                if (mine === seq) {
                    preview.value = null;
                    error.value = e.message;
                }
            }
        }, 250);
    },
    { deep: true },
);
onBeforeUnmount(() => clearTimeout(timer));

const returnAll = () => props.items.forEach((i) => (qty[i.id] = i.remaining));

const submit = () => {
    if (busy.value || !picked.value.length) return;
    busy.value = true;
    router.post(
        route('sales.return.store', props.sale.id),
        { items: picked.value, method: method.value, note: note.value || null, idempotency_key: idemKey.value },
        {
            preserveScroll: true,
            onError: (errs) => {
                error.value = Object.values(errs)[0] || 'Không lập được phiếu trả.';
            },
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <Head :title="`Trả hàng ${sale.code}`" />

    <AppLayout :title="`Trả hàng ${sale.code}`">
        <div class="app-panel sl-doc">
            <header class="sl-doc-head">
                <div>
                    <h2>Trả hàng · {{ sale.code }}</h2>
                    <small class="sl-sub">{{ sale.customer_name || 'Khách lẻ' }}<template v-if="sale.debt_amount > 0"> · hóa đơn ghi nợ {{ money(sale.debt_amount) }}</template></small>
                </div>
                <div class="sl-doc-actions">
                    <Button label="Trả toàn bộ" outlined @click="returnAll" />
                    <Button icon="pi pi-arrow-left" label="Quay lại" severity="secondary" text @click="router.visit(route('sales.show', sale.id))" />
                </div>
            </header>

            <ul class="rt-list">
                <li v-for="i in items" :key="i.id" class="rt-row" :class="{ 'pos-dim': !i.returnable }">
                    <div class="rt-name">
                        <strong>{{ i.name }}</strong>
                        <small v-if="i.options" class="sl-sub">{{ i.options }}</small>
                        <small class="sl-sub">
                            {{ i.code }} · đã bán {{ nf.format(i.quantity) }}<template v-if="i.returned_qty > 0">, đã trả {{ nf.format(i.returned_qty) }}</template>
                            · thực thu {{ money(i.paid) }}
                        </small>
                    </div>
                    <InputNumber
                        v-model="qty[i.id]"
                        class="pos-qty"
                        :min="0"
                        :max="i.remaining"
                        :max-fraction-digits="i.whole ? 0 : 3"
                        :disabled="!i.returnable"
                        show-buttons
                        :aria-label="`Số lượng trả ${i.name}`"
                    />
                </li>
            </ul>

            <p v-if="error" class="pos-error" role="alert">{{ error }}</p>

            <section v-if="preview" class="rt-sum">
                <dl class="sl-totals">
                    <div class="sl-grand"><dt>Giá trị hàng trả</dt><dd>{{ money(preview.refund_total) }}</dd></div>
                    <div v-if="preview.debt_offset > 0"><dt>Trừ vào công nợ</dt><dd>{{ money(preview.debt_offset) }}</dd></div>
                    <div><dt>Hoàn lại cho khách</dt><dd>{{ money(preview.cash_refund) }}</dd></div>
                </dl>
                <label v-if="preview.cash_refund > 0" class="pos-field">
                    Hoàn tiền bằng
                    <Select v-model="method" :options="methodOptions" option-label="label" option-value="value" />
                </label>
            </section>

            <label class="pos-field">
                Ghi chú (lý do trả)
                <Textarea v-model="note" rows="2" maxlength="500" auto-resize />
            </label>

            <Button
                class="pos-pay"
                icon="pi pi-undo"
                label="Xác nhận trả hàng"
                :loading="busy"
                :disabled="!picked.length || !preview"
                @click="submit"
            />
        </div>
    </AppLayout>
</template>
