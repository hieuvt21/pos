<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Popover from 'primevue/popover';
import Toast from 'primevue/toast';
import ToggleSwitch from 'primevue/toggleswitch';
import { useNotifications } from '@/composables/useNotifications';

/** Chuông thông báo trên thanh trên: số chưa đọc, danh sách gần nhất, bật/tắt thông báo đẩy trên máy này. */
const props = defineProps({ userId: { type: Number, required: true } });

const toast = useToast();
const { state, attach, refresh, markRead, enablePush, disablePush } = useNotifications();
const panel = ref();

let detach = () => {};
onMounted(() => (detach = attach(props.userId)));
onBeforeUnmount(() => detach());

// Thông báo mới đến khi đang mở app: hiện toast góc màn hình
watch(
    () => state.fresh,
    (list) => {
        if (!list.length || document.visibilityState !== 'visible') return;
        if (list.length > 3) {
            toast.add({ group: 'notif', severity: 'info', summary: `Có ${list.length} thông báo mới`, life: 5000 });
        } else {
            list.forEach((n) => toast.add({ group: 'notif', severity: 'info', summary: n.title, detail: n.body ?? undefined, life: 6000 }));
        }
    },
);

const badge = computed(() => (state.unread > 99 ? '99+' : String(state.unread)));

function toggle(e) {
    panel.value.toggle(e);
    refresh(true);
}

function open(n) {
    markRead([n.id]);
    panel.value.hide();
    if (n.url) router.visit(n.url);
}

function ago(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    const min = Math.floor((Date.now() - d.getTime()) / 60000);
    if (min < 1) return 'Vừa xong';
    if (min < 60) return `${min} phút trước`;
    if (min < 24 * 60 && d.getDate() === new Date().getDate()) return `${Math.floor(min / 60)} giờ trước`;
    const two = (x) => String(x).padStart(2, '0');
    return `${two(d.getDate())}/${two(d.getMonth() + 1)} ${two(d.getHours())}:${two(d.getMinutes())}`;
}

const PUSH_TEXT = {
    insecure: 'Cần mở trang bằng địa chỉ https:// thì mới bật được thông báo trên máy.',
    unsupported: 'Trình duyệt này không hỗ trợ thông báo đẩy.',
    'ios-install': 'Trên iPhone/iPad: bấm nút Chia sẻ → “Thêm vào MH chính”, mở app từ biểu tượng đó rồi bật ở đây.',
    denied: 'Bạn đã chặn thông báo của trang này. Mở cài đặt trình duyệt (biểu tượng ổ khóa cạnh địa chỉ) để cho phép lại.',
};
const pushOn = computed(() => state.push === 'on');
const pushAvailable = computed(() => ['on', 'off', 'busy'].includes(state.push));
function togglePush(v) {
    if (v) enablePush();
    else disablePush();
}
</script>

<template>
    <button
        type="button"
        class="app-sc app-bell"
        :class="{ 'has-unread': state.unread > 0 }"
        aria-haspopup="dialog"
        :aria-label="state.unread ? `Thông báo, ${state.unread} chưa đọc` : 'Thông báo'"
        title="Thông báo"
        @click="toggle"
    >
        <i class="pi pi-bell" aria-hidden="true" />
        <span v-if="state.unread" class="app-sc-badge" aria-hidden="true">{{ badge }}</span>
    </button>

    <!-- Toast riêng ở góc dưới để không che chuông và nút người dùng -->
    <Toast group="notif" position="bottom-right" class="app-notif-toast" />

    <Popover ref="panel" class="app-notif-pop">
        <div class="app-notif">
            <header class="app-notif-head">
                <strong>Thông báo</strong>
                <Button v-if="state.unread" label="Đánh dấu đã đọc hết" size="small" text @click="markRead()" />
            </header>

            <div class="app-notif-push">
                <template v-if="pushAvailable">
                    <label class="app-notif-switch">
                        <ToggleSwitch :modelValue="pushOn" :disabled="state.push === 'busy'" @update:modelValue="togglePush" />
                        <span>
                            <strong>Thông báo trên máy này</strong>
                            <small>{{ pushOn ? 'Đang bật: nhận thông báo cả khi đã tắt trang.' : 'Bật để nhận thông báo cả khi đã tắt trang.' }}</small>
                        </span>
                    </label>
                    <small v-if="state.pushError" class="field-error">{{ state.pushError }}</small>
                </template>
                <p v-else-if="PUSH_TEXT[state.push]" class="app-notif-hint">
                    <i class="pi pi-info-circle" aria-hidden="true" /> {{ PUSH_TEXT[state.push] }}
                </p>
            </div>

            <p v-if="!state.loaded" class="app-notif-empty"><i class="pi pi-spin pi-spinner" aria-hidden="true" /> Đang tải…</p>
            <p v-else-if="!state.items.length" class="app-notif-empty">Chưa có thông báo nào.</p>
            <ul v-else class="app-notif-list">
                <li v-for="n in state.items" :key="n.id">
                    <button type="button" class="app-notif-item" :class="{ 'is-unread': !n.read }" @click="open(n)">
                        <span class="app-notif-dot" aria-hidden="true" />
                        <span class="app-notif-text">
                            <strong>{{ n.title }}</strong>
                            <span v-if="n.body">{{ n.body }}</span>
                            <small>{{ ago(n.created_at) }}<template v-if="!n.read"> · chưa đọc</template></small>
                        </span>
                    </button>
                </li>
            </ul>
        </div>
    </Popover>
</template>

<style>
.app-bell { padding: 0.45rem 0.7rem; }
.app-bell .pi { font-size: 1.05rem; }
.app-bell .app-sc-badge { position: absolute; top: -0.35rem; right: -0.35rem; }
.app-notif-pop { width: min(24rem, calc(100vw - 1rem)); }
.app-notif-toast { max-width: calc(100vw - 2rem); }
.app-notif-pop .p-popover-content { padding: 0; }
.app-notif { display: flex; flex-direction: column; max-height: min(34rem, 75vh); }
.app-notif-head { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; min-height: 3rem; padding: 0.4rem 0.6rem 0.4rem 1rem; border-bottom: 1px solid var(--app-line); }
.app-notif-push { padding: 0.6rem 1rem; border-bottom: 1px solid var(--app-line); background: rgba(20, 35, 42, 0.025); }
.app-notif-switch { display: flex; align-items: center; gap: 0.7rem; cursor: pointer; }
.app-notif-switch > span { display: flex; flex-direction: column; line-height: 1.3; }
.app-notif-switch strong { font-size: 0.88rem; }
.app-notif-switch small, .app-notif-hint { color: var(--app-muted); font-size: 0.8rem; }
.app-notif-hint { margin: 0; line-height: 1.45; }
.app-notif-empty { margin: 0; padding: 1.5rem 1rem; color: var(--app-muted); text-align: center; font-size: 0.9rem; }
.app-notif-list { list-style: none; margin: 0; padding: 0; overflow-y: auto; overscroll-behavior: contain; }
.app-notif-list li + li { border-top: 1px solid var(--app-line); }
.app-notif-item { display: flex; gap: 0.6rem; width: 100%; padding: 0.7rem 1rem; border: 0; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.app-notif-item:hover { background: rgba(20, 35, 42, 0.04); }
.app-notif-item:focus-visible { outline: 2px solid var(--app-primary); outline-offset: -2px; }
.app-notif-dot { flex: none; width: 0.5rem; height: 0.5rem; margin-top: 0.4rem; border-radius: 50%; }
.app-notif-item.is-unread .app-notif-dot { background: var(--app-primary); }
.app-notif-item.is-unread { background: var(--app-primary-soft); }
.app-notif-text { display: flex; flex-direction: column; gap: 0.1rem; min-width: 0; font-size: 0.86rem; line-height: 1.35; }
.app-notif-text strong { font-size: 0.9rem; font-weight: 600; }
.app-notif-text small { color: var(--app-muted); font-size: 0.76rem; }
</style>
