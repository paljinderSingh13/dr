<script setup>
import { ref, watch, computed } from 'vue'

const props = defineProps({
  shifts: { type: Array, default: () => [] },
  selectedShiftIndex: { type: Number, default: 0 },
})
const emit = defineEmits(['update:selectedShiftIndex', 'close', 'save'])

const idx = ref(props.selectedShiftIndex)
watch(() => props.selectedShiftIndex, v => (idx.value = v))
watch(idx, v => emit('update:selectedShiftIndex', v))

const skipSelected = ref([])
const reason = ref('')
const otherReason = ref('')

const isValid = computed(() => {
  const hasShift = Array.isArray(skipSelected.value) && skipSelected.value.length > 0
  const hasReason = reason.value && reason.value !== ''
  const otherOk = reason.value !== 'other' || (otherReason.value && otherReason.value.trim().length > 0)
  return hasShift && hasReason && otherOk
})

function save() {
  if (!isValid.value) return
  // Normalize otherReason to empty string when not 'other' to keep payload predictable
  const payload = {
    primaryShiftIndex: idx.value,
    skipSelected: Array.from(skipSelected.value),
    reason: reason.value,
    otherReason: reason.value === 'other' ? otherReason.value.trim() : '',
  }
  emit('save', payload)
}
</script>

<template>
 

  <!-- Checkbox list for skipping shifts -->
  <label class="block text-sm font-medium text-slate-700 mb-2">Select Shifts to Skip</label>
  <div class="space-y-2 max-h-40 overflow-y-auto border rounded-lg p-3 bg-white">
    <div v-if="props.shifts.length === 0" class="text-sm text-slate-500">No shifts available.</div>

    <div v-for="(s, i) in props.shifts" :key="s.id || i" class="flex items-start gap-3">
      <input
        type="checkbox"
        :value="i"
        v-model="skipSelected"
        class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
        :id="`skip-${i}`"
      />
      <label :for="`skip-${i}`" class="text-sm text-slate-800">
        <div class="font-medium">Shift {{ i + 1 }}</div>
        <div class="text-xs text-slate-500">
          {{ s.from || s.from_time || '—' }} – {{ s.to || s.to_time || '—' }}
        </div>
      </label>
    </div>
  </div>

  <!-- Reason dropdown -->
  <div class="mt-4">
    <label class="block text-sm font-medium text-slate-700">Reason</label>
    <select v-model="reason" class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500">
      <option disabled value="">Select a reason</option>
      <option value="doctor_unavailable">Doctor Unavailable</option>
      <option value="emergency">Emergency</option>
      <option value="personal">Personal Reason</option>
      <option value="other">Other</option>
    </select>
  </div>

  <!-- Other reason text input -->
  <div v-if="reason === 'other'" class="mt-3">
    <label class="block text-sm font-medium text-slate-700">Enter Reason</label>
    <input
      type="text"
      v-model="otherReason"
      placeholder="Enter your reason"
      class="mt-1 w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500"
    />
  </div>

  <!-- Validation hint -->
  <p v-if="!isValid" class="text-xs text-rose-600 mt-3">
    Please select at least one shift and a reason. If you choose "Other", provide the reason text.
  </p>

  <!-- Actions -->
  <div class="flex justify-end gap-3 mt-6">
    <button @click="$emit('close')"
            class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">
      Close
    </button>

    <button
      :class="[
        'rounded-lg px-5 py-2 text-sm font-semibold text-white shadow',
        isValid ? 'bg-gradient-to-r from-sky-500 to-indigo-500 hover:opacity-95' : 'bg-slate-300 opacity-60 cursor-not-allowed'
      ]"
      :disabled="!isValid"
      @click="save"
    >
      Save
    </button>
  </div>
</template>
