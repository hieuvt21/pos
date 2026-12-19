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
import PushDeviceSwitch from '@/Components/PushDeviceSwitch.vue';
import InputNumber from 'primevue/inputnumber';
import TimeSelect from '@/Components/TimeSelect.vue';
import { postJson } from '@/utils/postJson';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { useNotifications } from '@/composables/useNotifications';

const props = defineProps({
    push: { type: Object, required: true }, // { enabled }: công tắc chung của thông báo qua app
    telegram: { type: Object, required: true },
    email: { type: Object, required: true },
    types: { type: Array, default: () => [] },
    options: { type: Object, required: true },
    cron: { type: Object, required: true },
    ready: { type: Object, required: true },
    deliveries: { type: Array, default: () => [] },
});

const tab = ref('types');
// Mỗi phần lưu riêng; preserveState để không nhảy về tab đầu
const saveOptions = { preserveScroll: true, preserveState: true };

const CHANNELS = [
    { key: 'app', label: 'Nhân viên', short: 'NV', icon: 'pi pi-users', hint: 'Gửi tới nhân viên liên quan: chuông + đẩy về máy, và Telegram / email riêng nếu họ bật ở Hồ sơ' },
    { key: 'telegram', label: 'Nhóm Telegram', short: 'Nhóm TG', icon: 'pi pi-send', hint: 'Gửi một tin vào nhóm Telegram của cửa hàng' },
    { key: 'email', label: 'Email chung', short: 'Email', icon: 'pi pi-envelope', hint: 'Gửi một thư tới các email nhận của cửa hàng' },
];

const post = postJson;

/* ============ Loại thông báo ============ */
const typesForm = useForm({
    types: Object.fromEntries(props.types.map((t) => [t.key, { ...t.route }])),
});
const saveTypes = () => typesForm.put(route('notify-settings.types'), saveOptions);
// Gom theo module, giữ thứ tự
const typeGroups = computed(() => {
    const groups = [];
    for (const t of props.types) {
        let g = groups.find((x) => x.module === t.module);
        if (!g) groups.push((g = { module: t.module, items: [] }));
        g.items.push(t);
    }
    return groups;
});

/* ============ Giờ gửi & tùy chọn ============ */
const { money } = useMoney();
const { on } = useFeatures();
const optForm = useForm({ ...props.options });
const saveOpts = () => optForm.put(route('notify-settings.options'), saveOptions);
const copied = ref('');
async function copy(text, what) {
    try {
        await navigator.clipboard.writeText(text);
        copied.value = what;
        setTimeout(() => (copied.value = ''), 2000);
    } catch {
        copied.value = '';
    }
}
function resetCron() {
    if (!confirm('Tạo đường dẫn mới? Đường dẫn cũ sẽ không dùng được nữa.')) return;
    router.post(route('notify-settings.cron_key'), {}, saveOptions);
}

/* ============ App (đẩy về máy) ============ */
const { state: notif, refresh: refreshNotif } = useNotifications();
const pushBusy = ref('');
const pushResult = ref(null); // { ok, message }
function togglePushAll(enabled) {
    pushBusy.value = 'save';
    router.put(route('notify-settings.app'), { enabled }, { ...saveOptions, onSuccess: () => refreshNotif(true), onFinish: () => (pushBusy.value = '') });
}
async function testPush() {
    pushBusy.value = 'test';
    pushResult.value = null;
    try {
        const r = await post(route('notify-settings.app.test'), {});
        pushResult.value = { ok: !!r.ok, message: r.message };
    } catch {
        pushResult.value = { ok: false, message: 'Không gửi được yêu cầu. Kiểm tra mạng.' };
    } finally {
        pushBusy.value = '';
    }
}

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
            tgForm.setError(r.errors);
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
            form.setError(r.errors);
            result.value = { ok: false, message: r.message };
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
                    <Tab value="app">
                        App <i v-if="push.enabled" class="pi pi-check-circle nt-on" aria-label="đang bật" />
                    </Tab>
                    <Tab value="telegram">
                        Telegram <i v-if="ready.telegram" class="pi pi-check-circle nt-on" aria-label="đang bật" />
                    </Tab>
                    <Tab value="email">
                        Email <i v-if="ready.email" class="pi pi-check-circle nt-on" aria-label="đang bật" />
                    </Tab>
                    <Tab value="options">Giờ gửi</Tab>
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
                                    <span v-for="c in CHANNELS" :key="c.key" role="columnheader" class="nt-mch">
                                        <i :class="c.icon" aria-hidden="true" /> {{ c.label }}
                                        <HelpTip>{{ c.hint }}</HelpTip>
                                    </span>
                                </div>
                                <template v-for="g in typeGroups" :key="g.module">
                                    <div class="nt-mgroup" role="row"><span role="cell">{{ g.module }}</span></div>
                                    <div v-for="t in g.items" :key="t.key" class="nt-mrow" role="row">
                                        <span role="cell" class="nt-mtype">
                                            <span class="nt-mtype-name">
                                                <strong>{{ t.label }}</strong>
                                                <span v-if="t.schedule" class="nt-tag"><i class="pi pi-clock" aria-hidden="true" /> theo giờ</span>
                                                <HelpTip v-if="t.hint">{{ t.hint }}</HelpTip>
                                            </span>
                                        </span>
                                        <label v-for="c in CHANNELS" :key="c.key" role="cell" class="nt-mcell">
                                            <Checkbox v-model="typesForm.types[t.key][c.key]" binary :inputId="`nt-${t.key}-${c.key}`" />
                                            <span class="nt-mcell-label">{{ c.short }}</span>
                                            <small v-if="c.key !== 'app' && typesForm.types[t.key][c.key] && !ready[c.key]" class="nt-warn">chưa bật kênh</small>
                                        </label>
                                    </div>
                                </template>
                            </div>

                            <div class="dialog-actions">
                                <span v-if="typesForm.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="typesForm.processing" :disabled="!types.length" />
                            </div>
                        </form>
                    </TabPanel>

                    <!-- ============ App (đẩy về máy) ============ -->
                    <TabPanel value="app">
                        <div class="st-form">
                            <div class="st-switch-row nt-switch">
                                <ToggleSwitch :modelValue="push.enabled" inputId="push-enabled" :disabled="pushBusy === 'save'" @update:modelValue="togglePushAll" />
                                <label for="push-enabled">Gửi thông báo qua app</label>
                                <HelpTip label="Gửi thông báo qua app là gì">
                                    Công tắc chung của cửa hàng: đẩy thông báo về điện thoại, máy tính của nhân viên đã bật, kể cả khi đang tắt app.
                                    Tắt đi thì chuông trong app vẫn ghi bình thường.
                                </HelpTip>
                            </div>

                            <div class="nt-device">
                                <PushDeviceSwitch />
                                <HelpTip label="Hiện tên và biểu tượng app">
                                    Để thông báo hiện tên app thay vì tên trình duyệt: cài app lên màn hình chính (Hệ thống → Cài đặt app),
                                    mở app từ biểu tượng đó rồi bật công tắc này. Đã bật trong trình duyệt từ trước thì tắt ở trình duyệt đi.
                                    Biểu tượng nhỏ trên thông báo cũng đổi ở Cài đặt app, nút “Đổi tên, ảnh”.
                                </HelpTip>
                            </div>

                            <p v-if="pushResult" :class="pushResult.ok ? 'field-hint' : 'field-error'" role="status">{{ pushResult.message }}</p>

                            <div class="dialog-actions">
                                <Button
                                    type="button"
                                    label="Gửi thử"
                                    icon="pi pi-send"
                                    severity="secondary"
                                    outlined
                                    :loading="pushBusy === 'test'"
                                    :disabled="notif.push !== 'on'"
                                    @click="testPush"
                                />
                            </div>
                        </div>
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

                    <!-- ============ Giờ gửi & tùy chọn ============ -->
                    <TabPanel value="options">
                        <form class="st-form" novalidate @submit.prevent="saveOpts">
                            <!-- Phần của tính năng đang tắt thì ẩn; giờ đã đặt vẫn giữ (form gửi lại giá trị cũ) -->
                            <h3 v-if="on('appointments')" class="set-title">Nhắc lịch hẹn</h3>
                            <div v-if="on('appointments')" class="st-row">
                                <div class="field">
                                    <FieldLabel for="op-digest">Gửi danh sách lịch hẹn hôm nay lúc
                                        <template #help>Mỗi sáng một tin liệt kê các lịch hẹn còn lại trong ngày.</template>
                                    </FieldLabel>
                                    <TimeSelect v-model="optForm.appointment_digest" inputId="op-digest" :start="0" :end="23" :step="30" placeholder="Chọn giờ" :invalid="!!optForm.errors.appointment_digest" />
                                    <small v-if="optForm.errors.appointment_digest" class="field-error">{{ optForm.errors.appointment_digest }}</small>
                                </div>
                                <div class="field">
                                    <FieldLabel for="op-before">Nhắc trước giờ hẹn
                                        <template #help>0 = không nhắc. Chỉ nhắc lịch có hẹn giờ.</template>
                                    </FieldLabel>
                                    <InputNumber v-model="optForm.appointment_before" inputId="op-before" suffix=" phút" :min="0" :max="720" fluid :invalid="!!optForm.errors.appointment_before" />
                                    <small v-if="optForm.errors.appointment_before" class="field-error">{{ optForm.errors.appointment_before }}</small>
                                </div>
                            </div>

                            <h3 v-if="on('packages')" class="set-title">Gói sắp hết hạn</h3>
                            <div v-if="on('packages')" class="st-row">
                                <div class="field">
                                    <label for="op-pkg-time">Gửi lúc</label>
                                    <TimeSelect v-model="optForm.package_expiring_time" inputId="op-pkg-time" :start="0" :end="23" :step="30" placeholder="Chọn giờ" :invalid="!!optForm.errors.package_expiring_time" />
                                    <small v-if="optForm.errors.package_expiring_time" class="field-error">{{ optForm.errors.package_expiring_time }}</small>
                                </div>
                                <div class="field">
                                    <label for="op-pkg-days">Báo gói hết hạn trong vòng</label>
                                    <InputNumber v-model="optForm.package_expiring_days" inputId="op-pkg-days" suffix=" ngày" :min="1" :max="60" fluid :invalid="!!optForm.errors.package_expiring_days" />
                                    <small v-if="optForm.errors.package_expiring_days" class="field-error">{{ optForm.errors.package_expiring_days }}</small>
                                </div>
                            </div>

                            <h3 class="set-title">{{ on('appointments') || on('packages') ? 'Khác' : 'Giờ gửi & ngưỡng' }}</h3>
                            <div class="st-row">
                                <div class="field">
                                    <label for="op-summary">Tổng kết cuối ngày lúc</label>
                                    <TimeSelect v-model="optForm.daily_summary" inputId="op-summary" :start="0" :end="23" :step="30" placeholder="Chọn giờ" :invalid="!!optForm.errors.daily_summary" />
                                    <small v-if="optForm.errors.daily_summary" class="field-error">{{ optForm.errors.daily_summary }}</small>
                                </div>
                                <div class="field">
                                    <FieldLabel for="op-min">Chỉ báo đơn hàng từ
                                        <template #help>Áp dụng cho loại "Đơn hàng mới". 0 = báo mọi đơn.</template>
                                    </FieldLabel>
                                    <InputNumber v-model="optForm.sale_min_total" inputId="op-min" locale="vi-VN" :min="0" :maxFractionDigits="0" fluid :invalid="!!optForm.errors.sale_min_total" />
                                    <small v-if="optForm.errors.sale_min_total" class="field-error">{{ optForm.errors.sale_min_total }}</small>
                                    <small v-else class="field-hint">{{ optForm.sale_min_total > 0 ? money(optForm.sale_min_total) : 'Báo mọi đơn' }}</small>
                                </div>
                            </div>

                            <div class="dialog-actions">
                                <span v-if="optForm.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="optForm.processing" />
                            </div>
                        </form>

                        <div class="st-form nt-cron">
                            <h3 class="set-title">Gửi đúng giờ</h3>
                            <p class="ap-note">
                                Mặc định tin theo giờ được gửi khi có người mở app (5 phút kiểm tra một lần), nên có thể trễ nếu không ai mở.
                                Muốn đúng giờ, đặt một trong hai cách dưới đây chạy <strong>mỗi 5 phút</strong>.
                                <br />Lần chạy gần nhất: <strong>{{ cron.last_run ?? 'chưa chạy' }}</strong>
                            </p>
                            <div class="field">
                                <FieldLabel for="op-cron-cmd">Cron Jobs của cPanel (lệnh)
                                    <template #help>cPanel > Cron Jobs > Common Settings: "Once Per Five Minutes", dán lệnh này vào ô Command.</template>
                                </FieldLabel>
                                <div class="nt-inline">
                                    <InputText id="op-cron-cmd" :modelValue="cron.command" readonly fluid class="nt-mono" />
                                    <Button type="button" :label="copied === 'cmd' ? 'Đã chép' : 'Chép'" icon="pi pi-copy" severity="secondary" outlined @click="copy(cron.command, 'cmd')" />
                                </div>
                            </div>
                            <div class="field">
                                <FieldLabel for="op-cron-url">Hoặc đường dẫn (cron-job.org, UptimeRobot...)
                                    <template #help>Dịch vụ gọi đường dẫn này mỗi 5 phút. Giữ bí mật: ai có đường dẫn đều kích hoạt được việc gửi (nhưng không gửi trùng).</template>
                                </FieldLabel>
                                <div class="nt-inline">
                                    <InputText id="op-cron-url" :modelValue="cron.url" readonly fluid class="nt-mono" />
                                    <Button type="button" :label="copied === 'url' ? 'Đã chép' : 'Chép'" icon="pi pi-copy" severity="secondary" outlined @click="copy(cron.url, 'url')" />
                                </div>
                                <div><Button type="button" label="Đổi đường dẫn" icon="pi pi-refresh" text size="small" severity="secondary" @click="resetCron" /></div>
                            </div>
                        </div>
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
.nt-device { display: flex; align-items: flex-start; gap: 0.35rem; margin-bottom: 1rem; }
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
.nt-mrow { display: grid; grid-template-columns: 1fr repeat(3, 7.5rem); gap: 0.5rem; align-items: center; padding: 0.55rem 0; border-top: 1px solid var(--app-line); }
.nt-mhead { border-top: 0; padding-top: 0; color: var(--app-muted); font-size: 0.8rem; font-weight: 600; position: sticky; top: 0; z-index: 1; background: var(--app-glass, rgba(255, 255, 255, 0.85)); }
.nt-mch { display: flex; align-items: center; justify-content: center; gap: 0.25rem; text-align: center; }
.nt-mgroup { padding: 0.9rem 0 0.3rem; font-size: 0.78rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; color: var(--app-primary); }
.nt-mtype { display: flex; flex-direction: column; gap: 0.1rem; min-width: 0; }
.nt-mtype-name { display: flex; align-items: center; flex-wrap: wrap; gap: 0.35rem; }
.nt-mtype-name strong { font-weight: 500; }
.nt-tag { display: inline-flex; align-items: center; gap: 0.2rem; padding: 0 0.4rem; border-radius: 999px; background: rgba(0, 0, 0, 0.05); color: var(--app-muted); font-size: 0.72rem; }
.nt-tag .pi { font-size: 0.7rem; }
.nt-cron { margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid var(--app-line); }
.nt-mono { font-family: ui-monospace, monospace; font-size: 0.82rem; }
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
