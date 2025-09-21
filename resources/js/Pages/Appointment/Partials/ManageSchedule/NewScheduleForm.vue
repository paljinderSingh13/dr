<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
  shifts: { type: Array, default: () => [] },
  selectedShiftIndex: { type: Number, default: 0 },
})
const emit = defineEmits(['update:selectedShiftIndex', 'close', 'save'])

const idx = ref(props.selectedShiftIndex)
watch(() => props.selectedShiftIndex, v => (idx.value = v))
watch(idx, v => emit('update:selectedShiftIndex', v))

const newStart = ref('')
const newEnd = ref('')
</script>

<template>
  <!-- Shift dropdown first -->
  <div class="mb-4">
    <label class="block text-sm font-medium text-slate-700">Select Shift</label>
    <select v-model="idx" class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500">
      <option v-for="(s, i) in props.shifts" :key="s.id || i" :value="i">
        Shift {{ i + 1 }}: {{ s.from || s.from_time || '—' }} – {{ s.to || s.to_time || '—' }}
      </option>
    </select>
  </div>

  <label class="block text-sm font-medium">New Start Time</label>
  <input v-model="newStart" type="time" class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500" />

  <label class="block text-sm font-medium mt-3">New End Time</label>
  <input v-model="newEnd" type="time" class="w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500" />

  <div class="flex justify-end gap-3 mt-4">
    <button @click="$emit('close')" class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">Close</button>
    <button @click="$emit('save', { shiftIndex: idx, newStart, newEnd })" class="rounded-lg bg-gradient-to-r from-sky-500 to-indigo-500 px-5 py-2 text-sm font-semibold text-white shadow">Save</button>
  </div>
</template>
