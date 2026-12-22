<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import SelectButton from 'primevue/selectbutton';
import AppDialog from '@/Components/AppDialog.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';
import { useFeatures } from '@/composables/useFeatures';

/*
 * Hệ thống → Dữ liệu > Dữ liệu mẫu (chỉ quản trị viên, quyết định #125). Tạo: chỉ khi web trống (server gửi `blockers`),
 * chọn số ngày có hóa đơn, đặt mật khẩu chung cho 5 tài khoản mẫu, nhập mật khẩu của mình.
 * Xóa dữ liệu mẫu: xóa mọi dữ liệu (cả phần nhập thêm khi thử) + tài khoản mẫu, giữ cài đặt; chữ xác nhận + mật khẩu.
 */
const props = defineProps({
    demo: { type: Object, required: true }, // { accounts: [{ username, name, role }], blockers: [], days: [], defaultDays }
    sets: { type: Array, default: () => [] }, // các mục của phần Xóa dữ liệu (để ghi số lượng sẽ mất)
    word: { type: String, required: true }, // chữ phải gõ khi xóa
});

const { on } = useFeatures();
const number = new Intl.NumberFormat('vi-VN');
const has = computed(() => props.demo.accounts.length > 0);
const blocked = computed(() => props.demo.blockers.length > 0);
const dayOptions = computed(() => props.demo.days.map((d) => ({ label: `${d} ngày`, value: d })));
const willMake = computed(() =>
    [
        '5 nhân viên mẫu',
        '30 sản phẩm và phiếu nhập kho',
        '10 dịch vụ',
        on('packages') && 'combo, liệu trình và gói của khách',
        '25 khách hàng',
        'hóa đơn mỗi ngày, trả hàng, công nợ',
        on('appointments') && 'lịch hẹn',
        'chấm công, yêu cầu sửa giờ, chốt công',
    ].filter(Boolean),
);
const lossText = computed(
    () =>
        props.sets
            .flatMap((s) => s.counts)
            .filter((c) => c.value > 0)
            .map((c) => `${number.format(c.value)} ${c.label}`)
            .join(' · ') || 'chưa có dữ liệu',
);
const plain = (s) => s.normalize('NFD').replace(/\p{M}/gu, '').replace(/đ/gi, 'd').replace(/\s+/g, ' ').trim().toUpperCase();

/* ---- Tạo ---- */
const creating = ref(false);
const createForm = useForm({ days: props.demo.defaultDays, demo_password: '', password: '' });
const canCreate = computed(() => createForm.demo_password.length >= 6 && createForm.password !== '');
watch(() => createForm.demo_password, () => createForm.clearErrors('demo_password'));
watch(() => createForm.password, (v) => v && createForm.clearErrors('password')); // sai mật khẩu thì ô bị làm trống
function openCreate() {
    createForm.reset();
    createForm.clearErrors();
    creating.value = true;
}
function submitCreate() {
    if (!canCreate.value || createForm.processing) return;
    createForm.post(route('app-data.demo.store'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            creating.value = false;
            createForm.reset();
        },
        onError: () => createForm.reset('password'),
    });
}

/* ---- Xóa ---- */
const wiping = ref(false);
const wipeForm = useForm({ confirm: '', password: '' });
const canWipe = computed(() => plain(wipeForm.confirm) === props.word && wipeForm.password !== '');
watch(() => wipeForm.confirm, () => wipeForm.clearErrors('confirm'));
watch(() => wipeForm.password, (v) => v && wipeForm.clearErrors('password'));
function openWipe() {
    wipeForm.reset();
    wipeForm.clearErrors();
    wiping.value = true;
}
function submitWipe() {
    if (!canWipe.value || wipeForm.processing) return;
    wipeForm.delete(route('app-data.demo.destroy'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            wiping.value = false;
            wipeForm.reset();
        },
        onError: () => wipeForm.reset('password'),
    });
}
</script>

<template>
    <section class="app-panel dt-panel" aria-labelledby="dm-title">
        <div class="app-toolbar">
            <h2 id="dm-title" class="dt-title">
                Dữ liệu mẫu
                <HelpTip>
                    Tạo sẵn dữ liệu giống cửa hàng đang bán để thử app: {{ willMake.join(', ') }}. Phần đang tắt ở Loại cửa hàng thì không tạo.
                    Thử xong bấm Xóa dữ liệu mẫu để web trống trở lại.
                </HelpTip>
            </h2>
        </div>

        <div class="ap-body dt-body">
            <template v-if="has">
                <p class="dm-note">
                    <i class="pi pi-info-circle" aria-hidden="true" />
                    <span>Web đang có dữ liệu mẫu. Đăng nhập thử bằng các tài khoản dưới đây, mật khẩu là mật khẩu bạn đặt lúc tạo.</span>
                </p>
                <ul class="dm-accounts">
                    <li v-for="a in demo.accounts" :key="a.username">
                        <strong>{{ a.username }}</strong>
                        <span>{{ a.name }} · {{ a.role }}</span>
                    </li>
                </ul>
                <div class="wd-foot">
                    <span class="wd-picked">Xóa luôn cả phần bạn nhập thêm khi thử.</span>
                    <Button label="Xóa dữ liệu mẫu" icon="pi pi-trash" severity="danger" @click="openWipe" />
                </div>
            </template>

            <template v-else>
                <p v-if="blocked" class="dm-note is-locked" role="status">
                    <i class="pi pi-lock" aria-hidden="true" />
                    <span>Chỉ tạo được khi web trống, để dữ liệu mẫu không lẫn với dữ liệu thật. Web đang có: {{ demo.blockers.join(', ') }}.</span>
                </p>
                <p v-else class="dm-note">
                    <i class="pi pi-check-circle" aria-hidden="true" />
                    <span>Web đang trống, tạo được dữ liệu mẫu.</span>
                </p>
                <div class="wd-foot">
                    <span />
                    <Button label="Tạo dữ liệu mẫu" icon="pi pi-database" :disabled="blocked" @click="openCreate" />
                </div>
            </template>
        </div>

        <AppDialog
            v-model:visible="creating"
            header="Tạo dữ liệu mẫu"
            :style="{ width: '30rem' }"
            :closable="!createForm.processing"
            :closeOnEscape="!createForm.processing"
            :focusFirst="false"
        >
            <form novalidate @submit.prevent="submitCreate">
                <div class="field">
                    <FieldLabel>
                        Có hóa đơn trong
                        <template #help>Hóa đơn, chấm công rải đều mỗi ngày, tính lùi từ hôm nay. Càng nhiều ngày thì tạo càng lâu.</template>
                    </FieldLabel>
                    <SelectButton
                        v-model="createForm.days"
                        :options="dayOptions"
                        optionLabel="label"
                        optionValue="value"
                        :allowEmpty="false"
                        :disabled="createForm.processing"
                        aria-label="Số ngày có hóa đơn"
                    />
                    <small v-if="createForm.errors.days" class="field-error" role="alert">{{ createForm.errors.days }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="dm-demo-password">
                        Mật khẩu cho 5 tài khoản mẫu <span class="app-req" aria-hidden="true">*</span>
                        <template #help>Dùng chung cho demo.quanly, demo.thungan1, demo.thungan2, demo.kho, demo.ktv. Tối thiểu 6 ký tự. Không bị bắt đổi ở lần đăng nhập đầu.</template>
                    </FieldLabel>
                    <Password
                        v-model="createForm.demo_password"
                        inputId="dm-demo-password"
                        :feedback="false"
                        toggleMask
                        autocomplete="new-password"
                        fluid
                        :disabled="createForm.processing"
                        :invalid="!!createForm.errors.demo_password"
                    />
                    <small v-if="createForm.errors.demo_password" class="field-error" role="alert">{{ createForm.errors.demo_password }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="dm-password">Mật khẩu của bạn <span class="app-req" aria-hidden="true">*</span></FieldLabel>
                    <Password
                        v-model="createForm.password"
                        inputId="dm-password"
                        :feedback="false"
                        toggleMask
                        autocomplete="current-password"
                        fluid
                        :disabled="createForm.processing"
                        :invalid="!!createForm.errors.password"
                    />
                    <small v-if="createForm.errors.password" class="field-error" role="alert">{{ createForm.errors.password }}</small>
                </div>
                <p v-if="createForm.processing" class="wd-wait" role="status">Đang tạo, có thể mất đến 1 phút, đừng đóng trang…</p>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined :disabled="createForm.processing" @click="creating = false" />
                    <Button type="submit" label="Tạo dữ liệu mẫu" icon="pi pi-database" :loading="createForm.processing" :disabled="!canCreate" />
                </div>
            </form>
        </AppDialog>

        <AppDialog
            v-model:visible="wiping"
            header="Xóa dữ liệu mẫu?"
            :style="{ width: '32rem' }"
            :closable="!wipeForm.processing"
            :closeOnEscape="!wipeForm.processing"
        >
            <form novalidate @submit.prevent="submitWipe">
                <div class="wd-summary">
                    <p><b>Sẽ xóa hết:</b> {{ lossText }}, kể cả phần bạn nhập thêm khi thử, và {{ demo.accounts.length }} tài khoản mẫu. Số hóa đơn, mã chứng từ đánh lại từ đầu.</p>
                    <p><b>Giữ lại:</b> cài đặt, vai trò và các tài khoản khác. App tự sao lưu trước khi xóa.</p>
                </div>

                <div class="field">
                    <label for="dm-confirm">Gõ <b class="wd-word">{{ word }}</b> để xác nhận <span class="app-req" aria-hidden="true">*</span></label>
                    <InputText
                        id="dm-confirm"
                        v-model="wipeForm.confirm"
                        autocomplete="off"
                        autocapitalize="characters"
                        spellcheck="false"
                        data-nocap
                        fluid
                        :disabled="wipeForm.processing"
                        :invalid="!!wipeForm.errors.confirm"
                    />
                    <small v-if="wipeForm.errors.confirm" class="field-error" role="alert">{{ wipeForm.errors.confirm }}</small>
                </div>

                <div class="field">
                    <FieldLabel for="dm-wipe-password">Mật khẩu của bạn <span class="app-req" aria-hidden="true">*</span></FieldLabel>
                    <Password
                        v-model="wipeForm.password"
                        inputId="dm-wipe-password"
                        :feedback="false"
                        toggleMask
                        autocomplete="current-password"
                        fluid
                        :disabled="wipeForm.processing"
                        :invalid="!!wipeForm.errors.password"
                    />
                    <small v-if="wipeForm.errors.password" class="field-error" role="alert">{{ wipeForm.errors.password }}</small>
                </div>
                <p v-if="wipeForm.processing" class="wd-wait" role="status">Đang sao lưu rồi xóa, đừng đóng trang…</p>

                <div class="dialog-actions">
                    <Button type="button" label="Hủy" severity="secondary" outlined :disabled="wipeForm.processing" @click="wiping = false" />
                    <Button type="submit" label="Xóa dữ liệu mẫu" icon="pi pi-trash" severity="danger" :loading="wipeForm.processing" :disabled="!canWipe" />
                </div>
            </form>
        </AppDialog>
    </section>
</template>

<style>
.dm-note { display: flex; align-items: flex-start; gap: var(--app-gap-xs); margin: 0; line-height: 1.5; font-size: 0.92rem; }
.dm-note .pi { margin-top: 0.2rem; color: var(--app-primary); }
.dm-note.is-locked { color: var(--app-muted); }
.dm-note.is-locked .pi { color: var(--app-muted); }
.dm-accounts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 14rem), 1fr)); gap: var(--app-gap-xs) var(--app-gap-sm); margin: 0; padding: 0; list-style: none; }
.dm-accounts li { display: grid; gap: 0.1rem; padding: 0.55rem 0.8rem; border: 1px solid var(--app-line); border-radius: 0.8rem; background: rgba(255, 255, 255, 0.6); }
.dm-accounts strong { font-size: 0.92rem; }
.dm-accounts span { color: var(--app-muted); font-size: 0.82rem; }
</style>
