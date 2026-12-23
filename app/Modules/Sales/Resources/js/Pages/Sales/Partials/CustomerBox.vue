<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { useToast } from 'primevue/usetoast';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import AppDialog from '@/Components/AppDialog.vue';
import FieldStatus from '@/Components/FieldStatus.vue';
import HelpTip from '@/Components/HelpTip.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import TierBadge from '@/Components/TierBadge.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { useUniqueCheck } from '@/composables/useUniqueCheck';
import { formatYmd } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { getJson, postJson } from '../pos';

/**
 * Khách của đơn hàng ở trang Bán hàng: ô tìm khách (kèm Thêm khách hàng ngay trong kết quả), hoặc thẻ khách đã chọn
 * với công nợ, gói đang có, chi tiêu, lần mua gần nhất, ghi chú; bấm vào xem Thông tin và Lịch sử mua.
 */
const props = defineProps({
    canCreate: { type: Boolean, default: false }, // quyền thêm khách (customers.create)
    canViewSales: { type: Boolean, default: false },
});
const customer = defineModel({ type: Object, default: null }); // một dòng của `pos.customers`

const toast = useToast();
const { on } = useFeatures();
const { money } = useMoney();

/* ---------- Tìm khách ---------- */
const query = ref('');
const suggestions = ref([]);
const searched = ref(''); // từ khóa của kết quả đang hiện
let searchSeq = 0;
async function search(e) {
    const mine = ++searchSeq;
    const term = (e.query ?? '').trim();
    let rows = [];
    try {
        if (term) rows = await getJson(route('pos.customers', { q: term }));
    } catch {
        // mất mạng: coi như không có kết quả
    }
    if (mine !== searchSeq) return;
    searched.value = term;
    suggestions.value = rows;
}
function pick(row) {
    customer.value = row;
    query.value = '';
}
defineExpose({ clear: () => (query.value = '') });

/* ---------- Thêm khách ngay từ kết quả tìm ----------
 * Gõ tên: luôn có nút Thêm (hai khách có thể trùng tên), tên tự điền. Gõ số điện thoại: đủ 10 số mà chưa có ai dùng
 * mới có nút, số tự điền. */
const isPhone = computed(() => /^[\d\s.\-+]+$/.test(searched.value));
const digits = computed(() => searched.value.replace(/^\+84/, '0').replace(/\D/g, ''));
const newName = computed(() => (isPhone.value ? '' : searched.value.replace(/(^|\s)(\p{Ll})/gu, (m, sp, ch) => sp + ch.toLocaleUpperCase('vi')))); // "nguyễn hoa" → "Nguyễn Hoa"
const newPhone = computed(() => (isPhone.value && digits.value.length === 10 && !suggestions.value.some((c) => c.phone === digits.value) ? digits.value : ''));
const canAdd = computed(() => props.canCreate && !!(newName.value || newPhone.value));
const addHint = computed(() => (props.canCreate && isPhone.value && !suggestions.value.length && digits.value.length !== 10 ? 'Gõ đủ 10 số để thêm khách mới.' : ''));

const finder = ref(null);
const addOpen = ref(false);
const form = reactive({ name: '', phone: '', errors: {}, saving: false });
// Sửa ô nào thì bỏ câu báo lỗi cũ của ô đó
watch(() => form.name, () => delete form.errors.name);
watch(() => form.phone, () => delete form.errors.phone);
const phoneCheck = useUniqueCheck('phone', () => form.phone, { url: () => route('customers.check') });
function openAdd() {
    form.name = newName.value;
    form.phone = newPhone.value;
    form.errors = {};
    finder.value?.hide();
    addOpen.value = true;
}
// Đã có tên thì con trỏ vào ô số điện thoại, chưa có thì vào ô họ tên
function focusAdd() {
    const field = document.getElementById(form.name ? 'pos-new-phone' : 'pos-new-name');
    field?.setAttribute('autofocus', ''); // PrimeVue tự đặt con trỏ vào phần tử có thuộc tính này
    requestAnimationFrame(() => field?.focus());
}
// Enter khi không có khách nào khớp: mở luôn hộp Thêm khách hàng
function onEnter(e) {
    if (!canAdd.value || suggestions.value.length || searched.value !== String(query.value ?? '').trim()) return;
    e.preventDefault(); // không thì phím Enter này rơi tiếp vào hộp thoại vừa mở và bấm Lưu luôn
    openAdd();
}
async function save() {
    if (form.saving) return;
    form.saving = true;
    form.errors = {};
    try {
        pick(await postJson(route('pos.customers.store'), { name: form.name, phone: form.phone }));
        addOpen.value = false;
        toast.add({ severity: 'success', summary: `Đã thêm khách hàng ${customer.value.name}.`, life: 2500 });
    } catch (e) {
        form.errors = e.errors ?? { name: 'Không lưu được khách. Vui lòng thử lại.' };
    } finally {
        form.saving = false;
    }
}

/* ---------- Hồ sơ khách: một lần gọi khi chọn khách, dùng cho thẻ khách, Thông tin và Lịch sử mua ---------- */
const profile = ref(null);
const infoOpen = ref(false);
const historyOpen = ref(false);
let profileSeq = 0;
watch(
    () => customer.value?.id,
    async (id) => {
        const mine = ++profileSeq;
        profile.value = null;
        if (!id) return;
        try {
            const data = await getJson(route('pos.customer_profile', id));
            if (mine === profileSeq) profile.value = data;
        } catch {
            // không bắt buộc: vẫn bán được, thẻ khách chỉ thiếu phần này
        }
    },
    { immediate: true },
);

const debt = computed(() => Number(profile.value?.customer.debt_balance ?? customer.value?.debt_balance) || 0);
const spent = computed(() => Number(profile.value?.customer.total_spent ?? customer.value?.total_spent) || 0);
const nextTier = computed(() => profile.value?.customer.tier?.next ?? null);
const lastSale = computed(() => profile.value?.sales[0] ?? null);
const SOON_DAYS = 7;
/** Ô "Gói đang có": số buổi còn lại của các gói còn hạn, kèm hạn gần nhất. */
const packs = computed(() => {
    const all = profile.value?.packages ?? [];
    const active = all.filter((p) => p.status === 'active');
    if (!all.length) return { text: 'Không có' };
    if (!active.length) return { text: 'Đang bảo hành', note: `${all.length} gói`, has: true };
    const left = active.some((p) => p.remaining === null) ? null : active.reduce((s, p) => s + p.remaining, 0);
    const first = active.filter((p) => p.days_left !== null).sort((a, b) => a.days_left - b.days_left)[0];
    return {
        text: left === null ? `${active.length} gói` : `Còn ${left} buổi`,
        note: [left === null ? '' : `${active.length} gói`, first ? `hạn ${formatYmd(first.expires_on)}` : 'không hạn'].filter(Boolean).join(', '),
        soon: !!first && first.days_left <= SOON_DAYS,
        has: true,
    };
});

function pkgNote(p) {
    if (p.status === 'warranty') return p.warranty_left_days !== null ? `bảo hành còn ${p.warranty_left_days} ngày` : p.status_label;
    const parts = [];
    if (p.days_left === null) parts.push('không hạn');
    else if (p.days_left === 0) parts.push('hết hạn hôm nay');
    else parts.push(`hạn đến ${formatYmd(p.expires_on)} (còn ${p.days_left} ngày)`);
    if (p.remaining !== null && p.remaining !== undefined) parts.push(`còn ${p.remaining} buổi`);
    return parts.join(' · ');
}
const GENDER = { male: 'Nam', female: 'Nữ' };
const STATUS_LABEL = { partial_return: 'Trả một phần', returned: 'Đã trả hàng' };
const fmtDay = (iso) => new Date(iso).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });
const fmtDate = (iso) => new Date(iso).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
</script>

<template>
    <div class="pos-top">
        <!-- Chưa chọn khách: ô tìm chiếm cả dòng -->
        <div v-if="!customer" class="pos-field">
            <span class="pos-field-label">
                Khách hàng
                <HelpTip>Gõ tên, SĐT, 4 số cuối SĐT hoặc mã khách. Bỏ trống nếu là khách lẻ.<template v-if="canCreate"> Chưa có khách thì bấm Thêm khách hàng trong kết quả tìm.</template></HelpTip>
            </span>
            <div @keydown.enter="onEnter">
                <AutoComplete
                    ref="finder"
                    v-model="query"
                    :suggestions="suggestions"
                    optionLabel="name"
                    placeholder="Tìm tên, số điện thoại hoặc mã khách"
                    aria-label="Chọn khách hàng, bỏ trống nếu là khách lẻ"
                    data-nocap
                    fluid
                    @complete="search"
                    @item-select="(e) => pick(e.value)"
                >
                    <template #option="{ option }">
                        <div class="pos-opt">
                            <span>{{ option.name }} <small>{{ formatPhone(option.phone) }}</small></span>
                            <TierBadge :tier="option.tier" show-discount />
                        </div>
                    </template>
                    <template #empty>Không có khách nào khớp.</template>
                    <template #footer>
                        <div v-if="canAdd || addHint" class="pos-opt-add">
                            <button v-if="canAdd" type="button" class="pos-opt-addbtn" @mousedown.prevent @click="openAdd">
                                <i class="pi pi-user-plus" aria-hidden="true" />
                                <span>Thêm khách hàng <strong>{{ newPhone ? formatPhone(newPhone) : newName }}</strong></span>
                            </button>
                            <small v-else>{{ addHint }}</small>
                        </div>
                    </template>
                </AutoComplete>
            </div>
        </div>

        <!-- Đã chọn khách -->
        <section v-else class="pos-cu" aria-label="Khách hàng">
            <div class="pos-cu-head">
                <UserAvatar :name="customer.name" :url="customer.avatar_url" size="large" />
                <div class="pos-cu-id">
                    <div class="pos-cu-name"><strong>{{ customer.name }}</strong><TierBadge :tier="customer.tier" show-discount /></div>
                    <div class="pos-cu-sub">
                        <span>{{ customer.phone ? formatPhone(customer.phone) : 'Chưa có số điện thoại' }}</span>
                        <button type="button" class="pos-link pos-cu-more" :disabled="!profile" @click="infoOpen = true">Thông tin <i class="pi pi-chevron-right" aria-hidden="true" /></button>
                    </div>
                </div>
                <div class="pos-cu-acts">
                    <button type="button" class="pos-opt-btn" :disabled="!profile" @click="infoOpen = true"><i class="pi pi-id-card" aria-hidden="true" /> Thông tin</button>
                    <button type="button" class="pos-opt-btn" :disabled="!profile" @click="historyOpen = true"><i class="pi pi-history" aria-hidden="true" /> Lịch sử mua</button>
                </div>
                <Button icon="pi pi-times" text rounded severity="secondary" class="pos-cu-x" aria-label="Bỏ chọn khách" title="Bỏ chọn khách" @click="customer = null" />
            </div>

            <div class="pos-cu-facts" :class="{ 'is-three': !on('packages') }">
                <div>
                    <span>Công nợ</span>
                    <strong :class="{ 'pos-debt': debt > 0 }">{{ debt > 0 ? money(debt) : 'Không nợ' }}</strong>
                </div>
                <button v-if="on('packages')" type="button" :disabled="!packs.has" @click="infoOpen = true">
                    <span>Gói đang có</span>
                    <strong v-if="profile" :class="{ 'pos-pkg': packs.has, 'pos-debt': packs.soon }">{{ packs.text }}<i v-if="packs.has" class="pi pi-chevron-right" aria-hidden="true" /></strong>
                    <strong v-else>…</strong>
                    <small v-if="packs.note">{{ packs.note }}</small>
                </button>
                <div>
                    <span>Tổng chi tiêu</span>
                    <strong>{{ money(spent) }}</strong>
                    <small v-if="nextTier">Còn {{ money(nextTier.remaining) }} lên {{ nextTier.name }}</small>
                </div>
                <button type="button" :disabled="!lastSale" @click="historyOpen = true">
                    <span>Lần mua gần nhất</span>
                    <strong v-if="profile">{{ lastSale ? fmtDay(lastSale.sold_at) : 'Chưa mua' }}<i v-if="lastSale" class="pi pi-chevron-right" aria-hidden="true" /></strong>
                    <strong v-else>…</strong>
                    <small v-if="lastSale">Đã mua {{ profile.orders_count }} lần</small>
                </button>
            </div>

            <p v-if="profile?.customer.note" class="pos-cu-note"><i class="pi pi-info-circle" aria-hidden="true" /><span>{{ profile.customer.note }}</span></p>
        </section>

        <!-- Thêm khách hàng -->
        <AppDialog v-model:visible="addOpen" modal header="Thêm khách hàng" :focusFirst="false" :style="{ width: '26rem', maxWidth: '96vw' }" @show="focusAdd">
            <form id="pos-new-form" @submit.prevent="save">
                <div class="field">
                    <label for="pos-new-name">Họ tên <span class="app-req" aria-hidden="true">*</span></label>
                    <InputText id="pos-new-name" v-model="form.name" data-cap="words" maxlength="255" autocomplete="off" fluid aria-required="true" :invalid="!!form.errors.name" />
                    <small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small>
                </div>
                <div class="field">
                    <label for="pos-new-phone">Số điện thoại <span class="app-req" aria-hidden="true">*</span></label>
                    <PhoneInput id="pos-new-phone" v-model="form.phone" aria-required="true" :invalid="!!form.errors.phone || phoneCheck.status === 'taken'" />
                    <small v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</small>
                    <FieldStatus v-else :status="phoneCheck.status" :message="phoneCheck.message" />
                </div>
            </form>
            <template #footer>
                <Button type="button" label="Hủy" severity="secondary" text @click="addOpen = false" />
                <Button type="submit" form="pos-new-form" icon="pi pi-check" label="Lưu và chọn khách" :loading="form.saving" />
            </template>
        </AppDialog>

        <!-- Thông tin khách -->
        <AppDialog v-model:visible="infoOpen" modal :header="customer?.name || 'Khách hàng'" :style="{ width: '28rem', maxWidth: '96vw' }">
            <p v-if="!profile" class="pos-empty">Đang tải...</p>
            <template v-else>
                <dl class="pos-facts">
                    <div><dt>Mã khách</dt><dd>{{ profile.customer.code }}</dd></div>
                    <div><dt>Số điện thoại</dt><dd><a :href="`tel:${profile.customer.phone}`">{{ formatPhone(profile.customer.phone) }}</a></dd></div>
                    <div v-if="profile.customer.gender"><dt>Giới tính</dt><dd>{{ GENDER[profile.customer.gender] || profile.customer.gender }}</dd></div>
                    <div v-if="profile.customer.birth_date || profile.customer.birth_year"><dt>Ngày sinh</dt><dd>{{ profile.customer.birth_date || profile.customer.birth_year }}</dd></div>
                    <div v-if="profile.customer.address"><dt>Địa chỉ</dt><dd>{{ profile.customer.address }}</dd></div>
                    <div v-if="profile.customer.occupation"><dt>Nghề nghiệp</dt><dd>{{ profile.customer.occupation }}</dd></div>
                    <div><dt>Hạng</dt><dd><TierBadge :tier="profile.customer.tier" show-discount /></dd></div>
                    <div v-if="profile.customer.tier?.next">
                        <dt>Lên hạng {{ profile.customer.tier.next.name }}</dt>
                        <dd>còn {{ money(profile.customer.tier.next.remaining) }}</dd>
                    </div>
                    <div><dt>Tổng chi tiêu</dt><dd>{{ money(profile.customer.total_spent) }}</dd></div>
                    <div><dt>Số hóa đơn</dt><dd>{{ profile.orders_count }}</dd></div>
                    <div v-if="profile.customer.debt_balance > 0"><dt>Công nợ</dt><dd class="pos-debt">{{ money(profile.customer.debt_balance) }}</dd></div>
                    <div v-if="profile.customer.note" class="pos-facts-wide"><dt>Ghi chú</dt><dd>{{ profile.customer.note }}</dd></div>
                </dl>
                <div v-if="profile.packages.length" class="pos-pkgs">
                    <strong>Gói đang có</strong>
                    <ul>
                        <li v-for="p in profile.packages" :key="p.id">{{ p.name }} <small>{{ pkgNote(p) }}</small></li>
                    </ul>
                    <a :href="route('customer_packages.index', { customer: customer.id })" target="_blank" rel="noopener">Xem / dùng buổi</a>
                </div>
            </template>
        </AppDialog>

        <!-- Lịch sử mua -->
        <AppDialog v-model:visible="historyOpen" modal :header="`Lịch sử mua · ${customer?.name ?? ''}`" :style="{ width: '34rem', maxWidth: '96vw' }">
            <p v-if="!profile" class="pos-empty">Đang tải...</p>
            <p v-else-if="!profile.sales.length" class="pos-empty">Khách chưa có hóa đơn nào.</p>
            <ul v-else class="pos-hist">
                <li v-for="s in profile.sales" :key="s.id">
                    <div class="pos-hist-top">
                        <a v-if="canViewSales" :href="route('sales.show', s.id)" target="_blank" rel="noopener" class="pos-hist-code">{{ s.code }}</a>
                        <span v-else class="pos-hist-code">{{ s.code }}</span>
                        <small>{{ fmtDate(s.sold_at) }}</small>
                        <strong>{{ money(s.total) }}</strong>
                    </div>
                    <p class="pos-hist-items">{{ s.items }}</p>
                    <div class="pos-hist-tags">
                        <span v-if="s.debt_amount > 0" class="pos-tag pos-tag-off">Nợ {{ money(s.debt_amount) }}</span>
                        <span v-if="STATUS_LABEL[s.status]" class="pos-tag">{{ STATUS_LABEL[s.status] }}</span>
                    </div>
                </li>
            </ul>
            <p v-if="profile && profile.orders_count > profile.sales.length" class="pos-muted">Hiện {{ profile.sales.length }} hóa đơn gần nhất / {{ profile.orders_count }}.</p>
        </AppDialog>
    </div>
</template>
