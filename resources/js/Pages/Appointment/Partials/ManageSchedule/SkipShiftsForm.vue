<script setup>
import { ref, watch, computed, onMounted } from 'vue'
import axios from 'axios'
import Swal from 'sweetalert2'

/**
 * Props:
 * - shifts: array of shift objects (each shift should have id)
 * - selectedShiftIndex: number (kept for compatibility)
 * - skipId: optional id -> when provided the form will load the existing skip (edit mode)
 * - scheduleId: optional -> if provided we'll try to fetch existing skips for this schedule/day
 * - todayDate: optional -> 'YYYY-MM-DD' (if not provided component will use today's date)
 * - userId: optional
 */
const props = defineProps({
  shifts: { type: Array, default: () => [] },
  selectedShiftIndex: { type: Number, default: 0 },
  skipId: { type: [Number, String], default: null },
  scheduleId: { type: [Number, String], default: null },
  todayDate: { type: String, default: null },
  userId: { type: [Number, String], default: null },
})

const emit = defineEmits(['update:selectedShiftIndex', 'close', 'save', 'saved'])

/* selected primary index (kept from original) */
const idx = ref(props.selectedShiftIndex)
watch(() => props.selectedShiftIndex, v => (idx.value = v))
watch(idx, v => emit('update:selectedShiftIndex', v))

/* form state */
const skipSelected = ref([]) // stores schedule_id values as strings/numbers
const reason = ref('')
const otherReason = ref('')
const loading = ref(false)

/* determine edit mode: either skipId provided or server returned existing rows */
const isEdit = ref(false)

/* validation */
// const isValid = computed(() => {
//   const hasShift = Array.isArray(skipSelected.value) && skipSelected.value.length > 0
//   const hasReason = reason.value && reason.value !== ''
//   const otherOk = reason.value !== 'other' || (otherReason.value && otherReason.value.trim().length > 0)
//   return hasShift && hasReason && otherOk
// })

const isValid = computed(() => {
  const hasShift = Array.isArray(skipSelected.value) && skipSelected.value.length > 0
  const hasReason = reason.value && reason.value !== ''
  const otherOk = reason.value !== 'other' || (otherReason.value && otherReason.value.trim().length > 0)

  if (isEdit.value && skipSelected.value.length === 0) {
    // In update mode: allow "no shifts selected" (will delete all)
    return true
  }

  return hasShift && hasReason && otherOk
})


/* helper: produce YYYY-MM-DD string */
function todayString() {
  return new Date().toISOString().slice(0, 10)
}

/* fetch existing skip rows for scheduleId + todayDate
   Endpoint used: GET /skip-shifts?schedule_id=...&today_date=...
   Expects an array of skip rows (may be empty).
   If rows found, we treat as "edit" and prefill the form.
*/
/* Fetch existing skips for today/current user.
   No query params: server decides user_id & today_date */
async function fetchExistingSkips() {
  loading.value = true
  try {
    const res = await axios.get('/skip-shifts')

    const rows = Array.isArray(res.data) ? res.data : (Array.isArray(res.data.data) ? res.data.data : [])

    if (!rows || rows.length === 0) {
      isEdit.value = false
      skipSelected.value = []
      reason.value = ''
      otherReason.value = ''
      return
    }

    isEdit.value = true
    skipSelected.value = rows.map(r => String(r.schedule_id))
    reason.value = rows[0]?.reason ?? ''
    otherReason.value = rows[0]?.other_reason ?? ''
  } catch (err) {
    console.error('fetchExistingSkips error:', err)
    isEdit.value = false
  } finally {
    loading.value = false
  }
}

/* load when skipId is provided (existing flow) */
async function loadSkipById() {
  if (!props.skipId) return
  loading.value = true
  try {
    const res = await axios.get(`/skip-shifts/${props.skipId}`)
    const skip = res.data

    // Map skip group shape -> fill checkboxes & reason
    if (Array.isArray(skip.skip_selected)) {
      skipSelected.value = skip.skip_selected.map(v => String(v))
    } else if (Array.isArray(skip.data)) {
      // if controller returns {data: [...]}
      skipSelected.value = skip.data.map(r => String(r.schedule_id))
    } else if (skip.schedule_id !== undefined) {
      skipSelected.value = [String(skip.schedule_id)]
    } else {
      skipSelected.value = []
    }

    reason.value = skip.reason ?? skip.other_reason ? skip.other_reason : (skip.reason ?? '')
    otherReason.value = skip.other_reason ?? ''
    isEdit.value = true
  } catch (err) {
    console.error('Failed to load skip by id:', err)
    isEdit.value = false
  } finally {
    loading.value = false
  }
}

/* Save: create or update
   Payload uses skipSelected as array of schedule_ids and today_date.
   POST /skip-shifts to create, PUT /skip-shifts/{id} to update (if skipId provided).
*/
async function save() {
  if (!isValid.value && !isEdit.value) {
    Swal.fire('Invalid', 'Please select at least one shift and a reason.', 'warning')
    return
  }

  loading.value = true
  try {
    let res
  
    if (isEdit.value) {
      
      if (skipSelected.value.length === 0) {
        // ✅ No shifts selected → delete
        await axios.post(`/skip-shifts`,[])
        await Swal.fire('Deleted', 'All skip shifts removed successfully', 'success')
        res = { data: [] }
      } else {
        // ✅ Normal update
        const payload = {
          skipSelected: skipSelected.value.map(v => Number(v)),
          reason: reason.value,
          other_reason: reason.value === 'other' ? otherReason.value.trim() : null,
        }
        res = await axios.post(`/skip-shifts`, payload)
        await Swal.fire('Updated', 'Skip updated successfully', 'success')
      }
    } else {

      // ✅ First-time create
      const payload = {
        skipSelected: skipSelected.value.map(v => Number(v)),
        reason: reason.value,
        other_reason: reason.value === 'other' ? otherReason.value.trim() : null,
      }
      res = await axios.post('/skip-shifts', payload)
      await Swal.fire('Created', 'Skip created successfully', 'success')
    }

    emit('saved', res.data)
  } catch (err) {
    console.error('Save failed:', err)
    const msg = err.response?.data?.message
      || (err.response?.data?.errors ? JSON.stringify(err.response.data.errors) : 'Failed to save. Please try again.')
    Swal.fire('Error', msg, 'error')
  } finally {
    loading.value = false
  }
}


/* Watch for scheduleId or todayDate change to re-fetch existing skips.
   Also, if parent provided skipId explicitly, load by id (backward compat).
*/
watch(() => props.scheduleId, (v) => {
  if (v) fetchExistingSkips()
})
watch(() => props.todayDate, (v) => {
  if (v) fetchExistingSkips()
})
watch(() => props.skipId, (v) => {
  if (v) loadSkipById()
})

onMounted(() => {

 
  // set CSRF header if present
  const meta = document.head.querySelector('meta[name="csrf-token"]')
  if (meta) axios.defaults.headers.common['X-CSRF-TOKEN'] = meta.content

  // prefer skipId load, otherwise try fetch by scheduleId+todayDate if scheduleId given

    fetchExistingSkips()
  
})
</script>

<template>
  <div class="p-4">
    <div v-if="loading" class="text-sm text-slate-500 mb-2">Loading…</div>

    <label class="block text-sm font-medium text-slate-700 mb-2">Select Shifts to Skip</label>
    <div class="space-y-2 max-h-40 overflow-y-auto border rounded-lg p-3 bg-white">
      <div v-if="props.shifts.length === 0" class="text-sm text-slate-500">No shifts available.</div>

      <div v-for="(s, i) in props.shifts" :key="s.id ?? i" class="flex items-start gap-3">
        <input
          type="checkbox"
          :value="s.id"
          v-model="skipSelected"
          class="mt-1 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
          :id="`skip-${s.id ?? i}`"
        />
        <label :for="`skip-${s.id ?? i}`" class="text-sm text-slate-800">
          <div class="font-medium">Shift {{ i + 1 }}</div>
          <div class="text-xs text-slate-500">
            {{ s.from || s.from_time || '—' }} – {{ s.to || s.to_time || '—' }}
          </div>
        </label>
      </div>
    </div>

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

    <div v-if="reason === 'other'" class="mt-3">
      <label class="block text-sm font-medium text-slate-700">Enter Reason</label>
      <input
        type="text"
        v-model="otherReason"
        placeholder="Enter your reason"
        class="mt-1 w-full rounded-lg border-slate-300 focus:ring-indigo-500 focus:border-indigo-500"
      />
    </div>

    <p v-if="!isValid" class="text-xs text-rose-600 mt-3">
      Please select at least one shift and a reason. If you choose "Other", provide the reason text.
    </p>

    <div class="flex justify-end gap-3 mt-6">
      <button @click="$emit('close')"
              class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">
        Close
      </button>

      <button
        :class="[
          'rounded-lg px-5 py-2 text-sm font-semibold text-white shadow',
          isValid && !loading ? 'bg-gradient-to-r from-sky-500 to-indigo-500 hover:opacity-95' : 'bg-slate-300 opacity-60 cursor-not-allowed'
        ]"
        :disabled="!isValid || loading"
        @click="save"
      >
        {{ isEdit ? 'Update' : 'Save' }}
      </button>
    </div>
  </div>
</template>
