<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Column from 'primevue/column';
import DatePicker from 'primevue/datepicker';
import DataTable from 'primevue/datatable';
import IconField from 'primevue/iconfield';
import InputIcon from 'primevue/inputicon';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Select from 'primevue/select';
import Tag from 'primevue/tag';
import AppDialog from '@/Components/AppDialog.vue';
import AppPaginator from '@/Components/AppPaginator.vue';
import AvatarPicker from '@/Components/AvatarPicker.vue';
import FieldStatus from '@/Components/FieldStatus.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import TempPasswordDialog from '@/Components/TempPasswordDialog.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import ViewSwitch from '@/Components/ViewSwitch.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useListView } from '@/composables/useListView';
import { usePasswordGate } from '@/composables/usePasswordGate';
import { usePermission } from '@/composables/usePermission';
import { useUniqueCheck } from '@/composables/useUniqueCheck';
import { formatPhone } from '@/utils/phone';
import { parseYmd, toYmd } from '@/utils/date';
import { roleLabel, roleSeverity } from '@/utils/labels';
import FieldLabel from '@/Components/FieldLabel.vue';

const props = defineProps({
    users: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    avatarPresets: { type: Array, default: () => [] },
    tempPassword: { type: Object, default: () => ({ value: '', hours: 24 }) },
});

const { can, isAdmin, user: me } = usePermission();
// Xóa người dùng, đặt lại mật khẩu người khác, cấp / bỏ quyền Quản trị viên: hỏi mật khẩu (nhớ 10 phút, quyết định #124)
const { guard, confirmImportant } = usePasswordGate();

/* ---------- Danh sách / thẻ, tìm kiếm, phân trang (ít người nên lọc ngay trên trình duyệt) ---------- */
const { view, canSwitch, showTable } = useListView('users');
const search = ref('');
const first = ref(0);
const rows = ref(15);
const fold = (s) => (s ?? '').toString().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/g, 'd');
const found = computed(() => {
    const q = fold(search.value.trim());
    if (!q) return props.users;
    return props.users.filter((u) => [u.name, u.username, u.phone, u.email].some((v) => fold(v).includes(q)));
});
// Xóa bớt người làm trang đang xem không còn dòng nào thì lùi về trang cuối còn dữ liệu
const start = computed(() => Math.min(first.value, Math.max(0, Math.ceil(found.value.length / rows.value) - 1) * rows.value));
const shown = computed(() => found.value.slice(start.value, start.value + rows.value));
watch(search, () => (first.value = 0));
function onPage(e) {
    rows.value = e.rows;
    first.value = e.first;
}
const emptyText = 'Chưa có người dùng nào khớp với tìm kiếm.';

const dialog = ref(false);
const editing = ref(null);

const form = useForm({
    name: '',
    username: '',
    phone: '',
    email: '',
    birth: null, // Date; gửi lên là birth_date (Y-m-d), không bắt buộc
    password: '',
    role: null,
    avatar_file: null,
    avatar_preset: null,
    remove_avatar: false,
});

// Kiểm tra trùng ngay khi nhập (khi sửa: bỏ qua chính người đang sửa)
const ignoreId = () => editing.value?.id ?? null;
const usernameCheck = useUniqueCheck('username', () => form.username, { ignoreId, original: () => editing.value?.username });
const phoneCheck = useUniqueCheck('phone', () => form.phone, { ignoreId, original: () => editing.value?.phone });
const emailCheck = useUniqueCheck('email', () => form.email, { ignoreId, original: () => editing.value?.email });

// Sửa lại ô nào thì xóa lỗi cũ của ô đó (lỗi từ lần bấm lưu trước)
// Ngày sinh: trước hôm nay, từ năm 1900 (máy chủ kiểm tra lại)
const birthMin = new Date(1900, 0, 1);
const birthMax = (() => {
    const d = new Date();
    d.setDate(d.getDate() - 1);
    return d;
})();
watch(() => form.birth, () => form.clearErrors('birth_date'));
['username', 'phone', 'email', 'name', 'password', 'role'].forEach((f) =>
    watch(() => form[f], () => form.clearErrors(f)),
);

const hasConflict = computed(() =>
    [usernameCheck, phoneCheck, emailCheck].some((c) => c.status === 'taken' || c.status === 'invalid'),
);

// Chỉ quản trị viên mới được gán/sửa vai trò admin
const roleOptions = computed(() =>
    props.roles
        .filter((r) => isAdmin.value || r !== 'admin')
        .map((r) => ({ label: roleLabel(r), value: r })),
);
const canTouch = (u) => isAdmin.value || u.role !== 'admin';
const isSelf = (u) => u.id === me.value?.id;

function resetChecks() {
    [usernameCheck, phoneCheck, emailCheck].forEach((c) => c.reset());
}

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    resetChecks();
    dialog.value = true;
}

function openEdit(u) {
    editing.value = u;
    form.clearErrors();
    form.name = u.name;
    form.username = u.username ?? '';
    form.phone = u.phone ?? '';
    form.email = u.email ?? '';
    form.birth = u.birth_date ? parseYmd(u.birth_date) : null;
    form.password = '';
    form.role = u.role;
    form.avatar_file = null;
    form.avatar_preset = null;
    form.remove_avatar = false;
    resetChecks();
    dialog.value = true;
}

function submit() {
    if (hasConflict.value) return;

    const options = {
        preserveScroll: true,
        forceFormData: true, // có thể kèm file ảnh
        onSuccess: () => {
            dialog.value = false;
            form.reset();
        },
    };
    const target = editing.value;
    const send = () => {
        // Sửa người dùng gửi dạng multipart nên dùng _method=put
        form.transform(({ birth, ...data }) => ({ ...data, birth_date: birth ? toYmd(birth) : '', ...(target ? { _method: 'put' } : {}) }));
        form.post(target ? route('users.update', target.id) : route('users.store'), options);
    };

    const toAdmin = form.role === 'admin';
    const adminChange = target ? toAdmin !== (target.role === 'admin') : toAdmin;
    const resetsOther = !!(target && form.password && !isSelf(target));
    if (!adminChange && !resetsOther) {
        send();
        return;
    }
    const name = form.name.trim() || target?.name || '';
    guard(send, {
        header: adminChange ? (toAdmin ? 'Cấp quyền Quản trị viên' : 'Bỏ quyền Quản trị viên') : 'Đặt lại mật khẩu',
        message: adminChange
            ? toAdmin
                ? `"${name}" sẽ có toàn quyền trong app, kể cả xóa dữ liệu.`
                : `"${name}" sẽ không còn quyền Quản trị viên.`
            : `Đặt mật khẩu mới cho "${name}". Người này phải đổi mật khẩu ở lần đăng nhập tới.`,
        acceptLabel: 'Lưu',
    });
}

/* ---------- Đặt lại mật khẩu về 123456 (quyết định #131) ---------- */
const canReset = (u) => can('users.update') && !isSelf(u);
const resetId = ref(null);
const resetOpen = ref(false);
const resetUser = computed(() => props.users.find((u) => u.id === resetId.value) ?? null);
const loginUrl = route('login');

function resetPassword(u) {
    const { value, hours } = props.tempPassword;
    confirmImportant({
        header: 'Đặt lại mật khẩu',
        message: `Mật khẩu của "${u.name}" sẽ là ${value}, dùng được ${hours} giờ. Người này bị thoát ở mọi máy và phải đặt mật khẩu mới khi đăng nhập lại.`,
        acceptLabel: 'Đặt lại',
        accept: () =>
            router.post(route('users.reset_password', u.id), {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (page.props.flash?.error) return;
                    resetId.value = u.id;
                    resetOpen.value = true;
                },
            }),
    });
}
const tempText = (t) => (t.expired ? 'Mật khẩu tạm đã hết hạn' : `Mật khẩu tạm đến ${t.until}`);

function remove(u) {
    confirmImportant({
        header: 'Xóa người dùng',
        message: `Xóa tài khoản "${u.name}"? Thao tác này không thể hoàn tác.`,
        acceptLabel: 'Xóa',
        danger: true,
        accept: () => router.delete(route('users.destroy', u.id), { preserveScroll: true }),
    });
}
</script>

<template>
    <Head title="Người dùng" />

    <AppLayout title="Người dùng">
        <div class="app-panel app-fill">
            <div class="app-toolbar">
                <IconField class="app-search">
                    <InputIcon class="pi pi-search" />
                    <InputText
                        v-model="search"
                        placeholder="Tìm theo tên, tên đăng nhập, số điện thoại hoặc email"
                        aria-label="Tìm người dùng"
                        data-nocap
                        fluid
                    />
                </IconField>
                <ViewSwitch v-if="canSwitch" v-model="view" />
                <Button v-if="can('users.create')" label="Thêm người dùng" icon="pi pi-plus" @click="openCreate" />
            </div>

            <!-- Dạng danh sách. Server đã xếp tài khoản admin lên đầu, nên không cho đổi thứ tự cột -->
            <DataTable v-if="showTable" :value="shown" dataKey="id">
                <template #empty>{{ emptyText }}</template>

                <Column field="name" header="Họ tên">
                    <template #body="{ data }">
                        <div class="user-cell">
                            <UserAvatar :name="data.name" :url="data.avatar_url" />
                            <span>{{ data.name }}</span>
                        </div>
                    </template>
                </Column>
                <Column field="username" header="Tên đăng nhập">
                    <template #body="{ data }">
                        {{ data.username }}
                        <small v-if="data.temp" class="u-temp" :class="{ 'is-late': data.temp.expired }">{{ tempText(data.temp) }}</small>
                    </template>
                </Column>
                <Column field="phone" header="Số điện thoại">
                    <template #body="{ data }">{{ data.phone ? formatPhone(data.phone) : '—' }}</template>
                </Column>
                <Column field="email" header="Email">
                    <template #body="{ data }">{{ data.email || '—' }}</template>
                </Column>
                <Column field="role" header="Vai trò">
                    <template #body="{ data }">
                        <Tag
                            v-if="data.role"
                            :value="roleLabel(data.role)"
                            :severity="roleSeverity(data.role)"
                        />
                        <span v-else class="field-hint">Chưa có vai trò</span>
                    </template>
                </Column>
                <Column field="created_at" header="Ngày tạo" />
                <Column header="" style="width: 10rem">
                    <template #body="{ data }">
                        <div v-if="canTouch(data)" style="display: flex; gap: 0.25rem; justify-content: flex-end">
                            <Button
                                v-if="can('users.update')"
                                icon="pi pi-pencil"
                                text
                                rounded
                                severity="secondary"
                                aria-label="Sửa"
                                @click="openEdit(data)"
                            />
                            <Button
                                v-if="canReset(data)"
                                icon="pi pi-key"
                                text
                                rounded
                                severity="secondary"
                                aria-label="Đặt lại mật khẩu"
                                title="Đặt lại mật khẩu"
                                @click="resetPassword(data)"
                            />
                            <Button
                                v-if="can('users.delete') && !isSelf(data)"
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
                <div v-if="shown.length" class="app-cards">
                    <article v-for="u in shown" :key="u.id" class="app-lcard">
                        <header class="app-lcard-top">
                            <div class="user-cell app-lcard-who">
                                <UserAvatar :name="u.name" :url="u.avatar_url" />
                                <div>
                                    <h3 class="app-lcard-name">{{ u.name }}</h3>
                                    <p class="app-lcard-sub">{{ u.username }}</p>
                                </div>
                            </div>
                            <Tag v-if="u.role" :value="roleLabel(u.role)" :severity="roleSeverity(u.role)" />
                            <span v-else class="field-hint">Chưa có vai trò</span>
                        </header>
                        <div class="app-lcard-row">
                            <span>Số điện thoại</span>
                            <a v-if="u.phone" :href="`tel:${u.phone}`">{{ formatPhone(u.phone) }}</a>
                            <strong v-else>—</strong>
                        </div>
                        <div class="app-lcard-row"><span>Email</span><strong>{{ u.email || '—' }}</strong></div>
                        <div class="app-lcard-row"><span>Ngày tạo</span><strong>{{ u.created_at }}</strong></div>
                        <small v-if="u.temp" class="u-temp" :class="{ 'is-late': u.temp.expired }">{{ tempText(u.temp) }}</small>
                        <div v-if="canTouch(u) && (can('users.update') || (can('users.delete') && !isSelf(u)))" class="app-lcard-actions">
                            <Button v-if="can('users.update')" label="Sửa" icon="pi pi-pencil" severity="secondary" outlined size="small" @click="openEdit(u)" />
                            <Button v-if="canReset(u)" label="Mật khẩu" icon="pi pi-key" severity="secondary" outlined size="small" :aria-label="`Đặt lại mật khẩu của ${u.name}`" @click="resetPassword(u)" />
                            <Button v-if="can('users.delete') && !isSelf(u)" label="Xóa" icon="pi pi-trash" severity="danger" text size="small" @click="remove(u)" />
                        </div>
                    </article>
                </div>
                <p v-else class="app-cards-empty">{{ emptyText }}</p>
            </template>

            <AppPaginator :first="start" :rows="rows" :total="found.length" @page="onPage" />
        </div>

        <TempPasswordDialog
            v-model:visible="resetOpen"
            :name="resetUser?.name"
            :login="resetUser?.username"
            :url="loginUrl"
            :password="tempPassword.value"
            :until="resetUser?.temp?.until"
        />

        <AppDialog
            v-model:visible="dialog"
            :header="editing ? 'Sửa người dùng' : 'Thêm người dùng'"
            :style="{ width: '32rem' }"
            :breakpoints="{ '640px': '94vw' }"
        >
            <form @submit.prevent="submit" novalidate>
                <AvatarPicker
                    v-model:file="form.avatar_file"
                    v-model:preset="form.avatar_preset"
                    v-model:remove="form.remove_avatar"
                    :name="form.name"
                    :currentUrl="editing?.avatar_url ?? null"
                    :presets="avatarPresets"
                />
                <small v-if="form.errors.avatar_file" class="field-error" style="display: block; margin: -0.5rem 0 1rem">{{ form.errors.avatar_file }}</small>

                <div class="field">
                    <label for="u-name">Họ tên <span class="app-req" aria-hidden="true">*</span></label>
                    <InputText id="u-name" data-cap="words" v-model="form.name" autocomplete="off" fluid :invalid="!!form.errors.name" />
                    <small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="u-username">Tên đăng nhập <span class="app-req" aria-hidden="true">*</span>
                        <template #help>Chữ thường không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.</template>
                    </FieldLabel>
                    <InputText
                        id="u-username"
                        :modelValue="form.username"
                        autocomplete="off"
                        autocapitalize="none"
                        spellcheck="false"
                        fluid
                        :invalid="!!form.errors.username || ['taken', 'invalid'].includes(usernameCheck.status)"
                        @update:modelValue="(v) => (form.username = v.toLowerCase().replace(/\s+/g, ''))"
                        @blur="usernameCheck.check()"
                    />
                    <small v-if="form.errors.username" class="field-error">{{ form.errors.username }}</small>
                    <FieldStatus v-else :status="usernameCheck.status" :message="usernameCheck.message" />
                </div>

                <div class="field">
                    <FieldLabel for="u-phone">Số điện thoại
                        <template #help>Gồm 10 số. Có thể dùng để đăng nhập.</template>
                    </FieldLabel>
                    <PhoneInput
                        id="u-phone"
                        v-model="form.phone"
                        :invalid="!!form.errors.phone || ['taken', 'invalid'].includes(phoneCheck.status)"
                        @blur="phoneCheck.check()"
                    />
                    <small v-if="form.errors.phone" class="field-error">{{ form.errors.phone }}</small>
                    <FieldStatus v-else :status="phoneCheck.status" :message="phoneCheck.message" />
                </div>

                <div class="field">
                    <label for="u-email">Email</label>
                    <InputText
                        id="u-email"
                        v-model="form.email"
                        type="email"
                        autocomplete="off"
                        autocapitalize="none"
                        fluid
                        :invalid="!!form.errors.email || ['taken', 'invalid'].includes(emailCheck.status)"
                        @blur="emailCheck.check()"
                    />
                    <small v-if="form.errors.email" class="field-error">{{ form.errors.email }}</small>
                    <FieldStatus v-else :status="emailCheck.status" :message="emailCheck.message" />
                </div>

                <div class="field">
                    <FieldLabel for="u-birth">Ngày sinh (không bắt buộc)
                        <template #help>Đúng ngày sinh nhật, thú nuôi của người này mang bóng bay ở Vườn thú. Ngày sinh chỉ hiện ở trang này.</template>
                    </FieldLabel>
                    <DatePicker
                        v-model="form.birth"
                        inputId="u-birth"
                        dateFormat="dd/mm/yy"
                        placeholder="dd/mm/yyyy"
                        :minDate="birthMin"
                        :maxDate="birthMax"
                        showIcon
                        showButtonBar
                        fluid
                        :invalid="!!form.errors.birth_date"
                    />
                    <small v-if="form.errors.birth_date" class="field-error">{{ form.errors.birth_date }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="u-password">{{ editing ? 'Mật khẩu mới' : 'Mật khẩu' }}<span v-if="!editing" class="app-req" aria-hidden="true">*</span>
                        <template #help>{{ editing ? 'Bỏ trống nếu không đổi mật khẩu.' : 'Tối thiểu 6 ký tự.' }}</template>
                    </FieldLabel>
                    <Password
                        v-model="form.password"
                        inputId="u-password"
                        :feedback="false"
                        toggleMask
                        autocomplete="new-password"
                        fluid
                        :invalid="!!form.errors.password"
                    />
                    <small v-if="form.errors.password" class="field-error">{{ form.errors.password }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="u-role">Vai trò <span class="app-req" aria-hidden="true">*</span>
                        <template v-if="editing && isSelf(editing)" #help>Bạn không thể đổi vai trò của chính mình.</template>
                    </FieldLabel>
                    <Select
                        v-model="form.role"
                        inputId="u-role"
                        :options="roleOptions"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Chọn vai trò"
                        :disabled="editing && isSelf(editing)"
                        fluid
                        :invalid="!!form.errors.role"
                    />
                    <small v-if="form.errors.role" class="field-error">{{ form.errors.role }}</small>
                </div>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined @click="dialog = false" />
                    <Button
                        type="submit"
                        :label="editing ? 'Lưu thay đổi' : 'Thêm người dùng'"
                        :loading="form.processing"
                        :disabled="hasConflict"
                    />
                </div>
            </form>
        </AppDialog>
    </AppLayout>
</template>
