<script setup>
import { computed, ref } from 'vue';
import { keepTurn } from './types';

// Các lượt sử dụng, bảo hành của một gói, mới nhất trước (PackageActivity::forPackages). Dài thì gập bớt.
const props = defineProps({
    uses: { type: Array, required: true },
    activeId: { type: Number, default: null }, // lượt vừa bấm ở danh sách: tô nền
    limit: { type: Number, default: 5 },
});

const all = ref(false);
const shown = computed(() => {
    if (all.value) return props.uses;
    const at = props.uses.findIndex((u) => u.id === props.activeId);
    return props.uses.slice(0, Math.max(props.limit, at + 1)); // lượt đang xem luôn hiện
});
const hidden = computed(() => props.uses.length - shown.value.length);
const time = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' }) : '');
</script>

<template>
    <div class="pu">
        <p v-if="!uses.length" class="sl-muted pu-empty">Chưa sử dụng buổi nào.</p>
        <ul v-else class="pu-list">
            <li v-for="u in shown" :key="u.key" :class="{ 'is-active': u.id === activeId }">
                <i :class="u.kind === 'warranty' ? 'pi pi-shield' : 'pi pi-check-circle'" aria-hidden="true" />
                <div class="pu-main">
                    <strong>{{ keepTurn(u.title) }}</strong>
                    <small>{{ time(u.happened_at) }}<template v-if="u.staff"> · {{ u.staff }}</template><template v-if="u.left_text"> · {{ u.left_text.toLowerCase() }}</template></small>
                    <small v-if="u.note">Ghi chú: {{ u.note }}</small>
                </div>
            </li>
        </ul>
        <button v-if="hidden > 0" type="button" class="pu-more" @click="all = true">Xem thêm {{ hidden }} lượt</button>
    </div>
</template>
