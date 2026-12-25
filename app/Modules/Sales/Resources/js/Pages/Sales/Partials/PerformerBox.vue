<script setup>
import { computed } from 'vue';
import InputText from 'primevue/inputtext';
import MultiSelect from 'primevue/multiselect';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import DateInput from '@/Components/DateInput.vue';
import HelpTip from '@/Components/HelpTip.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { addDays, toYmd } from '@/utils/date';

/**
 * Ô "Nhân viên thực hiện" ở phần thanh toán (bật ở Cài đặt bán hàng). Để trống thì người bán là người thực hiện.
 * Chọn người rồi mới mở thêm việc cần làm, ngày giờ hẹn, địa chỉ, ghi chú; thanh toán xong app tự giao việc.
 */
const props = defineProps({
    options: { type: Object, required: true }, // AssignsTasks::options { staff, titles, max_staff, max_days }
});
const model = defineModel({ type: Object, required: true }); // { staff: [id], title, date, time, address, note }

const field = (key) => computed({ get: () => model.value[key], set: (v) => (model.value = { ...model.value, [key]: v ?? '' }) });
const staff = computed({ get: () => model.value.staff, set: (v) => (model.value = { ...model.value, staff: v ?? [] }) });
const [title, date, time, address, note] = ['title', 'date', 'time', 'address', 'note'].map(field);

const today = computed(() => (model.value.staff.length ? toYmd(new Date()) : null)); // tính lại mỗi lần chọn người, trang có thể mở qua đêm
const maxDate = computed(() => addDays(today.value, props.options.max_days));
</script>

<template>
    <div class="pos-staff">
        <span>
            <label for="pos-performers">Nhân viên thực hiện</label>
            <HelpTip>Người đi lắp đặt, giao hàng, bảo hành. Thanh toán xong app tự giao việc và báo cho họ. Bỏ trống thì nhân viên bán là người thực hiện. Hoa hồng vẫn tính cho nhân viên bán.</HelpTip>
        </span>
        <MultiSelect
            v-model="staff"
            inputId="pos-performers"
            :options="options.staff"
            optionLabel="name"
            optionValue="id"
            filter
            filterPlaceholder="Tìm nhân viên"
            :showToggleAll="false"
            :selectionLimit="options.max_staff"
            :maxSelectedLabels="2"
            selectedItemsLabel="Đã chọn {0} người"
            placeholder="Nhân viên bán tự làm"
            emptyMessage="Chưa ai có quyền nhận việc"
            emptyFilterMessage="Không thấy nhân viên nào"
            showClear
            fluid
        >
            <template #option="{ option }">
                <span class="pos-perf">
                    <UserAvatar :name="option.name" :url="option.avatar_url" />
                    <span>{{ option.name }}<small v-if="option.technician">Kỹ thuật</small></span>
                </span>
            </template>
        </MultiSelect>
    </div>

    <div v-if="staff.length" class="pos-job" role="group" aria-label="Việc giao cho nhân viên thực hiện">
        <div>
            <label for="pos-job-title">Việc cần làm</label>
            <Select v-model="title" inputId="pos-job-title" :options="options.titles" editable maxlength="150" fluid />
        </div>
        <div class="is-half">
            <label for="pos-job-date">Ngày làm</label>
            <DateInput v-model="date" inputId="pos-job-date" :min="today" :max="maxDate" />
        </div>
        <div class="is-half">
            <label for="pos-job-time">Giờ hẹn</label>
            <TimeSelect v-model="time" inputId="pos-job-time" placeholder="Chưa hẹn" />
        </div>
        <div>
            <label for="pos-job-address">Địa chỉ</label>
            <InputText id="pos-job-address" v-model="address" maxlength="255" autocomplete="off" fluid />
        </div>
        <div>
            <label for="pos-job-note">Ghi chú cho người làm</label>
            <Textarea id="pos-job-note" v-model="note" rows="1" autoResize maxlength="1000" fluid />
        </div>
    </div>
</template>
