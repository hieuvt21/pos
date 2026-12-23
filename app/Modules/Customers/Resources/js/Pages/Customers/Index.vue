<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DataTable from 'primevue/datatable';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Menu from 'primevue/menu';
import Select from 'primevue/select';
import Popover from 'primevue/popover';
import Tooltip from 'primevue/tooltip';
import { useConfirm } from 'primevue/useconfirm';
import CustomerFormDialog from '@/Components/CustomerFormDialog.vue';
import TierBadge from '@/Components/TierBadge.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppPaginator from '@/Components/AppPaginator.vue';
import ViewSwitch from '@/Components/ViewSwitch.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useListView } from '@/composables/useListView';
import { useMoney } from '@/composables/useMoney';
import { usePermission } from '@/composables/usePermission';
import { formatPhone } from '@/utils/phone';
import CustomerDetail from './Partials/CustomerDetail.vue';
import ImportDialog from './Partials/ImportDialog.vue';

const props = defineProps({
    customers: { type: Object, required: true },
    filters: { type: Object, default: () => ({ search: '', scope: 'basic', sort: 'newest', tier: null }) },
    tiersEnabled: { type: Boolean, default: false },
    tempPassword: { type: Object, default: undefined },
    tiers: { type: Array, default: () => [] },
    formOptions: { type: Object, default: () => ({}) }, // CustomerForm::options()
    importResult: { type: Object, default: null },
});

const vTooltip = Tooltip;
const { can } = usePermission();
const { money } = useMoney();
const confirm = useConfirm();

/* ---------- Danh sách / thẻ (nhớ lựa chọn từng trang; điện thoại luôn là thẻ) ---------- */
const { view, canSwitch, showTable } = useListView('customers');

/* ---------- Tìm kiếm, sắp xếp, lọc hạng, phân trang (xử lý ở server) ---------- */
const sortOptions = [
    { value: 'newest', label: 'Mới nhất' },
    { value: 'oldest', label: 'Cũ nhất' },
    { value: 'name', label: 'Theo tên (A → Z)' },
    { value: 'name_desc', label: 'Theo tên (Z → A)' },
    { value: 'age_asc', label: 'Theo tuổi (nhỏ → lớn)' },
    { value: 'age_desc', label: 'Theo tuổi (lớn → nhỏ)' },
    { value: 'birthday', label: 'Sinh nhật sắp tới' },
    { value: 'spent', label: 'Chi tiêu (cao → thấp)' },
    { value: 'spent_asc', label: 'Chi tiêu (thấp → cao)' },
];

const ALL_TIERS = 'all'; // PrimeVue Select không hiện lựa chọn có giá trị null, nên dùng giá trị riêng
const search = ref(props.filters.search ?? '');
const sort = ref(props.filters.sort ?? 'newest');
const tier = ref(props.filters.tier ?? ALL_TIERS);
// Tìm theo: 'basic' = tên, mã, số điện thoại; 'extra' = địa chỉ, ghi chú
const scopeOptions = [
    { value: 'basic', icon: 'pi-user', label: 'Tên, số điện thoại, mã khách', hint: 'Tìm theo tên, số điện thoại hoặc mã khách' },
    { value: 'extra', icon: 'pi-map-marker', label: 'Địa chỉ, ghi chú', hint: 'Tìm trong địa chỉ và ghi chú' },
    { value: 'year', icon: 'pi-calendar', label: 'Năm sinh', hint: 'Tìm theo năm sinh, ví dụ 1990' },
];
const scope = ref(scopeOptions.some((o) => o.value === props.filters.scope) ? props.filters.scope : 'basic');
const scopeInfo = computed(() => scopeOptions.find((o) => o.value === scope.value));
const searchPlaceholder = computed(() => scopeInfo.value.hint);
// Bấm biểu tượng trong ô tìm kiếm để chuyển sang kiểu tìm kế tiếp
const nextScope = () => {
    const i = scopeOptions.findIndex((o) => o.value === scope.value);
    scope.value = scopeOptions[(i + 1) % scopeOptions.length].value;
};

const tierOptions = computed(() => [
    { value: ALL_TIERS, label: 'Tất cả hạng' },
    ...props.tiers.map((t) => ({ value: t.level, label: t.name })),
]);

const PAGE_KEY = 'pos.perPage'; // dùng chung với trang Sản phẩm
const PAGE_SIZES = [10, 15, 30, 50, 100];
const perPage = ref(props.customers.per_page);

const queryParams = (extra = {}) => ({
    per_page: perPage.value,
    search: search.value || undefined,
    scope: search.value && scope.value !== 'basic' ? scope.value : undefined,
    sort: sort.value !== 'newest' ? sort.value : undefined,
    tier: tier.value !== ALL_TIERS ? tier.value : undefined,
    ...extra,
});

const visit = (extra = {}) =>
    router.get(route('customers.index'), queryParams(extra), { preserveState: true, preserveScroll: true, replace: true });

let searchTimer = null;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => visit(), 300);
});
watch([sort, tier], () => visit());
// Đổi phạm vi tìm: chỉ tải lại khi đang có từ khóa
watch(scope, () => search.value && visit());

// Đổi số dòng mỗi trang thì quay về trang 1 và nhớ lựa chọn cho lần sau
function onPage(e) {
    const changed = e.rows !== perPage.value;
    perPage.value = e.rows;
    if (changed) {
        try {
            localStorage.setItem(PAGE_KEY, String(e.rows));
        } catch {
            // trình duyệt chặn lưu trữ: bỏ qua
        }
    }
    visit({ page: changed ? undefined : e.page + 1 });
}
onMounted(() => {
    try {
        const saved = Number(localStorage.getItem(PAGE_KEY));
        if (PAGE_SIZES.includes(saved) && saved !== props.customers.per_page) {
            perPage.value = saved;
            visit();
        }
    } catch {
        // bỏ qua
    }
});
const first = computed(() => (props.customers.current_page - 1) * props.customers.per_page);

/* ---------- Menu Excel ---------- */
const excelMenu = ref();
const importOpen = ref(false);
const excelItems = computed(() => [
    { label: 'Nhập từ Excel', icon: 'pi pi-upload', visible: can('customers.import'), command: () => (importOpen.value = true) },
    {
        label: 'Xuất Excel',
        icon: 'pi pi-download',
        visible: can('customers.import'),
        command: () => (window.location.href = route('customers.export', queryParams())),
    },
    { label: 'Tải file mẫu', icon: 'pi pi-file', visible: can('customers.import'), url: route('customers.template') },
]);
// Nhập/xuất Excel cần quyền customers.import
const showExcel = computed(() => can('customers.import'));

/* ---------- Sinh nhật ---------- */
const birthdayText = (c) => {
    const n = c.birthday_in;
    if (n === null || n === undefined || n > 7) return '';
    return n === 0 ? 'Hôm nay sinh nhật' : n === 1 ? 'Ngày mai sinh nhật' : `Sinh nhật sau ${n} ngày`;
};

/* ---------- Ngày sinh ---------- */
const formatBirth = (c) => {
    if (c.birth_date) {
        const [y, m, d] = c.birth_date.split('-');
        return `${d}/${m}/${y}`;
    }
    return c.birth_year ? String(c.birth_year) : '—';
};

/* ---------- Thêm / sửa / xóa (form: Components/CustomerFormDialog.vue) ---------- */
const dialog = ref(false);
const editing = ref(null);
function openCreate() {
    editing.value = null;
    dialog.value = true;
}
function openEdit(c) {
    detailOpen.value = false;
    editing.value = c;
    dialog.value = true;
}
// Có thể kèm file ảnh nên gửi dạng multipart; khi sửa dùng _method=put
const saveCustomer = (data) =>
    new Promise((resolve, reject) => {
        const c = editing.value;
        router.post(c ? route('customers.update', c.id) : route('customers.store'), c ? { ...data, _method: 'put' } : data, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: resolve,
            onError: (errors) => reject({ errors }),
            onFinish: () => reject({}), // mất mạng, lỗi server: không chờ mãi (đã xong ở trên thì dòng này không có tác dụng)
        });
    });

function remove(c) {
    confirm.require({
        header: 'Xóa khách hàng',
        message: `Xóa khách hàng "${c.name}"? Thao tác này không thể hoàn tác.`,
        icon: 'pi pi-exclamation-triangle',
        rejectLabel: 'Hủy',
        acceptLabel: 'Xóa',
        rejectProps: { severity: 'secondary', outlined: true },
        acceptProps: { severity: 'danger' },
        accept: () => {
            detailOpen.value = false;
            router.delete(route('customers.destroy', c.id), { preserveScroll: true });
        },
    });
}

/* ---------- Chạm vào hạng để xem chi tiêu (cảm ứng không có hover) ---------- */
const spentPop = ref();
const spentCustomer = ref(null);
function showSpent(event, c) {
    if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) return; // máy tính đã có tooltip khi hover
    spentCustomer.value = c;
    spentPop.value.toggle(event);
}

/* ---------- Xem chi tiết ---------- */
const detailOpen = ref(false);
const detailId = ref(null);
const detailCustomer = computed(() => props.customers.data.find((c) => c.id === detailId.value) ?? null);
function openDetail(c) {
    detailId.value = c.id;
    detailOpen.value = true;
}
</script>

<template>
    <Head title="Khách hàng" />

    <AppLayout title="Khách hàng">
        <div class="app-panel app-fill">
            <div class="app-toolbar">
                <IconField class="app-search cu-search">
                    <InputIcon class="pi pi-search" />
                    <InputText v-model="search" :placeholder="searchPlaceholder" aria-label="Tìm khách hàng" fluid />
                    <button
                        type="button"
                        class="cu-scope"
                        :title="`Đang tìm theo: ${scopeInfo.label}. Bấm để đổi kiểu tìm.`"
                        :aria-label="`Đang tìm theo ${scopeInfo.label}. Bấm để đổi kiểu tìm kiếm.`"
                        @click="nextScope"
                    >
                        <i :class="['pi', scopeInfo.icon]" aria-hidden="true" />
                    </button>
                </IconField>
                <Select
                    v-model="sort"
                    :options="sortOptions"
                    optionLabel="label"
                    optionValue="value"
                    aria-label="Sắp xếp khách hàng"
                    style="min-width: 12.5rem"
                />
                <Select
                    v-model="tier"
                    :options="tierOptions"
                    optionLabel="label"
                    optionValue="value"
                    aria-label="Lọc theo hạng"
                    style="min-width: 9.5rem"
                />
                <ViewSwitch v-if="canSwitch" v-model="view" />
                <template v-if="showExcel">
                    <Button
                        label="Excel"
                        icon="pi pi-file-excel"
                        severity="secondary"
                        outlined
                        aria-haspopup="true"
                        @click="(e) => excelMenu.toggle(e)"
                    />
                    <Menu ref="excelMenu" :model="excelItems" popup />
                </template>
                <Button v-if="can('customers.create')" label="Thêm khách hàng" icon="pi pi-plus" @click="openCreate" />
            </div>

            <!-- Dạng danh sách -->
            <DataTable
                v-if="showTable"
                :value="customers.data"
                dataKey="id"
                lazy
            >
                <template #empty>Chưa có khách hàng nào khớp với tìm kiếm.</template>

                <Column field="code" header="Mã" style="width: 8rem" />
                <Column field="name" header="Họ tên">
                    <template #body="{ data }">
                        <div class="user-cell">
                            <UserAvatar :name="data.name" :url="data.avatar_url" />
                            <button type="button" class="cu-link" @click="openDetail(data)">{{ data.name }}</button>
                        </div>
                    </template>
                </Column>
                <Column header="Hạng" style="width: 9rem">
                    <template #body="{ data }">
                        <span v-tooltip.top="`Chi tiêu: ${money(data.total_spent)}`" class="cu-tier" tabindex="0" role="button" @click.stop="showSpent($event, data)" :aria-label="`Chi tiêu: ${money(data.total_spent)}`">
                            <TierBadge :tier="data.tier" />
                        </span>
                    </template>
                </Column>
                <Column field="phone" header="Số điện thoại">
                    <template #body="{ data }">{{ data.phone ? formatPhone(data.phone) : '—' }}</template>
                </Column>
                <Column header="Ngày sinh">
                    <template #body="{ data }">
                        {{ formatBirth(data) }}
                        <i v-if="birthdayText(data)" class="pi pi-gift cu-gift" :title="birthdayText(data)" :aria-label="birthdayText(data)" />
                    </template>
                </Column>
                <Column field="occupation" header="Nghề nghiệp" headerClass="cu-hide-md" bodyClass="cu-hide-md">
                    <template #body="{ data }">{{ data.occupation || '—' }}</template>
                </Column>
                <Column field="address" header="Địa chỉ" headerClass="cu-hide-md" bodyClass="cu-hide-md">
                    <template #body="{ data }">{{ data.address || '—' }}</template>
                </Column>
                <Column field="note" header="Ghi chú" style="max-width: 16rem" headerClass="cu-hide-md" bodyClass="cu-hide-md">
                    <template #body="{ data }">
                        <span v-if="data.note" class="cu-note-cell" :title="data.note">{{ data.note }}</span>
                        <span v-else>—</span>
                    </template>
                </Column>
                <Column header="" style="width: 7rem">
                    <template #body="{ data }">
                        <div style="display: flex; gap: 0.25rem; justify-content: flex-end">
                            <Button
                                v-if="can('customers.update')"
                                icon="pi pi-pencil"
                                text
                                rounded
                                severity="secondary"
                                aria-label="Sửa"
                                @click="openEdit(data)"
                            />
                            <Button
                                v-if="can('customers.delete')"
                                icon="pi pi-trash"
                                text
                                rounded
                                severity="danger"
                                aria-label="Xóa"
                                @click="remove(data)"
                            />
                        </div>
                    </template>
                </Column>
            </DataTable>

            <!-- Dạng thẻ (điện thoại luôn dùng) -->
            <template v-else>
                <div v-if="customers.data.length" class="cu-grid">
                    <article v-for="c in customers.data" :key="c.id" class="cu-card" @click="openDetail(c)">
                        <header class="cu-top">
                            <div class="cu-tags">
                                <span class="cu-code">{{ c.code }}</span>
                            </div>
                            <div class="cu-actions">
                                <Button
                                    v-if="can('customers.update')"
                                    icon="pi pi-pencil"
                                    text
                                    rounded
                                    size="small"
                                    severity="secondary"
                                    :aria-label="`Sửa ${c.name}`"
                                    @click.stop="openEdit(c)"
                                />
                                <Button
                                    v-if="can('customers.delete')"
                                    icon="pi pi-trash"
                                    text
                                    rounded
                                    size="small"
                                    severity="danger"
                                    :aria-label="`Xóa ${c.name}`"
                                    @click.stop="remove(c)"
                                />
                            </div>
                        </header>

                        <div class="cu-main">
                            <div class="cu-who">
                                <UserAvatar :name="c.name" :url="c.avatar_url" size="xlarge" />
                                <TierBadge :tier="c.tier" />
                            </div>
                            <div class="cu-lines">
                                <h3 class="cu-name">
                                    <button type="button" class="cu-link" @click.stop="openDetail(c)">{{ c.name }}</button>
                                </h3>
                                <span v-if="birthdayText(c)" class="cu-bday"><i class="pi pi-gift" aria-hidden="true" />{{ birthdayText(c) }}</span>
                                <p class="cu-line">
                                    <i class="pi pi-phone" aria-hidden="true" />
                                    <span class="sr-only">Điện thoại:</span>
                                    <a v-if="c.phone" :href="`tel:${c.phone}`" @click.stop>{{ formatPhone(c.phone) }}</a>
                                    <span v-else class="cu-empty">Chưa có số điện thoại</span>
                                </p>
                                <p class="cu-line">
                                    <i class="pi pi-calendar" aria-hidden="true" />
                                    <span class="sr-only">Ngày sinh:</span>
                                    <span v-if="c.birth_date || c.birth_year">{{ formatBirth(c) }}</span>
                                    <span v-else class="cu-empty">Chưa có ngày sinh</span>
                                </p>
                                <p v-if="c.occupation" class="cu-line">
                                    <i class="pi pi-briefcase" aria-hidden="true" />
                                    <span class="sr-only">Nghề nghiệp:</span>
                                    <span>{{ c.occupation }}</span>
                                </p>
                                <p v-if="c.address" class="cu-line">
                                    <i class="pi pi-map-marker" aria-hidden="true" />
                                    <span class="sr-only">Địa chỉ:</span>
                                    <span>{{ c.address }}</span>
                                </p>
                            </div>
                        </div>

                        <p v-if="c.note" class="cu-note">
                            <i class="pi pi-comment" aria-hidden="true" />
                            <span class="sr-only">Ghi chú:</span>
                            <span>{{ c.note }}</span>
                        </p>

                        <footer class="cu-spent">
                            <span>Tổng chi tiêu</span>
                            <strong>{{ money(c.total_spent) }}</strong>
                        </footer>
                    </article>
                </div>
                <p v-else class="dash-empty">Chưa có khách hàng nào khớp với tìm kiếm.</p>
            </template>

            <AppPaginator :first="first" :rows="customers.per_page" :total="customers.total" @page="onPage" />
        </div>

        <Popover ref="spentPop">
            <div v-if="spentCustomer" class="cu-pop">
                <strong>{{ spentCustomer.name }}</strong>
                <span>Tổng chi tiêu: <b>{{ money(spentCustomer.total_spent) }}</b></span>
            </div>
        </Popover>

        <!-- Xem nhanh chi tiết khách -->
        <CustomerDetail
            v-model:visible="detailOpen"
            :customer="detailCustomer"
            :canEdit="can('customers.update')"
            :canDelete="can('customers.delete')"
            :tempPassword="tempPassword"
            @edit="openEdit"
            @remove="remove"
        />

        <!-- Nhập từ Excel + kết quả -->
        <ImportDialog v-model:visible="importOpen" :result="importResult" />

        <!-- Thêm / sửa -->
        <CustomerFormDialog v-model:visible="dialog" :customer="editing" :options="formOptions" :save="saveCustomer" />
    </AppLayout>
</template>

<style>
/* Máy tính bảng dọc xem dạng danh sách: bớt cột phụ (bấm tên để xem đủ) */
@media (max-width: 1023px) {
    .cu-hide-md { display: none !important; }
}
.req { margin-left: 0.15rem; color: #dc2626; font-weight: 700; }
.cu-link { padding: 0; border: 0; background: none; color: inherit; font: inherit; font-weight: inherit; text-align: left; cursor: pointer; }
.cu-link:hover { color: var(--app-primary); text-decoration: underline; }
.cu-link:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; border-radius: 0.3rem; }
.cu-gift { margin-left: 0.35rem; color: #db2777; font-size: 0.85rem; }
.cu-bday { display: inline-flex; align-items: center; gap: 0.35rem; align-self: flex-start; padding: 0.12rem 0.6rem; border-radius: 999px; background: color-mix(in srgb, #db2777 12%, transparent); color: #be185d; font-size: 0.76rem; font-weight: 600; }
.cu-bday i { font-size: 0.7rem; }
.cu-pop { display: flex; flex-direction: column; gap: 0.2rem; min-width: 11rem; }
.cu-tier { display: inline-block; cursor: default; border-radius: 999px; }
.cu-tier:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.cu-note-cell { display: block; max-width: 16rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cu-empty { color: var(--app-muted); font-style: italic; }

.cu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(17.5rem, 1fr)); gap: var(--app-gap-card); padding: 1rem; }
.cu-card {
    display: flex; flex-direction: column; gap: 0.75rem; padding: 0.85rem 1rem 1rem;
    border: 1px solid var(--app-glass-border); border-radius: 16px;
    background: rgba(255, 255, 255, 0.72);
    box-shadow: 0 2px 10px rgba(28, 58, 68, 0.06);
    cursor: pointer;
    transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}
.cu-card:hover { transform: translateY(-2px); background: rgba(255, 255, 255, 0.92); box-shadow: var(--app-shadow); }

.cu-top { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; min-height: 2rem; }
.cu-tags { display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem; min-width: 0; }
.cu-code { padding: 0.15rem 0.6rem; border-radius: 999px; background: var(--app-primary-soft); color: var(--app-primary); font-size: 0.78rem; font-weight: 600; letter-spacing: 0.02em; }
.cu-actions { display: flex; flex: none; gap: 0.1rem; margin-right: -0.35rem; }

.cu-main { display: flex; align-items: flex-start; gap: 0.9rem; }
.cu-card .p-avatar {
    flex: none; width: 4.25rem !important; height: 4.25rem !important;
    box-shadow: 0 6px 14px color-mix(in srgb, var(--p-primary-700) 24%, transparent);
}
.cu-card .app-avatar {
    font-size: 1.5rem !important;
    background: linear-gradient(135deg, var(--p-primary-400), var(--p-primary-700)) !important; color: #fff !important;
}
.cu-who { flex: none; display: flex; flex-direction: column; align-items: center; gap: 0.45rem; max-width: 6.5rem; }
.cu-who .tier-badge { max-width: 100%; }
.cu-search { position: relative; flex: 1 1 20rem; }
.cu-search .p-inputtext { padding-right: 2.8rem; }
.cu-scope { position: absolute; top: 50%; right: 0.35rem; transform: translateY(-50%); display: grid; place-items: center; width: 2rem; height: 2rem; border: 0; border-radius: 999px; background: var(--app-primary-soft); color: var(--app-primary); cursor: pointer; }
.cu-scope:hover { background: color-mix(in srgb, var(--app-primary) 22%, transparent); }
.cu-scope:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
/* Cột số tiền: tiêu đề và nội dung cùng căn phải */
.cu-col-right { text-align: right !important; }
.cu-col-right .p-datatable-column-header-content { justify-content: flex-end; }
.cu-lines { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: var(--app-gap-xs); }
.cu-name { margin: 0 0 0.1rem; font-size: 1.05rem; font-weight: 700; line-height: 1.25; letter-spacing: -0.01em; overflow-wrap: anywhere; }
.cu-line { display: flex; align-items: flex-start; gap: 0.5rem; margin: 0; font-size: 0.88rem; line-height: 1.35; overflow-wrap: anywhere; }
.cu-line i { flex: none; width: 1rem; margin-top: 0.15rem; color: var(--p-primary-600); font-size: 0.85rem; text-align: center; }
.cu-line a { color: inherit; font-weight: 500; text-decoration: none; }
.cu-line a:hover { color: var(--app-primary); text-decoration: underline; }

.cu-note { display: flex; gap: 0.5rem; margin: 0; padding: 0.55rem 0.75rem; border-radius: 0.8rem; background: var(--app-fill, rgba(255, 255, 255, 0.7)); color: var(--app-muted); font-size: 0.84rem; line-height: 1.4; }
.cu-note i { flex: none; margin-top: 0.15rem; font-size: 0.8rem; }
.cu-note span:last-child { display: -webkit-box; overflow: hidden; overflow-wrap: anywhere; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }

.cu-spent { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-top: auto; padding: 0.55rem 0.8rem; border-radius: 0.8rem; background: color-mix(in srgb, #16a34a 11%, transparent); }
.cu-spent span { color: var(--app-muted); font-size: 0.84rem; }
.cu-spent strong { color: #15803d; font-size: 1rem; font-weight: 700; font-variant-numeric: tabular-nums; }

@media (max-width: 639px) {
    .cu-grid { grid-template-columns: 1fr; padding: 0.75rem; gap: 0.75rem; }
}
@media (prefers-reduced-motion: reduce) {
    .cu-card { transition: none; }
    .cu-card:hover { transform: none; }
}
</style>
