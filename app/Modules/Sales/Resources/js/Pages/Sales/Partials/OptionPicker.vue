<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import InputNumber from 'primevue/inputnumber';
import AppDialog from '@/Components/AppDialog.vue';
import { useMoney } from '@/composables/useMoney';
import { useMedia } from '@/composables/useMedia';
import { defaultPicks, extraPrice, missingGroup, partsOf, picksText, setsLeft, togglePick } from '@/utils/assembly';
import { fmtQty } from '../pos';

/**
 * Hộp chọn cấu hình của sản phẩm ghép (loại cột, van, phụ kiện...). Điện thoại: tấm kéo từ dưới lên.
 * Mở sẵn các lựa chọn mặc định, giá và số bộ còn ghép được đổi ngay khi bấm. Thiếu linh kiện chỉ cảnh báo, server quyết định khi thanh toán.
 *   target = { name, unit, assembly, base (giá chưa cộng lựa chọn), picks: number[] | null, qty, editing }
 */
const props = defineProps({ target: { type: Object, default: null } });
const emit = defineEmits(['done', 'close']);

const { money } = useMoney();
const phone = useMedia('(max-width: 639px)');
const picks = ref([]);
const qty = ref(1);
const valid = (assembly, list) => list.filter((id) => assembly.groups.some((g) => g.options.some((o) => o.id === id)));
watch(
    () => props.target,
    (t) => {
        if (!t) return;
        picks.value = t.picks ? valid(t.assembly, t.picks) : defaultPicks(t.assembly);
        qty.value = t.qty || 1;
    },
    { immediate: true },
);

const assembly = computed(() => props.target?.assembly ?? { components: [], groups: [] });
const price = computed(() => (props.target?.base ?? 0) + extraPrice(assembly.value, picks.value));
const missing = computed(() => missingGroup(assembly.value, picks.value));
const sets = computed(() => setsLeft(partsOf(assembly.value, picks.value)));
const short = computed(() => sets.value !== null && sets.value < (qty.value || 1));
const out = (option) => setsLeft(partsOf({ components: option.components, groups: [] }, [])) === 0;
const on = (option) => picks.value.includes(option.id);
const pick = (group, option) => (picks.value = togglePick(picks.value, group, option));

function confirm() {
    if (missing.value) return;
    emit('done', { picks: picks.value, qty: qty.value || 1 });
}
</script>

<template>
    <AppDialog
        :visible="!!target"
        :header="target?.name"
        :focusFirst="false"
        :position="phone ? 'bottom' : 'center'"
        :draggable="false"
        :style="{ width: phone ? '100vw' : '36rem', maxWidth: phone ? '100vw' : '96vw' }"
        class="op-dialog"
        @update:visible="emit('close')"
    >
        <div class="op">
            <section v-for="g in assembly.groups" :key="g.id" :role="g.multiple ? 'group' : 'radiogroup'" :aria-label="g.name">
                <h4 class="op-title">{{ g.name }} <small>{{ g.multiple ? 'chọn nhiều' : g.required ? 'chọn một' : 'tùy chọn' }}</small></h4>
                <div class="op-list">
                    <button v-for="o in g.options" :key="o.id" type="button" class="op-item" :role="g.multiple ? 'checkbox' : 'radio'" :aria-checked="on(o)" @click="pick(g, o)">
                        <i :class="['pi', on(o) ? (g.multiple ? 'pi-check-square' : 'pi-check-circle') : g.multiple ? 'pi-stop' : 'pi-circle']" aria-hidden="true" />
                        <span class="op-name">{{ o.name }}<small v-if="out(o)" class="op-out">Hết hàng</small></span>
                        <span v-if="o.price > 0" class="op-price">+{{ money(o.price) }}</span>
                    </button>
                </div>
            </section>
        </div>

        <template #footer>
            <div class="op-foot">
                <p v-if="missing" class="op-note">Hãy chọn {{ missing.name }}.</p>
                <p v-else-if="short" class="op-note">{{ sets > 0 ? `Linh kiện trong kho chỉ đủ ghép ${fmtQty(sets)} ${target?.unit || 'bộ'}.` : 'Không đủ linh kiện trong kho để ghép cấu hình này.' }}</p>
                <p v-else class="op-pick">{{ picksText(assembly, picks) }}</p>
                <InputNumber v-model="qty" class="pos-qty" showButtons buttonLayout="horizontal" :min="1" :max="9999" :maxFractionDigits="0" locale="vi-VN" aria-label="Số lượng" :input-props="{ inputmode: 'numeric' }" />
                <Button class="op-ok" :disabled="!!missing" @click="confirm">
                    <span>{{ target?.editing ? 'Cập nhật' : phone ? 'Thêm' : 'Thêm vào đơn' }}</span>
                    <strong>{{ money(price * (qty || 1)) }}</strong>
                </Button>
            </div>
        </template>
    </AppDialog>
</template>
