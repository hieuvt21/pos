<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Tab from 'primevue/tab';
import TabList from 'primevue/tablist';
import TabPanel from 'primevue/tabpanel';
import TabPanels from 'primevue/tabpanels';
import Tabs from 'primevue/tabs';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import AppLayout from '@/Layouts/AppLayout.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';

const props = defineProps({
    telegram: { type: Object, required: true },
    email: { type: Object, required: true },
    types: { type: Array, default: () => [] },
    ready: { type: Object, required: true },
    deliveries: { type: Array, default: () => [] },
});

const tab = ref('types');
// Mỗi phần lưu riêng; preserveState để không nhảy về tab đầu
const saveOptions = { preserveScroll: true, preserveState: true };

const CHANNELS = [
    { key: 'app', label: 'App', icon: 'pi pi-bell', hint: 'Chuông trên thanh trên + thông báo đẩy về máy' },
    { key: 'telegram', label: 'Telegram', icon: 'pi pi-send', hint: 'Gửi vào nhóm / chat Telegram của cửa hàng' },
    { key: 'email', label: 'Email', icon: 'pi pi-envelope', hint: 'Gửi tới các email nhận' },
];

/* ============ Gọi JSON (gửi thử, tìm nhóm) ============ */
function xsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}
async function post(url, body) {
    const res = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf(),
        },
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (res.status === 422) return { ok: false, errors: data.errors ?? {}, message: data.message };
    if (res.status === 429) return { ok: false, message: 'Bấm quá nhanh, đợi một phút rồi thử lại.' };
    if (!res.ok) return { ok: false, message: `Lỗi máy chủ (${res.status}).` };
    return data;
}
const firstErrors = (errors) => Object.fromEntries(Object.entries(errors ?? {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v]));

/* ============ Loại thông báo ============ */
const typesForm = useForm({
    types: Object.fromEntries(props.types.map((t) => [t.key, { ...t.route }])),
});
const saveTypes = () => typesForm.put(route('notify-settings.types'), saveOptions);

/* ============ Telegram ============ */
const tgForm = useForm({
    enabled: props.telegram.enabled,
    token: '',
    chat_id: props.telegram.chat_id,
    chat_title: props.telegram.chat_title,
});
const tgBot = ref(props.telegram.bot);
const tgChats = ref([]);
const tgBusy = ref('');
const tgResult = ref(null); // { ok, message }

const chatOptions = computed(() => {
    const list = tgChats.value.map((c) => ({ ...c, label: `${c.title} · ${c.type}` }));
    if (tgForm.chat_id && !list.some((c) => c.id === tgForm.chat_id)) {
        list.unshift({ id: tgForm.chat_id, title: tgForm.chat_title || tgForm.chat_id, label: tgForm.chat_title || tgForm.chat_id });
    }
    return list;
});
function pickChat(id) {
    const chat = chatOptions.value.find((c) => c.id === id);
    tgForm.chat_id = id ?? '';
    tgForm.chat_title = chat?.title ?? '';
}

async function findChats() {
    tgBusy.value = 'chats';
    tgResult.value = null;
    tgForm.clearErrors('token');
    try {
        const r = await post(route('notify-settings.telegram.chats'), { token: tgForm.token });
        if (r.errors) {
            tgForm.setError(firstErrors(r.errors));
            return;
        }
        if (!r.ok) {
            tgResult.value = { ok: false, message: r.message };
            return;
        }
        tgBot.value = r.bot;
        tgChats.value = r.chats;
        if (r.chats.length === 1 && !tgForm.chat_id) pickChat(r.chats[0].id);
        tgResult.value = r.message ? { ok: false, message: r.message } : { ok: true, message: `Tìm thấy ${r.chats.length} nhóm / chat. Chọn nơi nhận bên dưới.` };
    } catch {
        tgResult.value = { ok: false, message: 'Không gửi được yêu cầu. Kiểm tra mạng.' };
    } finally {
        tgBusy.value = '';
    }
}

async function testChannel(channel, form, result, busy) {
    busy.value = 'test';
    result.value = null;
    form.clearErrors();
    try {
        const r = await post(route('notify-settings.test', channel), form.data());
        if (r.errors) {
            form.setError(firstErrors(r.errors));
            result.value = { ok: false, message: 'Chưa gửi được: kiểm tra lại các ô báo đỏ.' };
            return;
        }
        result.value = { ok: !!r.ok, message: r.message };
    } catch {
        result.value = { ok: false, message: 'Không gửi được yêu cầu. Kiểm tra mạng.' };
    } finally {
        busy.value = '';
    }
}
const testTelegram = () => testChannel('telegram', tgForm, tgResult, tgBusy);
const saveTelegram = () =>
    tgForm.put(route('notify-settings.telegram'), { ...saveOptions, onSuccess: () => tgForm.reset('token') });

/* ============ Email ============ */
const mailForm = useForm({
    enabled: props.email.enabled,
    host: props.email.host,
    port: props.email.port,
    username: props.email.username,
    password: '',
    from_name: props.email.from_name,
    to: props.email.to,
});
const mailBusy = ref('');
const mailResult = ref(null);
const portOptions = [
    { label: '587 (STARTTLS, khuyên dùng)', value: 587 },
    { label: '465 (SSL)', value: 465 },
    { label: '25', value: 25 },
    { label: '2525', value: 2525 },
];
const isGmail = computed(() => /gmail/i.test(mailForm.host));
const testEmail = () => testChannel('email', mailForm, mailResult, mailBusy);
const saveEmail = () =>
    mailForm.put(route('notify-settings.email'), { ...saveOptions, onSuccess: () => mailForm.reset('password') });

/* ============ Nhật ký ============ */
const STATUS = {
    sent: { label: 'Đã gửi', cls: 'is-ok', icon: 'pi pi-check-circle' },
    failed: { label: 'Lỗi', cls: 'is-fail', icon: 'pi pi-times-circle' },
    pending: { label: 'Đang chờ', cls: 'is-wait', icon: 'pi pi-clock' },
};
const retrying = ref(null);
function retry(d) {
    retrying.value = d.id;
    router.post(route('notify-settings.retry', d.id), {}, { ...saveOptions, onFinish: () => (retrying.value = null) });
}
const failedCount = computed(() => props.deliveries.filter((d) => d.status === 'failed').length);
</script>

<template>
    <Head title="Thông báo" />

    <AppLayout title="Thông báo">
        <div class="app-panel app-fill st-tabs">
            <Tabs v-model:value="tab" scrollable>
                <TabList>
                    <Tab value="types">Loại thông báo</Tab>
                    <Tab value="telegram">
                        Telegram <i v-if="ready.telegram" class="pi pi-check-circle nt-on" aria-label="đang bật" />
                    </Tab>
                    <Tab value="email">
                        Email <i v-if="ready.email" class="pi pi-check-circle nt-on" aria-label="đang bật" />
                    </Tab>
                    <Tab value="log">
                        Nhật ký gửi <span v-if="failedCount" class="nt-badge">{{ failedCount }}</span>
                    </Tab>
                </TabList>

                <TabPanels>
                    <!-- ============ Loại thông báo ============ -->
                    <TabPanel value="types">
                        <form class="st-form nt-form" novalidate @submit.prevent="saveTypes">
                            <p class="ap-note">
                                Chọn mỗi loại thông báo gửi qua kênh nào. <strong>App</strong> gửi tới đúng người liên quan;
                                <strong>Telegram</strong> và <strong>Email</strong> gửi một tin chung cho cửa hàng.
                            </p>

                            <p v-if="!types.length" class="field-hint">Chưa có module nào gửi thông báo.</p>

                            <div v-else class="nt-matrix" role="table" aria-label="Loại thông báo và kênh gửi">
                                <div class="nt-mrow nt-mhead" role="row">
                                    <span role="columnheader">Loại thông báo</span>
                                    <span v-for="c in CHANNELS" :key="c.key" role="columnheader" class="nt-mch" :title="c.hint">
                                        <i :class="c.icon" aria-hidden="true" /> {{ c.label }}
                                    </span>
                                </div>
                                <div v-for="t in types" :key="t.key" class="nt-mrow" role="row">
                                    <span role="cell" class="nt-mtype">
                                        <strong>{{ t.label }}</strong>
                                        <small class="field-hint">{{ t.module }}</small>
                                    </span>
                                    <label v-for="c in CHANNELS" :key="c.key" role="cell" class="nt-mcell">
                                        <Checkbox v-model="typesForm.types[t.key][c.key]" binary :inputId="`nt-${t.key}-${c.key}`" />
                                        <span class="nt-mcell-label">{{ c.label }}</span>
                                        <small v-if="c.key !== 'app' && typesForm.types[t.key][c.key] && !ready[c.key]" class="nt-warn">chưa bật kênh</small>
                                    </label>
                                </div>
                            </div>

                            <div class="dialog-actions">
                                <span v-if="typesForm.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="typesForm.processing" :disabled="!types.length" />
                            </div>
                        </form>
                    </TabPanel>

                    <!-- ============ Telegram ============ -->
                    <TabPanel value="telegram">
                        <form class="st-form" novalidate @submit.prevent="saveTelegram">
                            <details class="ap-note nt-guide">
                                <summary>Cách tạo bot Telegram (làm một lần, khoảng 2 phút)</summary>
                                <ol>
                                    <li>Mở Telegram, tìm <strong>@BotFather</strong>, gửi <code>/newbot</code>, đặt tên → nhận <strong>mã bot</strong> (dạng <code>123456789:AAH...</code>).</li>
                                    <li>Tạo một nhóm (ví dụ "Cửa hàng - thông báo"), <strong>thêm bot vào nhóm</strong>, rồi nhắn một câu bất kỳ trong nhóm.</li>
                                    <li>Dán mã bot vào ô bên dưới, bấm <strong>Tìm nhóm</strong>, chọn nhóm, bấm <strong>Gửi thử</strong> rồi <strong>Lưu</strong>.</li>
                                </ol>
                            </details>

                            <div class="st-switch-row nt-switch">
                                <ToggleSwitch v-model="tgForm.enabled" inputId="tg-enabled" />
                                <label for="tg-enabled">Gửi thông báo qua Telegram</label>
                            </div>

                            <div class="field">
                                <FieldLabel for="tg-token">Mã bot
                                    <template #help>Lấy từ @BotFather. Mã được mã hóa khi lưu và không hiện lại; để trống là giữ mã đã lưu.</template>
                                </FieldLabel>
                                <div class="nt-inline">
                                    <InputText
                                        id="tg-token"
                                        v-model.trim="tgForm.token"
                                        type="password"
                                        autocomplete="off"
                                        spellcheck="false"
                                        data-nocap
                                        :placeholder="telegram.has_token ? 'Đã lưu mã bot (để trống = giữ nguyên)' : '123456789:AAH...'"
                                        :invalid="!!tgForm.errors.token"
                                        fluid
                                    />
                                    <Button type="button" label="Tìm nhóm" icon="pi pi-search" severity="secondary" outlined :loading="tgBusy === 'chats'" @click="findChats" />
                                </div>
                                <small v-if="tgForm.errors.token" class="field-error">{{ tgForm.errors.token }}</small>
                                <small v-else-if="tgBot" class="field-hint">Bot: <strong>@{{ tgBot }}</strong></small>
                            </div>

                            <div class="field">
                                <FieldLabel for="tg-chat">Gửi vào nhóm / chat
                                    <template #help>Bấm "Tìm nhóm" để chọn. Hoặc nhập mã chat bằng tay (nhóm thường là số âm, ví dụ -1001234567890).</template>
                                </FieldLabel>
                                <div class="nt-inline">
                                    <Select
                                        v-if="chatOptions.length"
                                        :modelValue="tgForm.chat_id"
                                        :options="chatOptions"
                                        optionLabel="label"
                                        optionValue="id"
                                        labelId="tg-chat"
                                        placeholder="Chọn nhóm"
                                        fluid
                                        :invalid="!!tgForm.errors.chat_id"
                                        @update:modelValue="pickChat"
                                    />
                                    <InputText
                                        :id="chatOptions.length ? 'tg-chat-raw' : 'tg-chat'"
                                        v-model.trim="tgForm.chat_id"
                                        class="nt-chatid"
                                        inputmode="numeric"
                                        autocomplete="off"
                                        spellcheck="false"
                                        data-nocap
                                        placeholder="Mã chat"
                                        aria-label="Mã chat"
                                        :invalid="!!tgForm.errors.chat_id"
                                        @update:modelValue="tgForm.chat_title = ''"
                                    />
                                </div>
                                <small v-if="tgForm.errors.chat_id" class="field-error">{{ tgForm.errors.chat_id }}</small>
                            </div>

                            <p v-if="tgResult" class="nt-result" :class="tgResult.ok ? 'is-ok' : 'is-fail'" role="status">
                                <i :class="tgResult.ok ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" aria-hidden="true" />
                                {{ tgResult.message }}
                            </p>

                            <div class="dialog-actions">
                                <span v-if="tgForm.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                                <Button type="button" label="Gửi thử" icon="pi pi-send" severity="secondary" outlined :loading="tgBusy === 'test'" @click="testTelegram" />
                                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="tgForm.processing" />
                            </div>
                        </form>
                    </TabPanel>

                    <!-- ============ Email ============ -->
                    <TabPanel value="email">
                        <form class="st-form" novalidate @submit.prevent="saveEmail">
                            <details class="ap-note nt-guide">
                                <summary>Cách lấy Mật khẩu ứng dụng Gmail</summary>
                                <ol>
                                    <li>Đăng nhập Gmail dùng để gửi, bật <strong>Xác minh 2 bước</strong> (Tài khoản Google → Bảo mật).</li>
                                    <li>Vào <strong>myaccount.google.com/apppasswords</strong>, đặt tên (ví dụ "POS"), bấm Tạo → nhận mã 16 ký tự.</li>
                                    <li>Dán mã đó vào ô <strong>Mật khẩu ứng dụng</strong>, bấm <strong>Gửi thử</strong> rồi <strong>Lưu</strong>.</li>
                                </ol>
                                <p>Hosting chặn gửi thư ra ngoài thì Gửi thử sẽ báo lỗi kết nối: thử đổi cổng 465, hoặc dùng máy chủ thư của hosting.</p>
                            </details>

                            <div class="st-switch-row nt-switch">
                                <ToggleSwitch v-model="mailForm.enabled" inputId="ml-enabled" />
                                <label for="ml-enabled">Gửi thông báo qua email</label>
                            </div>

                            <div class="st-row">
                                <div class="field">
                                    <label for="ml-username">Email gửi</label>
                                    <InputText id="ml-username" v-model.trim="mailForm.username" type="email" inputmode="email" autocomplete="off" placeholder="cuahang@gmail.com" fluid :invalid="!!mailForm.errors.username" />
                                    <small v-if="mailForm.errors.username" class="field-error">{{ mailForm.errors.username }}</small>
                                </div>
                                <div class="field">
                                    <FieldLabel for="ml-password">{{ isGmail ? 'Mật khẩu ứng dụng' : 'Mật khẩu' }}
                                        <template #help>Mã hóa khi lưu, không hiện lại; để trống là giữ mật khẩu đã lưu.</template>
                                    </FieldLabel>
                                    <InputText
                                        id="ml-password"
                                        v-model="mailForm.password"
                                        type="password"
                                        autocomplete="new-password"
                                        :placeholder="email.has_password ? 'Đã lưu (để trống = giữ nguyên)' : isGmail ? '16 ký tự' : ''"
                                        fluid
                                        :invalid="!!mailForm.errors.password"
                                    />
                                    <small v-if="mailForm.errors.password" class="field-error">{{ mailForm.errors.password }}</small>
                                </div>
                            </div>

                            <div class="field">
                                <FieldLabel for="ml-to">Gửi tới
                                    <template #help>Tối đa 5 email, cách nhau bằng dấu phẩy. Để trống = gửi về chính email gửi.</template>
                                </FieldLabel>
                                <Textarea id="ml-to" v-model="mailForm.to" rows="2" autoResize data-nocap placeholder="chu@gmail.com, quanly@gmail.com" fluid :invalid="!!mailForm.errors.to" />
                                <small v-if="mailForm.errors.to" class="field-error">{{ mailForm.errors.to }}</small>
                            </div>

                            <div class="st-row">
                                <div class="field">
                                    <FieldLabel for="ml-from">Tên người gửi
                                        <template #help>Hiện ở hộp thư người nhận. Để trống thì chỉ hiện địa chỉ email.</template>
                                    </FieldLabel>
                                    <InputText id="ml-from" v-model="mailForm.from_name" maxlength="60" autocomplete="off" fluid />
                                </div>
                            </div>

                            <details class="nt-adv">
                                <summary>Máy chủ gửi thư (mặc định Gmail)</summary>
                                <div class="st-row">
                                    <div class="field">
                                        <label for="ml-host">Máy chủ SMTP</label>
                                        <InputText id="ml-host" v-model.trim="mailForm.host" autocomplete="off" spellcheck="false" data-nocap fluid :invalid="!!mailForm.errors.host" />
                                        <small v-if="mailForm.errors.host" class="field-error">{{ mailForm.errors.host }}</small>
                                    </div>
                                    <div class="field">
                                        <label for="ml-port">Cổng</label>
                                        <Select v-model="mailForm.port" :options="portOptions" optionLabel="label" optionValue="value" labelId="ml-port" fluid :invalid="!!mailForm.errors.port" />
                                        <small v-if="mailForm.errors.port" class="field-error">{{ mailForm.errors.port }}</small>
                                    </div>
                                </div>
                            </details>

                            <p v-if="mailResult" class="nt-result" :class="mailResult.ok ? 'is-ok' : 'is-fail'" role="status">
                                <i :class="mailResult.ok ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" aria-hidden="true" />
                                {{ mailResult.message }}
                            </p>

                            <div class="dialog-actions">
                                <span v-if="mailForm.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                                <Button type="button" label="Gửi thử" icon="pi pi-send" severity="secondary" outlined :loading="mailBusy === 'test'" @click="testEmail" />
                                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="mailForm.processing" />
                            </div>
                        </form>
                    </TabPanel>

                    <!-- ============ Nhật ký ============ -->
                    <TabPanel value="log">
                        <div class="nt-log">
                            <p class="ap-note">
                                30 tin Telegram / email gần nhất. Tin lỗi bấm <strong>Gửi lại</strong> (tối đa 5 lần). Nhật ký tự xóa sau 60 ngày.
                                <HelpTip>Thông báo trong app (chuông) không ghi ở đây.</HelpTip>
                            </p>
                            <p v-if="!deliveries.length" class="field-hint">Chưa gửi tin nào.</p>
                            <ul v-else class="nt-list">
                                <li v-for="d in deliveries" :key="d.id" class="nt-item">
                                    <i :class="[STATUS[d.status]?.icon, 'nt-st', STATUS[d.status]?.cls]" :aria-label="STATUS[d.status]?.label" />
                                    <div class="nt-item-main">
                                        <div class="nt-item-title">{{ d.title }}</div>
                                        <small class="field-hint">{{ d.created_at }} · {{ d.channel }} · {{ STATUS[d.status]?.label }}<template v-if="d.attempts > 1"> · {{ d.attempts }} lần</template></small>
                                        <small v-if="d.error" class="field-error">{{ d.error }}</small>
                                    </div>
                                    <Button
                                        v-if="d.can_retry"
                                        type="button"
                                        label="Gửi lại"
                                        icon="pi pi-refresh"
                                        size="small"
                                        severity="secondary"
                                        outlined
                                        :loading="retrying === d.id"
                                        @click="retry(d)"
                                    />
                                </li>
                            </ul>
                        </div>
                    </TabPanel>
                </TabPanels>
            </Tabs>
        </div>
    </AppLayout>
</template>

<style>
.nt-on { margin-left: 0.3rem; color: #15803d; font-size: 0.85rem; }
.nt-badge { margin-left: 0.3rem; padding: 0 0.4rem; border-radius: 999px; background: #dc2626; color: #fff; font-size: 0.72rem; font-weight: 600; }
.nt-form { max-width: 52rem; }
.nt-switch { margin-bottom: 1rem; }
.nt-inline { display: flex; gap: 0.5rem; align-items: flex-start; }
.nt-inline > .p-inputtext, .nt-inline > .p-select { flex: 1; min-width: 0; }
.nt-inline > .p-button { flex: none; }
.nt-inline > .nt-chatid { flex: 0 0 11rem; font-family: ui-monospace, monospace; }
.nt-inline > .nt-chatid:only-child { flex: 1 1 auto; }
.nt-guide summary, .nt-adv summary { cursor: pointer; font-weight: 500; color: var(--app-text); }
.nt-guide ol { margin: 0.5rem 0 0; padding-left: 1.2rem; display: flex; flex-direction: column; gap: 0.3rem; }
.nt-guide p { margin: 0.5rem 0 0; }
.nt-guide code { font-size: 0.82rem; }
.nt-adv { margin: 0 0 1rem; }
.nt-adv summary { margin-bottom: 0.75rem; font-size: 0.88rem; }
.nt-result { display: flex; gap: 0.45rem; align-items: flex-start; margin: 0.25rem 0 0; padding: 0.6rem 0.8rem; border-radius: 0.7rem; font-size: 0.88rem; }
.nt-result .pi { margin-top: 0.15rem; }
.nt-result.is-ok { background: #f0fdf4; color: #166534; }
.nt-result.is-fail { background: #fef2f2; color: #991b1b; }

.nt-matrix { display: flex; flex-direction: column; }
.nt-mrow { display: grid; grid-template-columns: 1fr repeat(3, 7rem); gap: 0.5rem; align-items: center; padding: 0.65rem 0; border-top: 1px solid var(--app-line); }
.nt-mhead { border-top: 0; padding-top: 0; color: var(--app-muted); font-size: 0.8rem; font-weight: 600; }
.nt-mch { text-align: center; }
.nt-mtype { display: flex; flex-direction: column; gap: 0.1rem; min-width: 0; }
.nt-mcell { display: flex; flex-direction: column; align-items: center; gap: 0.2rem; cursor: pointer; }
.nt-mcell-label { display: none; font-size: 0.85rem; }
.nt-warn { color: #b45309; font-size: 0.72rem; text-align: center; }

.nt-log { padding: 1.25rem; max-width: 52rem; }
.nt-list { list-style: none; margin: 0; padding: 0; }
.nt-item { display: flex; gap: 0.7rem; align-items: center; padding: 0.65rem 0; border-top: 1px solid var(--app-line); }
.nt-item-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 0.1rem; }
.nt-item-title { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 0.92rem; }
.nt-st { font-size: 1.1rem; flex: none; }
.nt-st.is-ok { color: #15803d; }
.nt-st.is-fail { color: #dc2626; }
.nt-st.is-wait { color: var(--app-muted); }

@media (max-width: 767px) {
    .nt-mhead { display: none; }
    .nt-mrow { grid-template-columns: repeat(3, 1fr); }
    .nt-mtype { grid-column: 1 / -1; }
    .nt-mcell { flex-direction: row; justify-content: flex-start; gap: 0.4rem; flex-wrap: wrap; }
    .nt-mcell-label { display: inline; }
    .nt-inline { flex-wrap: wrap; }
    .nt-inline > .nt-chatid { flex: 1 1 100%; }
    .nt-log { padding: 0.9rem; }
    .nt-item { align-items: flex-start; }
    .nt-item-title { white-space: normal; }
}
</style>
