<script setup>
import { ref, computed, watch } from 'vue'
import axios from 'axios'
import { successAlert, errorAlert, confirmAlert } from '@/Plugins/alert.js'

/*
Props assumed:
- shifts: [{ id, from, to, start_delay_minutes?, delay_applied_at? }]
- appointments: [{ id, patient_name, appointment_time, formatted_time?, created_at?, schedule_id }]
- doctorId, fetchAppointments
*/

const props = defineProps({
  shifts: { type: Array, default: () => [] },
  appointments: { type: Array, default: () => [] },
  doctorId: { type: [Number, String], required: true },
  fetchAppointments: { type: Function, default: null },
  selectedShiftIndex: { type: Number, default: 0 },
})
const emit = defineEmits(['update:selectedShiftIndex', 'close'])

// local index that syncs with parent via v-model:selectedShiftIndex
const idx = ref(props.selectedShiftIndex)
watch(() => props.selectedShiftIndex, v => (idx.value = v))
watch(idx, v => emit('update:selectedShiftIndex', v))

const selectedShift = computed(() => props.shifts[idx.value] || null)

const predefinedReasons = [
  'Doctor is running late due to unavoidable traffic delay.',
  'Doctor is attending to an emergency case at the hospital.',
  'Doctor is delayed due to a scheduled hospital meeting.',
  'Doctor is unavailable temporarily due to technical or administrative issues.',
  'Doctor is stepping out briefly for an urgent personal matter.',
  'Other'
]

// form state
const delayForm = ref({
  schedule_id: selectedShift.value?.id || null,
  delay_minutes: 15,
  reason: '',
  custom_reason: '',
  effective_at: null,
})
// keep schedule_id in sync with shift
watch(selectedShift, (s) => {
  delayForm.value.schedule_id = s?.id || null
})

const applyingDelay = ref(false)

// preview array: { appointment, old_time, new_time_input (HH:MM), suggested_iso, notes? }
const preview = ref([])
const previewEdited = ref(false)

// helper: parse appointment_time or formatted_time into Date
function parseAppointmentTime(item) {
  if (!item) return new Date()
  if (item.appointment_time) {
    const d = new Date(item.appointment_time)
    if (!isNaN(d)) return d
  }
  if (item.formatted_time) {
    try {
      const today = new Date()
      const d = new Date(`${today.toDateString()} ${item.formatted_time}`)
      if (!isNaN(d)) return d
    } catch (e) {}
  }
  // fallback to now
  return new Date()
}
const addMinutesToDate = (d, m) => new Date(d.getTime() + m * 60000)
const formattedTimeFromDate = (d) => d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
function timeInputFromDate(d) {
  const hh = String(d.getHours()).padStart(2, '0')
  const mm = String(d.getMinutes()).padStart(2, '0')
  return `${hh}:${mm}`
}
function timeInputToIso(timeStr) {
  if (!timeStr) return null
  const [hh, mm] = timeStr.split(':').map(Number)
  const today = new Date()
  today.setHours(hh, mm, 0, 0)
  return today.toISOString()
}

// Core: build preview with rules:
// 1) only future appointments (appointment_time > now)
// 2) if shift has existing start_delay_minutes & delay_applied_at, consider whether appointment was created before or after delay
//    - if appointment.created_at < delay_applied_at => appointment_time likely DOES NOT include previous delay => add existingDelay + newDelay
//    - else appointment_time already included existingDelay => add only newDelay
// 3) if shift has no existing delay, new_time = appointment_time + newDelay
function buildPreStartPreview() {
  preview.value = []
  previewEdited.value = false

  if (!selectedShift.value) return

  const minutes = parseInt(delayForm.value.delay_minutes, 10)
  if (isNaN(minutes) || minutes < 0) {
    // invalid input — leave preview empty
    return
  }

  // existing delay on shift (assumed number of minutes)
  const existingDelay = Number(selectedShift.value.start_delay_minutes ?? selectedShift.value.start_delay ?? 0) || 0
  // when the existing delay was applied (ISO string); may be undefined
  const delayAppliedAt = selectedShift.value.delay_applied_at ? new Date(selectedShift.value.delay_applied_at) : null

  const now = new Date()

  // get relevant appointments for this shift, exclude past ones
  const affected = props.appointments
    .filter(a => a.schedule_id === selectedShift.value.id)
    .filter(a => {
      const apptDate = parseAppointmentTime(a)
      // show only future ones
      return apptDate.getTime() > now.getTime()
    })
    .sort((a, b) => parseAppointmentTime(a).getTime() - parseAppointmentTime(b).getTime())

  if (!affected.length) {
    preview.value = []
    return
  }

  preview.value = affected.map(a => {
    const oldD = parseAppointmentTime(a)

    // determine whether appointment_time already includes existingDelay
    let applyExistingDelay = false
    if (existingDelay > 0 && delayAppliedAt && a.created_at) {
      try {
        const created = new Date(a.created_at)
        // if appointment was created BEFORE the delay was applied, its appointment_time likely DOES NOT include existingDelay
        if (created.getTime() < delayAppliedAt.getTime()) {
          applyExistingDelay = true
        } else {
          applyExistingDelay = false
        }
      } catch (e) {
        // parsing error → be conservative: assume appointment was created after delayAppliedAt (do not add existingDelay)
        applyExistingDelay = false
      }
    } else {
      // no existing delay or missing timestamps — treat as no previous delay included in appointment_time
      // (so we won't double-add anything; since existingDelay==0, effect is same)
      applyExistingDelay = existingDelay > 0 && !delayAppliedAt ? false : false
    }

    // compute suggested new Date:
    // If applyExistingDelay true: new = old + existingDelay + minutes
    // Else: new = old + minutes
    let suggested = oldD
    if (applyExistingDelay) {
      suggested = addMinutesToDate(suggested, existingDelay)
    }
    suggested = addMinutesToDate(suggested, minutes)

    return {
      appointment: a,
      old_time: formattedTimeFromDate(oldD),
      new_time_input: timeInputFromDate(suggested),
      suggested_iso: suggested.toISOString(),
      meta: {
        existingDelay,
        applyExistingDelay,
        delayAppliedAt: delayAppliedAt ? delayAppliedAt.toISOString() : null
      }
    }
  })
}

// auto-refresh preview when shift or minutes change
watch(selectedShift, buildPreStartPreview)
watch(() => delayForm.value.delay_minutes, buildPreStartPreview)

// when user edits a new_time input for a row
function onEditNewTime(rowIndex, newValue) {
  preview.value[rowIndex].new_time_input = newValue
  previewEdited.value = true
}

// build overrides array of { appointment_id, new_time_iso } from preview edits
function buildOverridesFromPreview() {
  const overrides = []
  for (const p of preview.value) {
    const suggestedTime = timeInputFromDate(new Date(p.suggested_iso))
    if (p.new_time_input && p.new_time_input !== suggestedTime) {
      const iso = timeInputToIso(p.new_time_input)
      if (iso) overrides.push({ appointment_id: p.appointment.id, new_time: iso })
    }
  }
  return overrides
}

// Apply pre-start delay to backend
async function applyPreStartDelay() {
  const minutes = parseInt(delayForm.value.delay_minutes, 10)
  if (!selectedShift.value || !delayForm.value.schedule_id) {
    errorAlert('No shift selected.')
    return
  }
  if (isNaN(minutes) || minutes < 0) {
    errorAlert('Please enter a valid delay in minutes.')
    return
  }

  const ok = await confirmAlert(
    `Apply ${minutes} minute(s) delay to Shift "${idx.value + 1}"?`,
    'Yes, apply delay'
  )
  if (!ok.isConfirmed) return

  applyingDelay.value = true
  try {
    const overrides = buildOverridesFromPreview() // may be empty

    const payload = {
      user_id: props.doctorId,
      type: 'pre_start',
      start_date: null,
      end_date: null,
      delay_minutes: minutes,
      effective_at: delayForm.value.effective_at || (selectedShift.value?.from_time || selectedShift.value?.from) || null,
      schedule_id: delayForm.value.schedule_id,
      reason: delayForm.value.reason === 'Other' ? (delayForm.value.custom_reason || delayForm.value.reason) : delayForm.value.reason,
      // optional overrides
      overrides: overrides.length ? overrides : undefined,
    }

    const res = await axios.post('/doctor/delays/pre-start', payload)
    successAlert(res.data?.message || 'Delay applied.')
    if (typeof props.fetchAppointments === 'function') await props.fetchAppointments()
    emit('close')
  } catch (e) {
    console.error(e)
    const msg = e?.response?.data?.error || e?.response?.data?.message || 'Failed to apply delay.'
    errorAlert(msg)
  } finally {
    applyingDelay.value = false
  }
}
</script>

<template>
  <!-- ---------- PREVIEW (above the form) ---------- -->
  <div class="mb-6">
    <div class="flex items-center justify-between mb-2">
      <h4 class="text-sm font-semibold text-slate-700">Preview (appointments that will move)</h4>
      <div class="flex items-center gap-3">
        <button @click="buildPreStartPreview" type="button" class="text-sm px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200">Refresh</button>
        <span v-if="previewEdited" class="text-xs text-yellow-700">You edited times — edits will be submitted.</span>
      </div>
    </div>

    <div v-if="preview.length" class="overflow-auto border rounded-lg p-2 bg-white">
      <table class="w-full text-sm">
        <thead class="text-slate-500 text-xs">
          <tr class="border-b">
            <th class="text-left py-2">#</th>
            <th class="text-left py-2">Patient</th>
            <th class="text-left py-2">Old</th>
            <th class="text-left py-2">New (editable)</th>
            <th class="text-left py-2">Note</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(p, i) in preview" :key="p.appointment.id" class="even:bg-slate-50">
            <td class="py-2 align-top">{{ i + 1 }}</td>
            <td class="py-2 align-top">{{ p.appointment.patient_name || p.appointment.patient_id || p.appointment.id }}</td>
            <td class="py-2 align-top">{{ p.old_time }}</td>
            <td class="py-2 align-top">
              <input
                type="time"
                :value="p.new_time_input"
                @input="onEditNewTime(i, $event.target.value)"
                class="rounded-lg border-slate-300 px-2 py-1 focus:ring-sky-500 focus:border-sky-500"
              />
            </td>
            <td class="py-2 align-top text-xs text-slate-500">
              <div v-if="p.meta">
                <div v-if="p.meta.existingDelay && p.meta.applyExistingDelay">includes existing delay (will add previous + new)</div>
                <div v-else-if="p.meta.existingDelay">existing delay present but appointment created after delay — will add only new delay</div>
                <div v-else>no previous shift delay</div>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-else class="text-xs text-slate-400">No future appointments for this shift. Change shift to see future appointments, or adjust minutes.</div>
  </div>

  <!-- ---------- FORM (below preview) ---------- -->


  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
    <div>
      <label class="block text-sm font-medium text-slate-700">Select Shift</label>
      <select v-model="idx" class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500">
        <option v-for="(s, i) in props.shifts" :key="s.id || i" :value="i">
          Shift {{ i + 1 }}: {{ s.from || s.from_time || '—' }} – {{ s.to || s.to_time || '—' }}
        </option>
      </select>
    </div>
    <div>
      <label class="block text-sm font-medium text-slate-700">Delay (minutes)</label>
      <input type="number" v-model.number="delayForm.delay_minutes" min="0" step="1"
             class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
    </div>
  </div>

  <div class="mb-4">
    <label class="block text-sm font-medium text-slate-700">Reason</label>
    <select v-model="delayForm.reason" class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500">
      <option disabled value="">Select reason</option>
      <option v-for="r in predefinedReasons" :key="r" :value="r">{{ r }}</option>
    </select>
    <div v-if="delayForm.reason === 'Other'" class="mt-2">
      <input type="text" v-model="delayForm.custom_reason" placeholder="Please enter the reason"
             class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
    </div>
  </div>

  <!-- actions -->
  <div class="flex justify-end gap-3 pt-2">
    <button type="button" @click="$emit('close')"
            class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">
      Close
    </button>
    <button type="button" @click="applyPreStartDelay" :disabled="applyingDelay"
            class="rounded-lg bg-gradient-to-r from-yellow-400 to-yellow-500 px-5 py-2 text-sm font-semibold text-slate-900 shadow hover:brightness-95">
      <span v-if="!applyingDelay">Apply Delay</span>
      <span v-else>Applying...</span>
    </button>
  </div>
</template>

<style scoped>
/* small visual: keep preview inputs compact */
input[type="time"] { padding: 6px 8px; border-radius: 8px; }
</style>
