<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';
import { usePasswordGate } from '@/composables/usePasswordGate';
import { fileSize } from '@/utils/fileSize';
import { postJson } from '@/utils/postJson';

/*
 * Hệ thống → Dữ liệu > Sao lưu (chỉ quản trị viên): tạo bản sao lưu, tải về, gửi lên Google Drive.
 * Gửi Drive chạy lần lượt từng phần (server chia file lớn) để không vướng giới hạn thời gian của hosting.
 * Tải về, xóa bản sao lưu, kết nối / ngắt Drive hỏi mật khẩu (nhớ 10 phút, quyết định #124).
 */
const props = defineProps({
    backups: { type: Array, default: () => [] }, // [{ name, kind, size, created_at, sent_at, stores: ['Ảnh công việc'] }]
    keep: { type: Number, default: 5 },
    drive: { type: Object, required: true }, // { url, folder, script }
    stores: { type: Array, default: () => [] }, // kho ảnh không kèm sẵn (quyết định #151): [{ key, label, count, bytes }]
});

const { guard, confirmImportant } = usePasswordGate();
const stay = { preserveScroll: true, preserveState: true };

/* ---- Tạo, xóa ---- */
const creating = ref(false);
const withStores = ref([]); // mỗi lần đều phải tự tích: ảnh kèm theo bị nhân lên theo số bản giữ lại
const lower = (s) => s.charAt(0).toLowerCase() + s.slice(1);
const number = new Intl.NumberFormat('vi-VN');
function create() {
    router.post(route('app-data.backups.store'), { stores: withStores.value }, {
        ...stay,
        onStart: () => (creating.value = true),
        onSuccess: () => (withStores.value = []),
        onFinish: () => (creating.value = false),
    });
}
function remove(b) {
    confirmImportant({
        header: 'Xóa bản sao lưu',
        message: `Xóa bản sao lưu ${when(b.created_at)} khỏi máy chủ? Bản đã tải về hoặc đã lên Drive vẫn còn.`,
        acceptLabel: 'Xóa',
        danger: true,
        accept: () => router.delete(route('app-data.backups.destroy', b.name), stay),
    });
}
function download(b) {
    guard(
        () => {
            const a = document.createElement('a');
            a.href = route('app-data.backups.download', b.name);
            a.download = b.name;
            document.body.append(a);
            a.click();
            a.remove();
        },
        { header: 'Tải bản sao lưu', message: `Tải về bản ${when(b.created_at)}. File chứa thông tin khách hàng nên hãy giữ riêng tư.`, acceptLabel: 'Tải về' },
    );
}

/* ---- Gửi lên Drive ---- */
const sending = ref(null); // tên file đang gửi
const progress = ref('');
const result = ref(null); // { ok, message }
async function send(b) {
    sending.value = b.name;
    result.value = null;
    progress.value = 'Đang gửi…';
    try {
        for (let part = 0; ; part++) {
            const r = await postJson(route('app-data.backups.drive', b.name), { part });
            if (!r.ok) {
                result.value = { ok: false, message: r.message ?? 'Không gửi được lên Drive.' };
                return;
            }
            if (r.done) break;
            progress.value = `Đang gửi ${r.sent}/${r.total}`;
        }
        result.value = { ok: true, message: `Đã gửi bản ${when(b.created_at)} lên Google Drive.` };
        router.reload({ only: ['data'] });
    } finally {
        sending.value = null;
    }
}

/* ---- Kết nối Drive ---- */
const setup = ref(false);
const driveForm = useForm({ url: '' });
watch(() => driveForm.url, () => driveForm.clearErrors('url'));
const connected = computed(() => !!props.drive.url);
const connect = () =>
    guard(
        () =>
            driveForm.put(route('app-data.drive.connect'), {
                ...stay,
                onSuccess: () => {
                    driveForm.reset();
                    setup.value = false;
                },
            }),
        { header: 'Kết nối Google Drive', message: 'Bản sao lưu sẽ được gửi vào Google Drive theo đường dẫn vừa dán.', acceptLabel: 'Kiểm tra và lưu' },
    );
function disconnect() {
    confirmImportant({
        header: 'Ngắt kết nối Google Drive',
        message: 'App sẽ không gửi được bản sao lưu lên Drive nữa. File đã có trên Drive vẫn còn.',
        acceptLabel: 'Ngắt kết nối',
        accept: () => router.delete(route('app-data.drive.disconnect'), stay),
    });
}
const copied = ref(false);
const showCode = ref(false);
async function copyScript() {
    try {
        await navigator.clipboard.writeText(props.drive.script);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        showCode.value = true; // trình duyệt chặn chép (vd. http): hiện mã để chép tay
    }
}

const pad = (n) => String(n).padStart(2, '0');
function when(iso) {
    const d = new Date(iso);
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}
</script>

<template>
    <section class="app-panel dt-panel" aria-labelledby="dt-backup-title">
        <div class="app-toolbar">
            <h2 id="dt-backup-title" class="dt-title">
                Sao lưu
                <HelpTip>
                    Mỗi bản là một file zip gồm toàn bộ dữ liệu và ảnh sản phẩm, logo, ảnh đại diện, lưu trên máy chủ. App giữ {{ keep }} bản gần nhất, bản cũ hơn tự xóa.
                    <template v-for="s in stores" :key="s.key">{{ s.label }} chỉ có trong bản sao lưu khi bạn tích ô "Kèm {{ lower(s.label) }}", để không tốn chỗ gấp {{ keep }} lần; riêng bản tự tạo trước khi xóa các ảnh này thì luôn kèm. </template>
                    Trong file có hướng dẫn khôi phục. File chứa thông tin khách hàng nên hãy giữ riêng tư.
                </HelpTip>
            </h2>
            <div class="dt-make">
                <label v-for="s in stores.filter((x) => x.count)" :key="s.key" class="dt-with" :for="`dt-with-${s.key}`">
                    <Checkbox v-model="withStores" :value="s.key" :inputId="`dt-with-${s.key}`" :disabled="creating" />
                    <span>Kèm {{ lower(s.label) }} <small>thêm khoảng {{ fileSize(s.bytes) }}, {{ number.format(s.count) }} ảnh</small></span>
                </label>
                <Button label="Tạo bản sao lưu" icon="pi pi-save" :loading="creating" @click="create" />
            </div>
        </div>

        <div class="ap-body dt-body">
            <p v-if="result" class="dt-result" :class="result.ok ? 'is-ok' : 'is-fail'" role="status">
                <i :class="result.ok ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" aria-hidden="true" />
                {{ result.message }}
            </p>

            <p v-if="!backups.length" class="dt-empty">Chưa có bản sao lưu nào.</p>
            <ul v-else class="dt-list">
                <li v-for="b in backups" :key="b.name" class="dt-row">
                    <div class="dt-row-text">
                        <strong>{{ when(b.created_at) }}</strong>
                        <span>
                            {{ fileSize(b.size) }}<template v-for="s in b.stores" :key="s"> · Có {{ lower(s) }}</template><template v-if="b.kind === 'truoc-khi-xoa'"> · Tự tạo trước khi xóa</template><template v-if="b.sent_at"> · <i class="pi pi-check" aria-hidden="true" /> Đã lên Drive</template>
                        </span>
                    </div>
                    <div class="dt-row-actions">
                        <a
                            class="dt-link"
                            :href="route('app-data.backups.download', b.name)"
                            :download="b.name"
                            :aria-label="`Tải về bản ${when(b.created_at)}`"
                            @click.prevent="download(b)"
                        >
                            <i class="pi pi-download" aria-hidden="true" /> Tải về
                        </a>
                        <Button
                            v-if="connected"
                            :label="sending === b.name ? progress : 'Lên Drive'"
                            :aria-label="`Gửi bản ${when(b.created_at)} lên Google Drive`"
                            icon="pi pi-cloud-upload"
                            severity="secondary"
                            outlined
                            :loading="sending === b.name"
                            :disabled="!!sending"
                            @click="send(b)"
                        />
                        <Button icon="pi pi-trash" severity="danger" text :aria-label="`Xóa bản ${when(b.created_at)}`" :disabled="!!sending" @click="remove(b)" />
                    </div>
                </li>
            </ul>

            <div class="dt-drive">
                <div class="dt-drive-head">
                    <i class="pi pi-google" aria-hidden="true" />
                    <span v-if="connected" class="dt-drive-state">
                        Đã kết nối Google Drive
                        <a v-if="drive.folder" :href="drive.folder" target="_blank" rel="noopener">Mở thư mục</a>
                    </span>
                    <span v-else class="dt-drive-state">Chưa kết nối Google Drive</span>
                    <Button v-if="connected" label="Ngắt kết nối" size="small" severity="secondary" text @click="disconnect" />
                    <Button
                        v-else
                        :label="setup ? 'Đóng' : 'Kết nối'"
                        size="small"
                        severity="secondary"
                        outlined
                        :aria-expanded="setup"
                        @click="setup = !setup"
                    />
                </div>

                <form v-if="setup && !connected" class="dt-setup" novalidate @submit.prevent="connect">
                    <p class="dt-setup-note">Làm một lần, khoảng 5 phút, nên làm trên máy tính. Miễn phí, không cần thẻ.</p>
                    <ol>
                        <li>
                            Bấm chép đoạn mã:
                            <Button type="button" :label="copied ? 'Đã chép' : 'Chép mã'" :icon="copied ? 'pi pi-check' : 'pi pi-copy'" size="small" severity="secondary" outlined @click="copyScript" />
                            <button type="button" class="dt-textbtn" @click="showCode = !showCode">{{ showCode ? 'Ẩn mã' : 'Xem mã' }}</button>
                            <textarea v-if="showCode" class="dt-code" readonly rows="8" aria-label="Đoạn mã" :value="drive.script" @focus="$event.target.select()" />
                        </li>
                        <li>Mở <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener">script.google.com</a> bằng tài khoản Google sẽ chứa bản sao lưu.</li>
                        <li>Xóa hết chữ có sẵn trong khung, dán mã vào, bấm biểu tượng <b>Lưu</b>.</li>
                        <li>Góc trên bên phải bấm <b>Triển khai</b> &gt; <b>Triển khai mới</b> (New deployment). Cạnh "Chọn loại" bấm bánh răng, chọn <b>Ứng dụng web</b> (Web app).</li>
                        <li>Mục chạy dưới danh nghĩa ai (Execute as) chọn <b>Tôi</b> (Me). Mục ai có quyền truy cập (Who has access) chọn <b>Bất kỳ ai</b> (Anyone), không chọn loại "có Tài khoản Google". Bấm <b>Triển khai</b>.</li>
                        <li>Bấm <b>Ủy quyền truy cập</b> (Authorize access) và chọn tài khoản. Google báo "chưa xác minh ứng dụng" vì đây là mã của riêng bạn: bấm <b>Nâng cao</b> (Advanced) &gt; <b>Đi tới…</b> (Go to…) &gt; <b>Cho phép</b> (Allow).</li>
                        <li>Chép <b>URL</b> của ứng dụng web (kết thúc bằng <code>/exec</code>) và dán vào đây:</li>
                    </ol>

                    <div class="field">
                        <FieldLabel for="dt-drive-url">Đường dẫn ứng dụng web
                            <template #help>"Bất kỳ ai" chỉ có nghĩa là app gọi được đường dẫn này. Đoạn mã từ chối mọi yêu cầu không có khóa riêng của app bạn, và chỉ tạo file trong thư mục "Sao lưu POS".</template>
                        </FieldLabel>
                        <div class="dt-inline">
                            <InputText
                                id="dt-drive-url"
                                v-model.trim="driveForm.url"
                                type="url"
                                autocomplete="off"
                                spellcheck="false"
                                placeholder="https://script.google.com/macros/s/…/exec"
                                fluid
                                :invalid="!!driveForm.errors.url"
                            />
                            <Button type="submit" label="Kiểm tra và lưu" icon="pi pi-check" :loading="driveForm.processing" :disabled="!driveForm.url" />
                        </div>
                        <small v-if="driveForm.errors.url" class="field-error" role="alert">{{ driveForm.errors.url }}</small>
                    </div>
                </form>
            </div>
        </div>
    </section>
</template>

<style>
.dt-panel { margin-top: 1rem; }
.dt-title { display: flex; align-items: center; gap: 0.25rem; margin: 0; font-size: 1.02rem; font-weight: 600; }
.dt-make { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--app-gap-btn) var(--app-gap-md); }
.dt-make .p-button { min-height: 2.75rem; }
.dt-with { display: flex; align-items: center; gap: 0.6rem; min-height: 2.75rem; font-size: 0.92rem; cursor: pointer; }
.dt-with span { min-width: 0; }
.dt-with small { display: block; color: var(--app-muted); font-size: 0.82rem; }
.dt-body { display: grid; gap: 0.9rem; }
.dt-empty { margin: 0; color: var(--app-muted); font-size: 0.9rem; }
.dt-result { display: flex; align-items: flex-start; gap: 0.5rem; margin: 0; padding: 0.6rem 0.8rem; border-radius: 0.7rem; font-size: 0.9rem; }
.dt-result .pi { margin-top: 0.2rem; }
.dt-result.is-ok { background: #dcfce7; color: #166534; }
.dt-result.is-fail { background: #fee2e2; color: #991b1b; }
.dt-list { display: grid; gap: 0.5rem; margin: 0; padding: 0; list-style: none; }
.dt-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem 1rem; padding: 0.6rem 0.8rem; border: 1px solid var(--app-line); border-radius: 0.9rem; background: rgba(255, 255, 255, 0.6); }
.dt-row-text { display: grid; gap: 0.1rem; min-width: 0; }
.dt-row-text strong { font-size: 0.95rem; font-variant-numeric: tabular-nums; }
.dt-row-text span { color: var(--app-muted); font-size: 0.84rem; }
.dt-row-text .pi { font-size: 0.75rem; color: #15803d; }
.dt-row-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 0.4rem; }
.dt-row-actions .p-button, .dt-link { min-height: 2.75rem; }
.dt-row-actions .p-button-icon-only { min-width: 2.75rem; }
.dt-link { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0 0.9rem; border: 1px solid var(--app-line); border-radius: 0.5rem; background: #fff; color: var(--app-primary); font-weight: 500; text-decoration: none; }
.dt-link:hover { background: var(--app-primary-soft); }
.dt-link:focus-visible, .dt-textbtn:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.dt-drive { padding-top: 0.9rem; border-top: 1px solid var(--app-line); }
.dt-drive-head { display: flex; flex-wrap: wrap; align-items: center; gap: 0.6rem; }
.dt-drive-head .p-button { min-height: 2.75rem; }
.dt-drive-state { flex: 1; min-width: 0; font-size: 0.92rem; }
.dt-drive-state a { margin-left: 0.4rem; color: var(--app-primary); font-weight: 600; }
.dt-setup { margin-top: 0.75rem; }
.dt-setup .field { margin-bottom: 0; }
.dt-setup-note { margin: 0 0 0.5rem; color: var(--app-muted); font-size: 0.88rem; }
.dt-setup ol { display: grid; gap: 0.6rem; margin: 0 0 1rem; padding-left: 1.4rem; list-style: decimal; font-size: 0.92rem; line-height: 1.5; }
.dt-setup a { color: var(--app-primary); font-weight: 600; }
.dt-textbtn { min-height: 2.75rem; padding: 0 0.5rem; border: 0; background: none; color: var(--app-primary); font: inherit; font-weight: 500; cursor: pointer; }
.dt-code { display: block; width: 100%; margin-top: 0.5rem; padding: 0.6rem; border: 1px solid var(--app-line); border-radius: 0.6rem; background: #fff; font-family: ui-monospace, monospace; font-size: 0.78rem; line-height: 1.45; resize: vertical; }
.dt-inline { display: flex; gap: 0.5rem; }
.dt-inline > .p-inputtext { flex: 1; min-width: 0; }
.dt-inline > .p-button { flex: none; }
@media (max-width: 639px) {
    .dt-make { width: 100%; }
    .dt-with, .dt-make .p-button { flex: 1 1 100%; }
    .dt-row-actions { width: 100%; }
    .dt-row-actions .dt-link, .dt-row-actions .p-button:not(.p-button-icon-only) { flex: 1; justify-content: center; }
    .dt-inline { flex-direction: column; }
    .dt-inline > .p-button { min-height: 2.75rem; }
}
</style>
