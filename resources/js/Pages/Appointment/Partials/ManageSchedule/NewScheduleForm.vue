<template>
  <div class="space-y-4">
    <!-- Header with skip explanation + refresh indicator -->
    <div class="flex items-center justify-between">
      <div class="text-sm text-slate-600">
        Set a new start/end time for each shift for today, or temporarily mark a shift as unavailable (Skip).
        Original shifts are listed below — use <span class="font-medium">Change</span> to override times,
        <span class="font-medium">Skip</span> to mark a shift unavailable for today (you'll be asked for a reason),
        or <span class="font-medium">Add more</span> to create ad-hoc slots.
      </div>

      <!-- Refreshing indicator -->
      <div class="flex items-center gap-2 text-xs text-slate-500" v-if="isFetching">
        <span class="spinner" aria-hidden="true"></span>
        <span>Refreshing…</span>
      </div>
    </div>

    <!-- NEW Today schedule: saved ad-hoc rows (read-only by default) -->
    <transition-group name="list" tag="div" class="space-y-3">
      <div v-if="savedAdHocs.length" key="new-today-block" class="border rounded bg-white p-3">
        <div class="text-sm font-medium mb-2">New Today schedule</div>

        <div v-for="(a, idx) in savedAdHocs" :key="`adhoc-${a.id}`" class="border rounded p-3 mb-3 bg-white">
          <div v-if="!adHocEditing[a.id]?.open" class="flex justify-between items-center">
            <div>
              <div class="font-medium">Ad-hoc {{ idx + 1 }}</div>
              <div class="text-xs text-slate-500">
                {{ formatAMPM(a.from_time) }} — {{ formatAMPM(a.to_time) }}
              </div>
            </div>

            <div class="flex gap-2">
              <button @click="startEditAdHoc(a)" class="px-3 py-1 text-sm border rounded bg-white hover:bg-slate-50">Change</button>
              <button @click="deleteSavedAdHoc(a)" class="px-3 py-1 text-sm bg-rose-50 text-rose-600 border rounded hover:bg-rose-100">Delete</button>
            </div>
          </div>

          <div v-else class="mt-3 grid grid-cols-3 gap-3 items-end">
            <div>
              <label class="block text-xs text-slate-600">New Start Time</label>
              <FlatPickr v-model="adHocEditing[a.id].from_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
            </div>

            <div>
              <label class="block text-xs text-slate-600">New End Time</label>
              <FlatPickr v-model="adHocEditing[a.id].to_time" :config="timeOptions" class="w-full px-3 py-2 rounded border"/>
            </div>

            <div class="flex gap-2">
              <button @click="updateSavedAdHoc(a)" :disabled="adHocEditing[a.id].saving" class="px-3 py-1 bg-emerald-600 text-white rounded text-sm">
                {{ adHocEditing[a.id].saving ? 'Updating...' : 'Update' }}
              </button>
              <button @click="cancelEditAdHoc(a)" class="px-3 py-1 bg-slate-100 border rounded text-sm">Cancel</button>
              <button @click="deleteSavedAdHoc(a)" class="px-3 py-1 bg-rose-50 text-rose-600 border rounded text-sm">Delete</button>
            </div>
          </div>
        </div>
      </div>
    </transition-group>

    <!-- NEW rows created by Add more (unsaved) -->
    <transition-group name="list" tag="div" class="space-y-3">
      <div v-for="(r, i) in newRows" :key="r.localId" :data-localid="r.localId" class="border rounded p-3 bg-white">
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
    </transition-group>

    <!-- EXISTING shifts list + inline editors -->
    <div class="space-y-3">
      <div v-if="!localShifts.length" class="text-sm text-slate-500 p-3 border rounded">
        No existing shifts.
      </div>

      <div v-for="(s, i) in localShifts" :key="`local-${s.id}`" class="border rounded p-3 bg-white">
        <div v-if="!editing[s.id]?.open && !skipEditing[s.id]?.open" class="flex justify-between items-center">
          <div>
            <div class="font-medium">Shift {{ i + 1 }}</div>
            <div class="text-xs text-slate-500">
              <div>Original: {{ formatAMPM(s.from_time || s.from) }} — {{ formatAMPM(s.to_time || s.to) }}</div>

              <div v-if="s.mode === 'override'" class="text-xs text-indigo-600">
                Current override: {{ formatAMPM(s.override_from) }} — {{ formatAMPM(s.override_to) }}
              </div>

              <div v-else-if="s.mode === 'skip'" class="text-xs text-rose-600 font-medium">
                Skipped for today
              </div>

              <div v-else class="text-xs text-slate-400">
                Current override: --:-- — --:--
              </div>
            </div>
          </div>

          <div class="flex gap-2">
            <template v-if="s.mode !== 'skip'">
              <button @click="openEditor(s)" class="px-3 py-1 text-sm border rounded bg-white hover:bg-slate-50">Change</button>
              <button @click="deleteShift(s)" class="px-3 py-1 text-sm bg-rose-50 text-rose-600 border rounded hover:bg-rose-100">Delete</button>
              <button @click="startSkip(s)" class="px-3 py-1 text-sm border rounded bg-white hover:bg-slate-50">Skip</button>
            </template>
            <template v-else>
              <span class="px-3 py-1 text-sm text-rose-600 border rounded bg-rose-50">Skipped</span>
              <button v-if="s.today_schedule_id" @click="undoSkip(s)" class="px-3 py-1 text-sm border rounded bg-white hover:bg-slate-50">Undo</button>
            </template>
          </div>
        </div>

        <!-- Skip inline editor -->
        <div v-if="skipEditing[s.id]?.open" class="mt-3 border-t pt-3">
          <div class="grid grid-cols-3 gap-3 items-end">
            <div class="col-span-2">
              <label class="block text-xs text-slate-600">Reason</label>
              <select v-model="skipEditing[s.id].reason" class="w-full px-3 py-2 rounded border text-sm">
                <option value="">Select a reason</option>
                <option v-for="r in skipReasons" :key="r" :value="r">{{ r }}</option>
              </select>
              <div v-if="skipEditing[s.id].reason === 'Other'" class="mt-2">
                <label class="block text-xs text-slate-600">Please provide reason</label>
                <input v-model="skipEditing[s.id].otherText" type="text" class="w-full px-3 py-2 rounded border text-sm" />
              </div>
              <div v-if="skipEditing[s.id].error" class="text-rose-600 text-xs mt-1">{{ skipEditing[s.id].error }}</div>
            </div>

            <div class="flex gap-2 items-center">
              <button @click="saveSkip(s)" :disabled="skipEditing[s.id].saving" class="px-3 py-1 bg-rose-600 text-white rounded text-sm">
                {{ skipEditing[s.id].saving ? 'Saving...' : 'Skip for today' }}
              </button>
              <button @click="cancelSkip(s)" class="px-3 py-1 bg-slate-100 border rounded text-sm">Cancel</button>
            </div>
          </div>
        </div>

        <!-- edit mode -->
        <div v-else-if="editing[s.id]?.open" class="mt-3 grid grid-cols-3 gap-3 items-end">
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
      <button type="button" @click="addNewRow" class="px-3 py-1 bg-sky-600 text-white rounded text-sm">Add more</button>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, watch, onMounted, nextTick } from 'vue'
import axios from 'axios'
import Swal from 'sweetalert2'
import FlatPickr from 'vue-flatpickr-component'
import 'flatpickr/dist/themes/airbnb.css'
import 'flatpickr/dist/flatpickr.css'

const props = defineProps({
  shifts: { type: Array, default: () => [] },
  userId: { type: [Number, String], default: null },
  date: { type: String, default: null },
})
const emit = defineEmits(['close', 'refreshed'])

const timeOptions = { enableTime: true, noCalendar: true, dateFormat: 'h:i K', time_24hr: false }

const localShifts = ref([])
const editing = reactive({})
const newRows = ref([])
const savedAdHocs = ref([])
const adHocEditing = reactive({})
const skipEditing = reactive({})
let newCounter = 1

const skipReasons = ['Doctor unavailable', 'Emergency', 'Public holiday', 'Other']

/* fetching state for UI */
const isFetching = ref(false)

/* ---------- helpers (time parsing / formatting) ---------- */
function parseAMPMToMinutes(str){
  if(!str) return null
  const s = String(str).trim()
  const m = s.match(/(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?/i)
  if(m && m[3]) {
    let hh = parseInt(m[1],10)
    const mm = parseInt(m[2],10)
    const ap = m[3].toUpperCase()
    if(ap === 'PM' && hh < 12) hh += 12
    if(ap === 'AM' && hh === 12) hh = 0
    return hh*60 + mm
  }
  const parts = s.split(':').map(n => parseInt(n,10))
  if(parts.length >= 2 && !Number.isNaN(parts[0]) && !Number.isNaN(parts[1])) return parts[0]*60 + parts[1]
  return null
}
function to24HourHHMM(str){
  if(!str) return null
  const s = String(str).trim()
  const m = s.match(/(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?/i)
  if(!m) return s
  let hh = parseInt(m[1],10)
  const mm = parseInt(m[2],10)
  const ap = m[3]
  if(ap){
    const apu = ap.toUpperCase()
    if(apu === 'PM' && hh < 12) hh += 12
    if(apu === 'AM' && hh === 12) hh = 0
  }
  return `${String(hh).padStart(2,'0')}:${String(mm).padStart(2,'0')}`
}
function formatAMPM(timeStr){
  if(!timeStr) return '--:--'
  const s = String(timeStr).trim()
  if(/\b(?:AM|PM)\b/i.test(s)) return s.replace(/\s+/, ' ')
  const parts = s.split(':').map(n=>parseInt(n,10))
  if(parts.length < 2 || Number.isNaN(parts[0]) || Number.isNaN(parts[1])) return s
  const hh = parts[0], mm = parts[1]
  const suffix = hh >= 12 ? 'PM' : 'AM'
  const hour12 = ((hh+11)%12)+1
  return `${hour12}:${String(mm).padStart(2,'0')} ${suffix}`
}

/* ---------- fetch control (debounce + cancel + cache) ---------- */
let _fetchTimer = null
let _inflightCancel = null
let _lastFetchKey = null
let _lastFetchAt = 0
const CACHE_TTL = 5000 // milliseconds (5s)
const DEFAULT_DEBOUNCE_MS = 200

function _makeFetchKey(userId, date){ return `${userId ?? 'anon'}::${date ?? 'null'}` }

/* fetchTodayMeta - debounced, cancellable, cached */
async function fetchTodayMeta({ force = false, debounceMs = DEFAULT_DEBOUNCE_MS } = {}) {
  const key = _makeFetchKey(props.userId, props.date)
  const now = Date.now()
  if (!force && _lastFetchKey === key && (now - _lastFetchAt) < CACHE_TTL) {
    return
  }

  if (_fetchTimer) clearTimeout(_fetchTimer)
  _fetchTimer = setTimeout(async () => {
    _fetchTimer = null

    // cancel previous
    if (_inflightCancel) {
      try { _inflightCancel.cancel('Cancelled by new fetch') } catch(e) {}
      _inflightCancel = null
    }

    const CancelToken = axios.CancelToken
    const cancelSource = CancelToken.source()
    _inflightCancel = cancelSource

    isFetching.value = true
    try {
      const q = new URLSearchParams()
      if (props.userId) q.append('user_id', props.userId)
      if (props.date) q.append('date', props.date)
      const url = `/today-schedules/meta` + (q.toString() ? `?${q.toString()}` : '')

      const res = await axios.get(url, { cancelToken: cancelSource.token, timeout: 10000 })

      _lastFetchKey = key
      _lastFetchAt = Date.now()
      _inflightCancel = null

      const rows = Array.isArray(res.data.today_schedules) ? res.data.today_schedules : []

      const serverOverrides = rows.filter(r => r.schedule_id !== null && (r.mode === 'override' || !r.mode))
      const serverSkips     = rows.filter(r => r.schedule_id !== null && r.mode === 'skip')
      const serverAdHocs    = rows.filter(r => r.schedule_id === null)

      const ovMap = new Map(serverOverrides.map(o => [String(o.schedule_id), o]))
      const skipMap = new Map(serverSkips.map(s => [String(s.schedule_id), s]))

      localShifts.value = (props.shifts || []).map((orig, idx) => {
        const ov = ovMap.get(String(orig.id)) || null
        const sk = skipMap.get(String(orig.id)) || null
        return {
          ...orig,
          shiftIndex: idx + 1,
          today_schedule_id: ov ? ov.id : (sk ? sk.id : null),
          override_from: ov ? ov.from_time : null,
          override_to: ov ? ov.to_time : null,
          mode: sk ? 'skip' : (ov ? (ov.mode ?? 'override') : null),
          skip_id: sk ? sk.id : null,
          skip_reason: sk ? sk.reason : null,
        }
      })

      for (const s of localShifts.value) {
        editing[s.id] = editing[s.id] ?? {
          open: false,
          from_time: s.override_from ?? s.from_time ?? s.from ?? '',
          to_time:   s.override_to ?? s.to_time ?? s.to ?? '',
          saving: false
        }
        if (s.mode === 'skip' && editing[s.id]) editing[s.id].open = false
        skipEditing[s.id] = skipEditing[s.id] ?? { open:false, reason:'', otherText:'', saving:false, error:null }
      }

      savedAdHocs.value = serverAdHocs.map(a => ({ id: a.id, from_time: a.from_time, to_time: a.to_time, note: a.note ?? '', mode: a.mode ?? 'ad_hoc' }))
      for (const a of savedAdHocs.value) {
        adHocEditing[a.id] = adHocEditing[a.id] ?? { open:false, from_time: formatAMPM(a.from_time), to_time: formatAMPM(a.to_time), saving:false }
      }

      const unsavedLocal = newRows.value.filter(r => !r.savedId)
      newRows.value = unsavedLocal

      emit('refreshed', { localShifts: localShifts.value, savedAdHocs: [...savedAdHocs.value], adHocs: [...newRows.value] })
    } catch (err) {
      _inflightCancel = null
      if (axios.isCancel && axios.isCancel(err)) {
        // cancelled; ignore
      } else {
        console.error('fetchTodayMeta error', err)
      }
    } finally {
      isFetching.value = false
    }
  }, debounceMs)
}

/* ---------- ad-hoc: save new (unsaved) ---------- */
async function saveNewRow(r){
  const fmin = parseAMPMToMinutes(r.from_time)
  const tmin = parseAMPMToMinutes(r.to_time)
  if(fmin===null || tmin===null) return Swal.fire('Invalid','Please select valid times.','warning')
  if(fmin>=tmin) return Swal.fire('Invalid','Start must be before end.','warning')

  r.saving = true
  try{
    await axios.post('/today-schedules', {
      user_id: props.userId || undefined,
      schedule_id: null,
      today_date: props.date || undefined,
      from_time: to24HourHHMM(r.from_time),
      to_time: to24HourHHMM(r.to_time),
      mode: 'ad_hoc',
      note: r.note ?? null
    })
    await fetchTodayMeta({ force: true })
    await Swal.fire('Created','Ad-hoc created','success')
  }catch(err){
    console.error(err)
    await Swal.fire('Error', err?.response?.data?.message ?? 'Failed to create','error')
  }finally{
    r.saving = false
  }
}

/* ---------- saved ad-hoc edit lifecycle ---------- */
function startEditAdHoc(a){
  adHocEditing[a.id] = adHocEditing[a.id] ?? { open:false, from_time: formatAMPM(a.from_time), to_time: formatAMPM(a.to_time), saving:false }
  adHocEditing[a.id].open = true
}
function cancelEditAdHoc(a){
  if(!adHocEditing[a.id]) return
  adHocEditing[a.id].from_time = formatAMPM(a.from_time)
  adHocEditing[a.id].to_time = formatAMPM(a.to_time)
  adHocEditing[a.id].open = false
}
async function updateSavedAdHoc(a){
  const ed = adHocEditing[a.id]
  if(!ed) return
  const fmin = parseAMPMToMinutes(ed.from_time)
  const tmin = parseAMPMToMinutes(ed.to_time)
  if(fmin===null || tmin===null) return Swal.fire('Invalid','Please select valid times.','warning')
  if(fmin>=tmin) return Swal.fire('Invalid','Start must be before end.','warning')

  ed.saving = true
  try{
    await axios.put(`/today-schedules/${a.id}`, {
      user_id: props.userId || undefined,
      schedule_id: null,
      today_date: props.date || undefined,
      from_time: to24HourHHMM(ed.from_time),
      to_time: to24HourHHMM(ed.to_time),
      mode: 'ad_hoc',
      note: a.note ?? null
    })
    await fetchTodayMeta({ force: true })
    await Swal.fire('Updated','Ad-hoc updated','success')
  }catch(err){
    console.error(err)
    await Swal.fire('Error', err?.response?.data?.message ?? 'Failed to update','error')
  }finally{
    if(adHocEditing[a.id]) adHocEditing[a.id].saving = false
  }
}
async function deleteSavedAdHoc(a){
  const res = await Swal.fire({ title:'Delete ad-hoc?', text:'This will remove the ad-hoc schedule.', icon:'warning', showCancelButton:true, confirmButtonText:'Delete' })
  if(!res.isConfirmed) return
  try{ await axios.delete(`/today-schedules/${a.id}`); await fetchTodayMeta({ force: true }); await Swal.fire('Deleted','Ad-hoc removed','success') }catch(err){ console.error(err); await Swal.fire('Error','Failed to delete ad-hoc','error') }
}

/* ---------- local unsaved rows helpers ---------- */
function addNewRow(){
  const item = { localId:`new-${newCounter++}`, from_time:'', to_time:'', saving:false }
  newRows.value.push(item)
  nextTick(()=> {
    const el = document.querySelector(`[data-localid="${item.localId}"]`)
    if(el){ el.scrollIntoView({behavior:'smooth', block:'center'}); const flat = el.querySelector('.flatpickr-input'); if(flat) flat.focus() }
  })
}
function removeNewRow(i){ newRows.value.splice(i,1) }
function cancelNewRow(i){ removeNewRow(i) }

/* ---------- overrides (existing shift edits) ---------- */
function openEditor(s){
  if(s.mode === 'skip') return
  editing[s.id] = editing[s.id] || { open:false, from_time:'', to_time:'', saving:false }
  editing[s.id].from_time = s.override_from ?? s.from_time ?? s.from ?? ''
  editing[s.id].to_time   = s.override_to ?? s.to_time ?? s.to ?? ''
  editing[s.id].open = true
}
function cancelEdit(s){ if(editing[s.id]) editing[s.id].open = false }
async function saveShift(s){
  const ed = editing[s.id]
  const fmin = parseAMPMToMinutes(ed.from_time)
  const tmin = parseAMPMToMinutes(ed.to_time)
  if(fmin===null||tmin===null) return Swal.fire('Invalid','Please enter valid times.','warning')
  if(fmin>=tmin) return Swal.fire('Invalid','Start must be before end.','warning')
  ed.saving = true
  try{
    const payload = { user_id: props.userId || undefined, schedule_id: s.id, today_date: props.date || undefined, from_time: to24HourHHMM(ed.from_time), to_time: to24HourHHMM(ed.to_time), mode:'override' }
    if(s.today_schedule_id) await axios.put(`/today-schedules/${s.today_schedule_id}`, payload)
    else await axios.post('/today-schedules', payload)
    await fetchTodayMeta({ force: true })
    await Swal.fire('Saved','Shift updated','success')
  }catch(err){ console.error(err); await Swal.fire('Error','Failed to save','error') } finally { ed.saving=false; ed.open=false }
}
async function deleteShift(s){
  if(!s.today_schedule_id) return Swal.fire('Nothing to delete','No override exists for this shift.','info')
  const res = await Swal.fire({ title:'Delete override?', text:'This will remove the override for today.', icon:'warning', showCancelButton:true, confirmButtonText:'Delete' })
  if(!res.isConfirmed) return
  try{ await axios.delete(`/today-schedules/${s.today_schedule_id}`); await fetchTodayMeta({ force: true }); await Swal.fire('Deleted','Override removed','success') }catch(err){ console.error(err); await Swal.fire('Error','Failed to delete','error') }
}

/* ---------- skips: open/cancel/save ---------- */
function startSkip(s){
  skipEditing[s.id] = skipEditing[s.id] ?? { open:false, reason:'', otherText:'', saving:false, error:null }
  skipEditing[s.id].open = true
  skipEditing[s.id].error = null
}
function cancelSkip(s){ if(skipEditing[s.id]){ skipEditing[s.id].open = false; skipEditing[s.id].reason=''; skipEditing[s.id].otherText=''; skipEditing[s.id].error=null } }
async function saveSkip(s){
  const se = skipEditing[s.id]
  if(!se) return
  se.error = null
  if(!se.reason) { se.error = 'Please select a reason.'; return }
  const reasonText = se.reason === 'Other' ? (se.otherText || '').trim() : se.reason
  if(!reasonText) { se.error = 'Please provide the reason text for \"Other\".'; return }

  se.saving = true
  try{
    await axios.post('/today-schedules', {
      user_id: props.userId || undefined,
      schedule_id: s.id,
      mode: 'skip',
      reason: se.reason,
      other_reason: se.reason === 'Other' ? se.otherText : null,
      today_date: props.date || undefined
    })
    await fetchTodayMeta({ force: true })
    await Swal.fire('Skipped','Shift marked skipped for today','success')
  }catch(err){
    console.error('saveSkip error', err)
    await Swal.fire('Error', err?.response?.data?.message ?? 'Failed to skip','error')
  }finally{
    se.saving = false
    se.open = false
  }
}

/* ---------- skips undo ---------- */
async function undoSkip(s){
  if(!s.today_schedule_id) return
  const res = await Swal.fire({ title:'Undo skip?', text:'This will make the shift available again today.', icon:'question', showCancelButton:true, confirmButtonText:'Undo' })
  if(!res.isConfirmed) return
  try{ await axios.delete(`/today-schedules/${s.today_schedule_id}`); await fetchTodayMeta({ force: true }); await Swal.fire('Restored','Skip removed','success') }catch(err){ console.error(err); await Swal.fire('Error','Failed to undo skip','error') }
}

/* ---------- lifecycle watchers ---------- */
// watch only meaningful inputs to avoid repeated fetches
watch([() => props.userId, () => props.date], () => {
  fetchTodayMeta({ force: true })
}, { immediate: true })

onMounted(() => {
  // initial fetch covered by watcher
})
</script>

<style scoped>
.list-enter-from,
.list-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}
.list-enter-active,
.list-leave-active {
  transition: all 220ms ease;
}

/* small spinner */
.spinner {
  display:inline-block;
  width:14px;
  height:14px;
  border-radius:50%;
  border:2px solid rgba(0,0,0,0.08);
  border-top-color: rgba(0,0,0,0.4);
  animation: spin 800ms linear infinite;
}
@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
