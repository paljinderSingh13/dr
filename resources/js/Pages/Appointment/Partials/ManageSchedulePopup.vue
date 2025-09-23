<script setup>
import { ref, watch } from 'vue'

import StartDelayForm from './ManageSchedule/StartDelayForm.vue'
import BetweenDelayForm from './ManageSchedule/BetweenDelayForm.vue'
import SkipShiftsForm from './ManageSchedule/SkipShiftsForm.vue'
import NewScheduleForm from './ManageSchedule/NewScheduleForm.vue'

const props = defineProps({
  shifts: { type: Array, default: () => [] },
  appointments: { type: Array, default: () => [] },
  doctorId: { type: [Number, String], required: true },
  fetchAppointments: { type: Function, default: null },
  modelValue: { type: Number, default: 0 }, // v-model:selectedShiftIndex
})
const emit = defineEmits(['update:modelValue'])

const show = ref(false)
const open = () => (show.value = true)
const close = () => (show.value = false)
defineExpose({ open, close })

const tabs = [
  { key: 'start', label: 'Start Delay', desc: 'Delay the entire shift start time. This will move all appointments for the selected shift forward by the specified minutes.' },
  { key: 'between', label: 'Between Delay', desc: 'Add extra gap between appointments (e.g. 5–10 mins) for the selected shift.' },
  { key: 'skip', label: 'Skip Shifts', desc: 'Temporarily skip one or more shifts for today. Use this to mark shifts unavailable.' },
  { key: 'new', label: 'New Schedule', desc: 'Set a new start/end time for the selected shift for today.' },
]
const activeTab = ref('start')
const tabsMap = Object.fromEntries(tabs.map(t => [t.key, t]))

// selected shift index (v-model style)
const selectedShiftIndex = ref(props.modelValue || 0)
watch(() => props.modelValue, (v) => (selectedShiftIndex.value = v))
watch(selectedShiftIndex, (v) => emit('update:modelValue', v))
</script>

<template>
  <transition
    enter-active-class="duration-200 ease-out"
    enter-from-class="opacity-0 scale-95"
    enter-to-class="opacity-100 scale-100"
    leave-active-class="duration-150 ease-in"
    leave-from-class="opacity-100 scale-100"
    leave-to-class="opacity-0 scale-95"
  >
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-3xl p-6">
        <!-- Header -->
        <div class="flex justify-between items-center mb-2">
          <h3 class="text-xl font-bold text-slate-800">Manage Today’s Schedule</h3>
          <button @click="close" class="text-slate-500 hover:text-slate-800 rounded-full p-2 hover:bg-slate-100">✕</button>
        </div>

        <!-- Tabs wrapper: tabs overlap baseline which is under them -->
        <div class="relative mb-2">
          <!-- pills row (positioned absolutely to overlap baseline) -->
          <div >
            <div class="flex items-end gap-4">
              <button
                v-for="t in tabs"
                :key="t.key"
                @click="activeTab = t.key"
                :aria-selected="activeTab === t.key"
                class="relative px-5 py-2.5 rounded-t-xl border border-slate-200 bg-white text-sm font-medium transition"
                :class="activeTab === t.key ? 'text-indigo-600 border-b-white z-20' : 'text-slate-600 hover:text-indigo-600 z-10'"
              >
                {{ t.label }}
              </button>
            </div>
          </div>

          <!-- baseline under tabs (now placed after absolute pills so it appears below them) -->
          <div class=" border-b border-slate-200"></div>
        </div>

        <!-- Tab explanation (visible under the baseline) -->
        <div class="mt-3 mb-4">
          <p class="text-sm text-slate-600">
            {{ tabsMap[activeTab]?.desc }}
          </p>
        </div>

        <!-- content area -->
        <div class="mt-1 ">
          <!-- START DELAY -->
          <div class="h-[420px]"> 
            <StartDelayForm
              v-if="activeTab === 'start'"
              v-model:selectedShiftIndex="selectedShiftIndex"
              :shifts="shifts"
              :appointments="appointments"
              :doctor-id="doctorId"
              :fetch-appointments="fetchAppointments"
              @close="close"
            />

            <!-- BETWEEN DELAY (UI only) -->
            <BetweenDelayForm
              v-if="activeTab === 'between'"
              v-model:selectedShiftIndex="selectedShiftIndex"
              :shifts="shifts"
              @close="close"
              @save="() => {}"
            />

            <!-- SKIP SHIFTS (UI only) -->
            <SkipShiftsForm
              v-if="activeTab === 'skip'"
              v-model:selectedShiftIndex="selectedShiftIndex"
              :shifts="shifts"
              @close="close"
              @save="() => {}"
            />

            <!-- NEW SCHEDULE (UI only) -->
            <NewScheduleForm
              v-if="activeTab === 'new'"
              v-model:selectedShiftIndex="selectedShiftIndex"
              :shifts="shifts"
              @close="close"
              @save="() => {}"
            />
        </div>
        </div>
      </div>
    </div>
  </transition>
</template>

<style scoped>
/* no extra CSS — layout handled via Tailwind classes above */
/* If you want the baseline a little higher or lower tweak the 'mt-8' on baseline above. */
</style>
