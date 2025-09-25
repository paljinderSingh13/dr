<template>
  <div class="space-y-4">
    <!-- Header + Add more -->
    <div class="flex items-center justify-between">
      <div class="text-sm text-slate-600">
        Set a new start/end time for each shift for today. Preview original schedule below, then edit individual items or add new entries.
      </div>
      <div class="flex items-center gap-2">
        <button @click="addNewRow" class="px-3 py-1 bg-sky-600 text-white rounded text-sm">Add more</button>
      </div>
    </div>

    <!-- PREVIEW: Original shifts (read-only) -->
    <div class="border rounded bg-white p-3">
      <div class="text-sm font-medium mb-2">Preview — Original shifts</div>
      <div v-if="(!props.shifts || props.shifts.length === 0)" class="text-sm text-slate-500">No shifts available.</div>
      <ul v-else class="space-y-2">
        <li v-for="(s, i) in props.shifts" :key="`preview-${s.id}`" class="flex justify-between items-center">
          <div>
            <div class="font-medium">Shift {{ i + 1 }}</div>
            <div class="text-xs text-slate-500">
              {{ formatAMPM(s.from_time || s.from) }} — {{ formatAMPM(s.to_time || s.to) }}
            </div>
          </div>
          <div class="text-xs text-slate-400">ID: {{ s.id }}</div>
        </li>
      </ul>
    </div>

    <!-- NEW rows created by Add more -->
    <div v-if="newRows.length" class="space-y-3">
      <div v-for="(r, i) in newRows" :key="r.localId" class="border rounded p-3 bg-white">
        <div class="grid grid-cols-3 gap-3 items-end">
          <div>
            <label class="block text-xs text-slate-600">New Start Time</label>
            <FlatPickr v-model="r.from_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
          </div>

          <div>
            <label class="block text-xs text-slate-600">New End Time</label>
            <FlatPickr v-model="r.to_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
          </div>

          <div class="flex gap-2">
            <button @click="saveNewRow(r)" class="px-3 py-1 bg-emerald-600 text-white rounded text-sm">Save</button>
            <button @click="cancelNewRow(i)" class="px-3 py-1 bg-slate-100 border rounded text-sm">Cancel</button>
            <button @click="removeNewRow(i)" class="px-3 py-1 bg-rose-50 text-rose-600 border rounded text-sm">Delete</button>
          </div>
        </div>
      </div>
    </div>

    <!-- EXISTING shifts list + inline editors -->
    <div class="space-y-3">
      <div v-if="props.shifts.length === 0" class="text-sm text-slate-500 p-3 border rounded">
        No existing shifts.
      </div>

      <div v-for="(s, i) in props.shifts" :key="s.id" class="border rounded p-3 bg-white">
        <!-- view mode -->
        <div v-if="!editing[s.id]?.open" class="flex justify-between items-center">
          <div>
            <div class="font-medium">Shift {{ i + 1 }}</div>
            <div class="text-xs text-slate-500">
              <!-- original display (preview already above) but keep here to show per-row value -->
              <div>Original: {{ formatAMPM(s.from_time || s.from) }} — {{ formatAMPM(s.to_time || s.to) }}</div>
              <div v-if="s.new_from || s.new_start_time" class="text-xs text-indigo-600">Current override: {{ formatAMPM(s.new_from || s.new_start_time) }} — {{ formatAMPM(s.new_to || s.new_end_time) }}</div>
            </div>
          </div>
          <div class="flex gap-2">
            <button @click="openEditor(s)" class="px-3 py-1 text-sm border rounded bg-white hover:bg-slate-50">Change</button>
            <button @click="deleteShift(s)" class="px-3 py-1 text-sm bg-rose-50 text-rose-600 border rounded hover:bg-rose-100">Delete</button>
          </div>
        </div>

        <!-- edit mode -->
        <div v-else class="mt-3 grid grid-cols-3 gap-3 items-end">
          <div>
            <label class="block text-xs text-slate-600">New Start Time</label>
            <FlatPickr v-model="editing[s.id].from_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
          </div>

          <div>
            <label class="block text-xs text-slate-600">New End Time</label>
            <FlatPickr v-model="editing[s.id].to_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
          </div>

          <div class="flex gap-2">
            <button @click="saveShift(s)" :disabled="editing[s.id].saving" class="px-3 py-1 bg-emerald-600 text-white rounded text-sm">
              {{ editing[s.id].saving ? 'Saving...' : 'Save' }}
            </button>
            <button @click="cancelEdit(s)" class="px-3 py-1 bg-slate-100 border rounded text-sm">Cancel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- footer -->
    <div class="flex justify-end gap-3">
      <button @click="$emit('close')" class="px-4 py-2 text-sm bg-slate-200 rounded">Close</button>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref, watch } from 'vue'
import Swal from 'sweetalert2'

// Flatpickr
import FlatPickr from 'vue-flatpickr-component'
import 'flatpickr/dist/themes/airbnb.css'

const props = defineProps({
  shifts: { type: Array, default: () => [] },
})

const emit = defineEmits(['update-shift', 'delete-shift', 'create-shift', 'close'])

// Flatpickr config (AM/PM)
const timeOptions = {
  enableTime: true,
  noCalendar: true,
  dateFormat: 'h:i K', // "3:00 PM"
  time_24hr: false,
  // minuteIncrement: 5
}

// editing state for existing shifts
const editing = reactive({})

// initialize editing map with values from props (immediate)
watch(() => props.shifts, (newShifts) => {
  for (const s of newShifts) {
    if (!editing[s.id]) {
      editing[s.id] = {
        open: false,
        from_time: s.new_from ?? s.new_start_time ?? s.from_time ?? s.from ?? '',
        to_time: s.new_to ?? s.new_end_time ?? s.to_time ?? s.to ?? '',
        saving: false,
      }
    } else if (!editing[s.id].open) {
      // keep values in sync when not editing
      editing[s.id].from_time = s.new_from ?? s.new_start_time ?? s.from_time ?? s.from ?? ''
      editing[s.id].to_time = s.new_to ?? s.new_end_time ?? s.to_time ?? s.to ?? ''
    }
  }
}, { immediate: true })

// new rows state
const newRows = reactive([]) // each: { localId, from_time, to_time }
let newCounter = 1

function addNewRow() {
  newRows.push({ localId: `new-${newCounter++}`, from_time: '', to_time: '' })
}

function removeNewRow(index) {
  newRows.splice(index, 1)
}

function cancelNewRow(index) {
  removeNewRow(index)
}

// helpers to parse AM/PM string "3:00 PM" -> minutes or handle "HH:MM"
function parseAMPMToMinutes(str) {
  if (!str) return null
  const s = String(str).trim()
  // If contains AM/PM
  const ampmMatch = s.match(/(\d{1,2}):(\d{2})\s*(AM|PM)/i)
  if (ampmMatch) {
    let hh = parseInt(ampmMatch[1], 10)
    const mm = parseInt(ampmMatch[2], 10)
    const ampm = ampmMatch[3].toUpperCase()
    if (ampm === 'PM' && hh < 12) hh += 12
    if (ampm === 'AM' && hh === 12) hh = 0
    return hh * 60 + mm
  }
  // fallback: HH:MM (24h)
  const parts = s.split(':').map(n => parseInt(n, 10))
  if (parts.length >= 2 && !Number.isNaN(parts[0]) && !Number.isNaN(parts[1])) {
    return parts[0] * 60 + parts[1]
  }
  return null
}

// format 24h "HH:MM" or already AM/PM to display
function formatAMPM(timeStr) {
  if (!timeStr) return '--:--'
  const s = String(timeStr).trim()
  // if already contains AM/PM, return as-is
  if (/\b(?:AM|PM)\b/i.test(s)) return s
  const parts = s.split(':').map(n => parseInt(n, 10))
  if (parts.length < 2 || Number.isNaN(parts[0]) || Number.isNaN(parts[1])) return s
  const hh = parts[0]
  const mm = parts[1]
  const suffix = hh >= 12 ? 'PM' : 'AM'
  const hour12 = ((hh + 11) % 12) + 1
  return `${hour12}:${String(mm).padStart(2, '0')} ${suffix}`
}

// open editor for an existing shift
function openEditor(s) {
  if (!editing[s.id]) {
    editing[s.id] = { open: true, from_time: s.new_from ?? s.new_start_time ?? s.from_time ?? s.from ?? '', to_time: s.new_to ?? s.new_end_time ?? s.to_time ?? s.to ?? '', saving: false }
  } else {
    editing[s.id].from_time = s.new_from ?? s.new_start_time ?? s.from_time ?? s.from ?? ''
    editing[s.id].to_time = s.new_to ?? s.new_end_time ?? s.to_time ?? s.to ?? ''
    editing[s.id].open = true
  }
}

function cancelEdit(s) {
  if (editing[s.id]) editing[s.id].open = false
}

async function saveShift(s) {
  const ed = editing[s.id]
  const fmin = parseAMPMToMinutes(ed.from_time)
  const tmin = parseAMPMToMinutes(ed.to_time)
  if (fmin === null || tmin === null) {
    await Swal.fire('Invalid', 'Please enter valid times.', 'warning')
    return
  }
  if (fmin >= tmin) {
    await Swal.fire('Invalid', 'Start time must be before end time.', 'warning')
    return
  }

  ed.saving = true
  try {
    // emit update to parent (parent should persist)
    emit('update-shift', { schedule_id: s.id, from_time: ed.from_time, to_time: ed.to_time })
    ed.open = false
    await Swal.fire('Saved', 'Shift updated', 'success')
  } catch (e) {
    console.error(e)
    await Swal.fire('Error', 'Failed to save', 'error')
  } finally {
    ed.saving = false
  }
}

async function deleteShift(s) {
  const res = await Swal.fire({
    title: 'Delete shift?',
    text: 'This will remove the schedule entry for today. Continue?',
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: 'Delete',
  })
  if (!res.isConfirmed) return

  emit('delete-shift', { schedule_id: s.id })
  await Swal.fire('Deleted', 'Shift removed', 'success')
}

// save newly added row
async function saveNewRow(r) {
  const fmin = parseAMPMToMinutes(r.from_time)
  const tmin = parseAMPMToMinutes(r.to_time)
  if (fmin === null || tmin === null) {
    await Swal.fire('Invalid', 'Please select valid times.', 'warning')
    return
  }
  if (fmin >= tmin) {
    await Swal.fire('Invalid', 'Start time must be before end time.', 'warning')
    return
  }

  try {
    emit('create-shift', { from_time: r.from_time, to_time: r.to_time })
    // remove row after emit (parent expected to refresh shifts)
    const idx = newRows.findIndex(x => x.localId === r.localId)
    if (idx !== -1) newRows.splice(idx, 1)
    await Swal.fire('Saved', 'New schedule created', 'success')
  } catch (e) {
    console.error(e)
    await Swal.fire('Error', 'Failed to create', 'error')
  }
}
</script>

<style scoped>
/* small visual tweaks if needed */
</style>
