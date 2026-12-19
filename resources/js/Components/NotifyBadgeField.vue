<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import Button from 'primevue/button';
import HelpTip from '@/Components/HelpTip.vue';
import { isSvg, svgToPng } from '@/utils/svgToPng';
import { xsrfFetch } from '@/utils/xsrfFetch';

/*
 * Biểu tượng nhỏ trên thông báo của một app: theo logo app, hình có sẵn hoặc ảnh riêng.
 * Android chỉ hiện hình này bằng một màu nên ảnh được máy chủ tách thành hình trắng (apps.badge-preview)
 * để xem trước đúng như lúc gửi. `form` là form của InstallAppSettings (badge_type, badge_icon, badge_image).
 */
const props = defineProps({
    app: { type: Object, required: true },
    groups: { type: Array, required: true },
    form: { type: Object, required: true },
    iconSrc: { type: String, default: null },
});
const form = props.form;

const TYPES = [
    { value: 'logo', label: 'Theo logo app' },
    { value: 'icon', label: 'Hình có sẵn' },
    { value: 'image', label: 'Tải hình riêng' },
];
const badge = computed(() => props.app.badge);
const fileInput = ref();
const busy = ref(0);
const newLogo = ref(null); // hình theo logo vừa đổi trong form, chưa lưu
const logoShape = computed(() => newLogo.value ?? { url: badge.value.logo_url, ok: badge.value.logo_ok });
const ownShape = ref(null); // hình tách từ ảnh riêng vừa chọn
let picked = 0;
let logoTurn = 0;

const letter = computed(() => (form.name?.trim() || props.app.default_name || 'A').trim().charAt(0).toUpperCase());

/** Gửi ảnh lên để lấy hình một màu; lỗi thì ném Error có lời nhắn. */
async function shapeOf(file) {
    const body = new FormData();
    body.append('badge_image', file);
    busy.value++;
    try {
        const res = await xsrfFetch(route('apps.badge-preview', props.app.key), { method: 'POST', headers: { Accept: 'application/json' }, body });
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(data.errors?.badge_image?.[0] ?? 'Chưa xem trước được. Hãy thử lại.');
        return data.preview;
    } finally {
        busy.value--;
    }
}

// Đổi hoặc bỏ ảnh app trong form: xem trước theo logo mới luôn
watch(
    () => [form.image, form.remove_image],
    async () => {
        const turn = ++logoTurn;
        if (!form.image && !form.remove_image) {
            newLogo.value = null;
            return;
        }
        let next = { url: null, ok: true }; // bỏ ảnh, không còn logo: dùng biểu tượng của app
        try {
            const file = form.image ?? (props.app.default_image ? new File([await (await fetch(props.app.default_image)).blob()], 'logo.png') : null);
            if (file) next = { url: await shapeOf(file), ok: true };
        } catch {
            next = { url: null, ok: false };
        }
        if (turn === logoTurn) newLogo.value = next;
    },
);

function choose(type) {
    form.badge_type = type;
    form.clearErrors('badge_icon', 'badge_image');
    if (type === 'icon' && !form.badge_icon) form.badge_icon = 'pi-bell';
}

async function pick(e) {
    let file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    const turn = ++picked;
    form.clearErrors('badge_image');
    try {
        if (isSvg(file)) file = await svgToPng(file, 512, null);
        const url = await shapeOf(file);
        if (turn !== picked) return;
        ownShape.value = url;
        form.badge_image = file;
    } catch (err) {
        if (turn === picked) form.setError('badge_image', err?.message || 'Không đọc được ảnh này.');
    }
}
// Lưu xong: bỏ bản xem trước, dùng hình đã lưu
watch(() => form.badge_image, (v) => { if (!v) ownShape.value = null; });
onBeforeUnmount(() => { picked++; logoTurn++; });

/** Hình đang xem: { src } ảnh một màu, { icon } biểu tượng, { letter } chữ cái, hoặc {} khi chưa có. */
const shown = computed(() => {
    if (form.badge_type === 'icon') return form.badge_icon === 'letter' ? { letter: letter.value } : { icon: form.badge_icon };
    if (form.badge_type === 'image') {
        const src = ownShape.value ?? badge.value.image_url;
        return src ? { src } : {};
    }
    if (logoShape.value.url) return { src: logoShape.value.url };
    return props.app.glyph === 'letter' ? { letter: props.app.default_name.trim().charAt(0).toUpperCase() } : { icon: props.app.glyph };
});
</script>

<template>
    <fieldset class="nb">
        <legend class="nb-title">
            Biểu tượng nhỏ trên thông báo
            <HelpTip label="Biểu tượng nhỏ trên thông báo">
                Hình trong vòng tròn bên trái thông báo và trên thanh trạng thái của điện thoại Android. Android chỉ hiện hình này bằng một màu
                và tự chọn màu nền, nên hình đơn giản sẽ rõ nhất. iPhone không có hình này. Lưu xong thì các thông báo gửi sau đó dùng hình mới.
            </HelpTip>
        </legend>

        <div class="nb-demo" :aria-busy="busy > 0">
            <span class="nb-dot" role="img" aria-label="Biểu tượng nhỏ đang chọn">
                <i v-if="busy" class="pi pi-spin pi-spinner" aria-hidden="true" />
                <img v-else-if="shown.src" :src="shown.src" alt="" />
                <i v-else-if="shown.icon" :class="['pi', shown.icon]" aria-hidden="true" />
                <b v-else-if="shown.letter" aria-hidden="true">{{ shown.letter }}</b>
            </span>
            <span class="nb-demo-text">
                <small>{{ form.name?.trim() || app.default_name }} · bây giờ</small>
                <strong>Thông báo mẫu</strong>
            </span>
            <img v-if="iconSrc" :src="iconSrc" alt="" class="nb-demo-icon" width="44" height="44" />
        </div>

        <div class="app-chips" role="group" aria-label="Kiểu biểu tượng nhỏ">
            <button
                v-for="t in TYPES"
                :key="t.value"
                type="button"
                class="app-chip"
                :class="{ 'is-on': form.badge_type === t.value }"
                :aria-pressed="form.badge_type === t.value"
                @click="choose(t.value)"
            >
                {{ t.label }}
            </button>
        </div>

        <p v-if="form.badge_type === 'logo' && !logoShape.ok && !busy" class="nb-warn">
            <i class="pi pi-exclamation-triangle" aria-hidden="true" /> Không tách được hình từ logo này nên đang dùng biểu tượng mặc định. Hãy chọn hình có sẵn hoặc tải hình riêng.
        </p>

        <div v-if="form.badge_type === 'icon'" class="nb-groups">
            <div v-for="(g, i) in groups" :key="g.label">
                <h4 class="nb-group">{{ g.label }}</h4>
                <div class="icon-grid" role="group" :aria-label="g.label">
                    <button
                        v-if="i === 0"
                        type="button"
                        class="icon-opt"
                        :class="{ 'is-on': form.badge_icon === 'letter' }"
                        :aria-pressed="form.badge_icon === 'letter'"
                        aria-label="Chữ cái đầu của tên app"
                        @click="form.badge_icon = 'letter'"
                    >
                        <span>{{ letter }}</span>
                    </button>
                    <button
                        v-for="o in g.icons"
                        :key="o.key"
                        type="button"
                        class="icon-opt"
                        :class="{ 'is-on': form.badge_icon === o.key }"
                        :aria-pressed="form.badge_icon === o.key"
                        :aria-label="o.label"
                        @click="form.badge_icon = o.key"
                    >
                        <i :class="['pi', o.key]" aria-hidden="true" />
                    </button>
                </div>
            </div>
            <small v-if="form.errors.badge_icon" class="field-error">{{ form.errors.badge_icon }}</small>
        </div>

        <div v-if="form.badge_type === 'image'" class="nb-upload">
            <Button type="button" :label="shown.src ? 'Đổi hình' : 'Chọn hình'" icon="pi pi-upload" size="small" outlined :loading="busy > 0" @click="fileInput.click()" />
            <span class="nb-note">PNG nền trong suốt hoặc SVG, hình đơn giản, ít chi tiết nhỏ. Tối đa 2 MB.</span>
            <small v-if="form.errors.badge_image" class="field-error">{{ form.errors.badge_image }}</small>
        </div>
        <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg" hidden @change="pick" />
    </fieldset>
</template>

<style>
.nb { display: grid; gap: var(--app-gap-sm); min-width: 0; margin: 0; padding: var(--app-gap-md) 0 0; border: 0; border-top: 1px solid var(--app-line); }
.nb-title { float: left; display: flex; align-items: center; gap: 0.25rem; padding: 0; font-weight: 600; }
.nb .app-chips { flex-wrap: wrap; overflow: visible; }
.nb .app-chip { min-height: 2.75rem; }
.nb-demo { display: flex; align-items: center; gap: 0.75rem; max-width: 26rem; padding: 0.75rem 0.9rem; border-radius: 1.2rem; background: #f4f4f5; box-shadow: 0 2px 8px rgba(28, 58, 68, 0.12); }
.nb-dot { flex: none; display: grid; place-items: center; width: 2.25rem; height: 2.25rem; border-radius: 50%; background: var(--p-primary-700); color: #fff; }
.nb-dot img { width: 1.5rem; height: 1.5rem; object-fit: contain; }
.nb-dot .pi { font-size: 1.15rem; }
.nb-dot b { font-size: 1.15rem; line-height: 1; }
.nb-demo-text { display: grid; gap: 0.15rem; flex: 1; min-width: 0; }
.nb-demo-text small { overflow: hidden; color: #52525b; font-size: 0.8rem; text-overflow: ellipsis; white-space: nowrap; }
.nb-demo-icon { flex: none; width: 2.75rem; height: 2.75rem; border-radius: 0.6rem; object-fit: cover; }
.nb-groups { display: grid; gap: var(--app-gap-md); }
.nb-group { margin: 0 0 var(--app-gap-xs); color: var(--app-muted); font-size: 0.86rem; font-weight: 600; }
.nb-upload { display: flex; flex-wrap: wrap; align-items: center; gap: var(--app-gap-btn); }
.nb-upload .field-error { flex-basis: 100%; }
.nb-note { flex: 1 1 14rem; color: var(--app-muted); font-size: 0.86rem; line-height: 1.45; }
.nb-warn { margin: 0; color: #b45309; font-size: 0.86rem; line-height: 1.45; }
</style>
