<script setup>
import { computed } from 'vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import PetArt from './PetArt.vue';
import TreeArt from './TreeArt.vue';

/** Thẻ chi tiết khi chạm một thú / một chậu cây trong cảnh Vườn thú (khung nổi trên máy tính, khung trượt trên điện thoại). */
const props = defineProps({
    kind: { type: String, required: true }, // pet | tree
    item: { type: Object, required: true },
    showName: { type: Boolean, default: true }, // khung trượt đã có tên ở tiêu đề
});

const hpColor = computed(() => (props.item.hp >= 70 ? '#3E8E5F' : props.item.hp >= 40 ? '#C98A1B' : '#C2543E'));
// petArt tự thu nhỏ thú con / thú nhỡ: vẽ khung lớn hơn để hình vừa ô 72px
const petSize = computed(() => Math.round([84, 84 / 0.7, 84 / 0.86, 84][props.item.stage] ?? 84));
const locPct = computed(() => Math.min(100, Math.round(((props.item.loc ?? 0) * 100) / Math.max(1, props.item.goal ?? 1))));
</script>

<template>
    <div class="zs-info">
        <header v-if="showName" class="zs-info-who">
            <UserAvatar :name="item.name" :url="item.avatar_url" />
            <strong>{{ item.name }}</strong>
            <span v-if="item.me" class="zs-info-me">Bạn</span>
        </header>

        <template v-if="kind === 'pet'">
            <div class="zs-info-main">
                <span class="zs-info-art"><PetArt :species="item.species" :stage="item.stage" :mood="item.mood" :size="petSize" still decorative /></span>
                <div class="zs-info-text">
                    <p class="zs-info-title">{{ item.pet_name }} · {{ item.species_name }}</p>
                    <p class="zs-info-chips">
                        <span class="zs-chip">{{ item.stage_name }}</span>
                        <span class="zs-chip vt-status" :class="`is-${item.mood}`">{{ item.mood_name }}</span>
                        <span v-if="item.frame" class="zs-chip zs-chip-frame" :class="`is-frame-${item.frame.key}`">Khung {{ item.frame.name }}</span>
                    </p>
                    <p v-if="item.birthday" class="zs-info-bday"><i class="pi pi-gift" aria-hidden="true" /> Hôm nay sinh nhật</p>
                </div>
            </div>
            <div class="pc-stat">
                <div class="pc-bar"><span>Sức khỏe</span><span>{{ item.hp }}/100</span></div>
                <div class="pc-meter" role="meter" aria-label="Sức khỏe" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="item.hp">
                    <i :style="{ width: `${item.hp}%`, background: hpColor }" />
                </div>
            </div>
            <div class="pc-stat">
                <div class="pc-bar"><span>Tiến hóa</span><span>{{ item.grow_text }}</span></div>
                <div class="pc-meter" role="meter" aria-label="Tiến hóa" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="item.grow">
                    <i class="is-grow" :style="{ width: `${item.grow}%` }" />
                </div>
            </div>
        </template>

        <template v-else>
            <div class="zs-info-main">
                <span class="zs-info-art is-tree">
                    <TreeArt v-if="item.tree" :tree="item.tree" :stage="item.stage" :size="72" still decorative />
                    <i v-else class="pi pi-question" aria-hidden="true" />
                </span>
                <div class="zs-info-text">
                    <p class="zs-info-title">{{ item.tree ? `Cây ${item.tree_name.toLowerCase()}` : 'Chưa chọn cây' }}</p>
                    <p class="zs-info-chips"><span class="zs-chip">{{ item.stage_name }}</span></p>
                </div>
            </div>
            <div class="pc-stat">
                <div class="pc-bar"><span>Lộc</span><span>{{ item.loc }}/{{ item.goal }}</span></div>
                <div class="pc-meter is-tree" role="meter" aria-label="Lộc của cây may mắn" aria-valuemin="0" :aria-valuemax="item.goal" :aria-valuenow="item.loc">
                    <i class="is-loc" :style="{ width: `${locPct}%` }" />
                </div>
            </div>
        </template>
    </div>
</template>
