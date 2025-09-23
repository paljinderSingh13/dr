<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, onUnmounted } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import PatientDetailsForm from './Partials/PatientDetailsForm.vue'
import ManageSchedulePopup from "./Partials/ManageSchedulePopup.vue";
import axios from 'axios'
import echo from '../../echo'

// SweetAlert helpers
import { successAlert, errorAlert, confirmAlert, warningAlert } from "@/Plugins/alert.js";


const popupRef = ref(null);
const openSchedulePopup = () => popup.value.open();

// const selectedShiftIndex = ref(0) 

const popup = ref(null);

const page = usePage()


// Use authenticated user if available (falls back to `1` as before)
const doctorId = page.props.auth?.user?.id ?? 1

const predefinedReasons = [
  'Doctor is running late due to unavoidable traffic delay.',
  'Doctor is attending to an emergency case at the hospital.',
  'Doctor is delayed due to a scheduled hospital meeting.',
  'Doctor is unavailable temporarily due to technical or administrative issues.',
  'Doctor is stepping out briefly for an urgent personal matter.',
  'Other'
]

let chan
const loadingId = ref(null)

const statusClass = (status) => {
  const s = normalizeStatus(status)
  if (s.includes('completed')) return 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200'
  if (s.includes('inprogress') || s.includes('ongoing') || s.includes('started')) return 'bg-indigo-100 text-indigo-700 ring-1 ring-indigo-200'
  if (s.includes('cancel')) return 'bg-rose-100 text-rose-700 ring-1 ring-rose-200'
  return 'bg-amber-100 text-amber-700 ring-1 ring-amber-200'
}

const showPatientModal = ref(false)
const selectedAppointmentId = ref(null)

function openPatientModal(id) {
  selectedAppointmentId.value = id
  showPatientModal.value = true
}

const props = defineProps({
  shifts: Array,
  appointments: Array,
})

// a reactive "now" so the computed list updates as time passes
const now = ref(new Date())

// update clock every 30 seconds (adjust interval as you like)
let ticker = null
onMounted(() => {
  ticker = setInterval(() => { now.value = new Date() }, 30 * 1000)
})
onUnmounted(() => {
  if (ticker) clearInterval(ticker)
})

// helper: convert "HH:MM:SS" or "HH:MM" string to a Date object for today (local time)
function timeStringToTodayDate(timeStr) {
  if (!timeStr) return null
  const parts = timeStr.split(':').map(p => parseInt(p, 10))
  const d = new Date()
  d.setHours(parts[0] || 0, parts[1] || 0, parts[2] || 0, 0)
  return d
}

// computed: keep only shifts whose to_time is in the future (not passed yet)
const activeShifts = computed(() => {
  const nowDate = now.value
  return (props.shifts || []).filter(s => {
    // try several field names for robustness: to_time, to, toTime etc.
    const toTimeStr = s.to_time ?? s.to ?? s.toTime ?? null
    if (!toTimeStr) return true // if no to_time provided, keep by default

    const toDate = timeStringToTodayDate(toTimeStr)
    // remove shift if now is strictly after to_time
    return nowDate <= toDate
  })
})

const appointments = ref([...props.appointments])

// SHIFT selection
const selectedShiftIndex = ref(0)
const selectedShift = computed(() => {
  return props.shifts[selectedShiftIndex.value] || null
})

// NEW APPOINTMENT modal state (unchanged)
const showModal = ref(false)
const openModal = () => {
  showModal.value = true
  newAppointment.value.schedule_id = selectedShift.value?.id || null
  newAppointment.value.appointment_time = selectedShift.value?.from_time || ''
}
const closeModal = () => { showModal.value = false }

const form = useForm({
  patient_name: '',
  mobile: '',
  appointment_time: props.shifts[0]?.from_time || '',
  schedule_id: props.shifts[0]?.id || '',
})

const submit = () => {
  form.post(route('appointments.store'), {
    onSuccess: (page) => {
      const idx = props.shifts.findIndex(s => s.id === form.schedule_id)
      if (idx !== -1) {
        selectedShiftIndex.value = idx
        form.appointment_time = props.shifts[idx]?.from_time || ''
      }
      closeModal()
      form.reset()
      fetchAppointments().catch(() => {})
    },
    onError: (errors) => {
      const msg = errors?.message || 'Failed to book appointment.'
      errorAlert(msg)
    },
  })
}

const onMobileInput = (event) => {
  const cleaned = event.target.value.replace(/[^0-9]/g, '').slice(0, 10)
  form.mobile = cleaned
}

const filteredAppointments = computed(() => {
  if (!selectedShift.value) return []
  return appointments.value.filter((a) => a.schedule_id === selectedShift.value.id)
})



const refreshReceipt = () => location.reload()

const fetchAppointments = async () => {
  try {
    const { data } = await axios.get(`/fetch_appointment`)
    appointments.value = data
  } catch (e) {
    errorAlert('Failed to fetch appointments.')
    console.error(e)
  }
}

// --- beep helper ---
function playBeep({ frequency = 880, duration = 150, type = 'sine', volume = 0.15 } = {}) {
  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return;
    const ctx = new AudioCtx();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = type;
    osc.frequency.value = frequency;
    gain.gain.value = volume;
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start();
    setTimeout(() => {
      osc.stop();
      setTimeout(() => { if (ctx && typeof ctx.close === 'function') ctx.close() }, 50)
    }, duration)
  } catch (e) {
    console.warn('playBeep error', e);
  }
}

onMounted(() => {
    timer = setInterval(() => {
    now.value = new Date()
  }, 1000) // 
  try {
    chan = echo.channel(`doctor.${doctorId}`)
      .subscribed(() => console.log('[Echo] subscribed OK'))
      .listen('.appointment.created', (payload) => {
        fetchAppointments().catch(() => {})
      })
      .listen('.appointment.status.updated', (payload) => {
        if(payload?.status == "completed"){
          playBeep({ frequency: 700, duration: 200, volume: 0.18, type: 'square' });
        }
        fetchAppointments().catch(() => {})
      })
  } catch (e) {
    console.error('Echo init error', e)
  }
})

const normalizeStatus = (s) => {
  if (!s) return ''
  return String(s).trim().toLowerCase()
}

// Cancel appointment
const cancelAppointment = async (id) => {
  const result = await confirmAlert('Are you sure you want to cancel this appointment?', 'Yes, cancel it')
  if (!result.isConfirmed) return

  try {
    loadingId.value = id
    const res = await axios.post(`/appointments/${id}/cancel`)
    const appt = appointments.value.find(a => a.id === id)
    if (appt) {
      appt.status = res.data?.status ?? 'cancelled'
    } else {
      await fetchAppointments()
    }
    successAlert('Appointment cancelled.')
  } catch (e) {
    console.error(e)
    const msg = e.response?.data?.error ?? 'Failed to cancel appointment.'
    errorAlert(msg)
  } finally {
    loadingId.value = null
  }
}

function onShiftSelect(event) {
  const shiftId = parseInt(event.target.value, 10)
  const idx = props.shifts.findIndex(s => s.id === shiftId)
  if (idx !== -1) {
    selectedShiftIndex.value = idx
    form.appointment_time = props.shifts[idx]?.from_time || ''
  }
}

/* ===========================
   PRE-START DELAY UI + LOGIC
   =========================== */

const showPreStartModal = ref(false)
const delayForm = ref({
  schedule_id: selectedShift.value?.id || null,
  delay_minutes: 15,
  reason: '',
  effective_at: null, // optional override; default will be shift.from_time today
})
const applyingDelay = ref(false)
const preview = ref([]) // preview list of { appointment, old_time, new_time }

watch(selectedShiftIndex, (v) => {
  // keep delayForm in sync with selected shift
  delayForm.value.schedule_id = selectedShift.value?.id || null
})

// small helper: parse appointment time into Date
function parseAppointmentTime(item) {
  // try to parse common fields
  // prefer ISO-like appointment_time, otherwise try formatted_time + today
  if (item.appointment_time) {
    const d = new Date(item.appointment_time)
    if (!isNaN(d)) return d
  }
  // fallback: if formatted_time exists like "6:20 PM", combine with today
  if (item.formatted_time) {
    try {
      const today = new Date()
      const parts = item.formatted_time.trim()
      // Use Date.parse with constructed string
      const candidate = new Date(`${today.toDateString()} ${parts}`)
      if (!isNaN(candidate)) return candidate
    } catch (e) {}
  }
  // final fallback: use current time
  return new Date()
}

function addMinutesToDate(date, minutes) {
  return new Date(date.getTime() + minutes * 60000)
}

function formattedTimeFromDate(d) {
  // produce e.g. "6:20 PM"
  return d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })
}

// Build preview: which appointments will move and to when
function buildPreStartPreview() {
  preview.value = []
  if (!selectedShift.value) return

  const minutes = parseInt(delayForm.value.delay_minutes, 10) || 0
  if (minutes <= 0) {
    preview.value = []
    return
  }

  // For pre-start: move all appointments for this schedule on the selected day
  const affected = appointments.value
    .filter(a => a.schedule_id === selectedShift.value.id)
    .sort((a,b) => {
      // try numeric compare by appointment_time Date
      const da = parseAppointmentTime(a).getTime()
      const db = parseAppointmentTime(b).getTime()
      return da - db
    })

  preview.value = affected.map(a => {
    const oldD = parseAppointmentTime(a)
    const newD = addMinutesToDate(oldD, minutes)
    return {
      appointment: a,
      old_time: formattedTimeFromDate(oldD),
      new_time: formattedTimeFromDate(newD),
    }
  })
}

// Open modal
function openPreStartModal() {
  delayForm.value.schedule_id = selectedShift.value?.id || null
  delayForm.value.delay_minutes = 15
  delayForm.value.reason = ''
  delayForm.value.effective_at = null
  preview.value = []
  showPreStartModal.value = true
}

// Apply pre-start delay to backend
async function applyPreStartDelay() {
  // Basic validation
  const minutes = parseInt(delayForm.value.delay_minutes, 10)
  if (!selectedShift.value || !delayForm.value.schedule_id) {
    errorAlert('No shift selected.')
    return
  }
  if (!minutes || minutes <= 0) {
    errorAlert('Please enter a valid delay in minutes.')
    return
  }

  // Confirm with doctor
  const ok = await confirmAlert(
    `Apply ${minutes} minute(s) delay to Shift "${selectedShiftIndex.value + 1}"?`,
    'Yes, apply delay'
  )
  if (!ok.isConfirmed) return

  applyingDelay.value = true

  try {
    // Send request to server. Adjust URL/route name if your backend differs.
    const payload = {
      user_id: doctorId,
      type: 'pre_start',
      start_date: null,
      end_date: null,
      delay_minutes: minutes,
      effective_at: delayForm.value.effective_at || selectedShift.value.from_time,
      schedule_id: delayForm.value.schedule_id,
      reason: delayForm.value.reason,
    }

    const res = await axios.post('/doctor/delays/pre-start', payload)

    // server should apply and return number of moved appointments or updated appointments
    successAlert(res.data?.message || 'Delay applied.')
    // refresh appointments from server
    await fetchAppointments()
    showPreStartModal.value = false

  } catch (e) {
    console.error(e)
    const msg = e.response?.data?.error || e.response?.data?.message || 'Failed to apply delay.'
    errorAlert(msg)
  } finally {
    applyingDelay.value = false
  }
}

//const now = ref(new Date())

let timer = null



onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
})

// format helpers
const formattedDate = computed(() =>
  now.value.toLocaleDateString(undefined, {
    weekday: 'long',
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
)

const formattedTime = computed(() =>
  now.value.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' })
)
</script>



<template>
  <Head title="Appointment" />

  <AuthenticatedLayout>
   <template #header>
      <div class="relative w-full flex items-center">
        <!-- Left: Title -->
        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight">
          Manage Appointment
        </h2>

        <!-- Center: Date & Time -->
        <div class="absolute left-1/2 transform -translate-x-1/2 flex items-center gap-3 text-lg font-semibold">
          <!-- Calendar Icon -->
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-indigo-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
          </svg>
          <span class="text-indigo-600">{{ formattedDate }}</span>

          <!-- Clock Icon -->
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-pink-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
          <span class="text-pink-600">{{ formattedTime }}</span>
        </div>
      </div>
    </template>



    <div class="p-6 space-y-6">

      <!-- SHIFT TABS -->
      <div class="flex flex-wrap items-center gap-3">
        <button
          v-for="(shift, index) in props.shifts"
          :key="index"
          @click="selectedShiftIndex = index"
          :class="[
            'px-5 py-2.5 rounded-xl font-semibold shadow-md transition-all duration-200',
            selectedShiftIndex === index
              ? 'bg-gradient-to-r from-sky-500 via-indigo-500 to-fuchsia-500 text-white shadow-lg scale-105'
              : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'
          ]"
        >
          Shift {{ index + 1 }}: {{ shift.from }} – {{ shift.to }}
        </button>
        <!-- Refresh Button with Tooltip -->
        <div class="relative group inline-block">
            <button @click="refreshReceipt()" 
                class="p-2 rounded-full bg-blue-500 text-white hover:bg-blue-600 focus:outline-none focus:ring-2 focus:ring-blue-300 transition">
                <!-- Heroicon: Arrow Path (Refresh) -->
                <svg xmlns="http://www.w3.org/2000/svg" 
                    fill="none" 
                    viewBox="0 0 24 24" 
                    stroke-width="1.5" 
                    stroke="currentColor" 
                    class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" 
                          d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.992 0l3.54 3.54a9.953 9.953 0 0014.082 0 9.953 9.953 0 000-14.082 9.953 9.953 0 00-14.082 0l-3.54 3.54" />
                </svg>
            </button>

            <!-- Tooltip -->
            <span class="absolute -top-10 left-1/2 -translate-x-1/2 
                        px-2 py-1 text-xs text-white bg-gray-800 rounded 
                        opacity-0 group-hover:opacity-100 transition 
                        whitespace-nowrap">
                Refresh Receipt
            </span>
{{ shifts }} ------{{ activeShifts }}
        </div>

        <!-- Start Delay Button -->
        <button
          @click="openPreStartModal()"
          class="ml-2 inline-flex items-center gap-2 rounded-xl bg-yellow-400 px-4 py-2 font-semibold text-slate-900 shadow-sm hover:brightness-95 transition"
          title="Start Delay (pre-start)"
        >
          <!-- Clock icon -->
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3M21 12A9 9 0 1 1 3 12a9 9 0 0 1 18 0z"/>
          </svg>
          Start delay
        </button>

        <button  @click="openSchedulePopup" class="rounded-lg bg-indigo-500 px-4 py-2 text-white font-semibold">Manage Schedule</button>
         <ManageSchedulePopup
              ref="popup"
              :shifts="activeShifts"
              :appointments="appointments"
              :doctor-id="doctorId"
              :fetch-appointments="fetchAppointments"
              v-model:selectedShiftIndex="selectedShiftIndex"
  />

        <!-- Add Appointment -->
        <button
          @click="openModal"
          class="ml-auto flex items-center gap-2 rounded-xl bg-emerald-500 px-5 py-2.5 font-semibold text-white
                 shadow-md hover:bg-emerald-600 hover:shadow-lg active:translate-y-0.5 transition-all"
        >
          <svg class="h-5 w-5" viewBox="0 0 24 24" stroke="currentColor" fill="none">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M12 4v16m8-8H4"/>
          </svg>
          New Appointment
        </button>
    </div>

    


    






    


<template>
  <!-- Tabs wrapper with baseline -->
  <div class="relative w-full">
    <!-- baseline / bottom border -->
    <div class="border-b border-slate-200"></div>

    <!-- pills row (use absolute to overlap baseline visually) -->
    <div class="absolute left-4 right-4 -top-3">
      <div class="flex items-end gap-6">
        <button
          v-for="(shift, index) in props.shifts"
          :key="shift.id ?? index"
          @click="selectedShiftIndex = index"
          :aria-selected="selectedShiftIndex === index"
          class="relative flex items-center justify-center whitespace-nowrap px-6 py-2 rounded-t-xl border border-slate-100 bg-white shadow-sm hover:shadow-md transition"
          :class="selectedShiftIndex === index ? 'z-20' : 'z-10'"
        >
          <!-- Tab label -->
          <span :class="selectedShiftIndex === index ? 'text-transparent bg-clip-text bg-gradient-to-r from-sky-500 via-indigo-500 to-fuchsia-500 font-semibold' : 'text-slate-700 font-medium'">
            Shift {{ index + 1 }}: {{ shift.from }} – {{ shift.to }}
          </span>

          <!-- active underline inside pill -->
          <span
            v-if="selectedShiftIndex === index"
            class="absolute bottom-0 left-3 right-3 h-0.5 rounded-t bg-gradient-to-r from-sky-500 via-indigo-500 to-fuchsia-500"
          ></span>
        </button>

        <!-- optional extra controls appear as flat text to the right -->
        <div class="ml-4 flex items-center gap-4">
          <button @click="refreshReceipt()" class="text-slate-600 hover:text-slate-800 text-sm font-medium">Refresh</button>
          <button @click="openPreStartModal()" class="text-slate-600 hover:text-slate-800 text-sm font-medium">Start delay</button>
          <button @click="openModal" class="text-slate-600 hover:text-slate-800 text-sm font-medium">New Appointment</button>
        </div>
      </div>
    </div>
  </div>
</template>

      <!-- APPOINTMENTS TABLE -->
      <div v-if="selectedShift" class="rounded-2xl bg-white/90 backdrop-blur shadow-xl ring-1 ring-slate-200 p-6">
        <div class="flex">
          <h3 class="text-lg font-bold text-slate-800 mb-4 flex items-center gap-2">
            <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
            Appointments for Shift {{ selectedShiftIndex + 1 }}
          </h3>

     <!-- Delay banner (separate row, modern style) -->
        <transition name="fade">
          <div v-if="selectedShift.delay_msg"
              class="mb-4 px-4 py-3 rounded-lg bg-gradient-to-r from-yellow-50 border border-yellow-200 shadow-sm
                      flex  gap-4 text-sm text-yellow-800 items-center ml-4 to-yellow-200">
            <!-- Decorative left icon -->
            <div class="flex-shrink-0 mt-0.5">
              <div class="h-9 w-9 flex items-center justify-center rounded-full bg-yellow-200/60 ring-1 ring-yellow-300">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-yellow-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
              </div>
            </div>

            <!-- Message content -->
            <div class="flex-1">
              <div class="flex items-center justify-between gap-3">
                <div class="leading-tight">
                  <div class="font-medium text-slate-800">{{ selectedShift.delay_msg }}  <span v-if="selectedShift.delay_minutes" class="px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-700 text-xs font-semibold">
                        +{{ selectedShift.delay_minutes }} mins
                      </span></div>
                  <!-- optional short details line -->
                  <!-- <div class="text-xs text-slate-500 mt-1">
                    <span v-if="selectedShift.delay_minutes" class="inline-flex items-center gap-2">
                      <span class="px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-700 text-xs font-semibold">
                        +{{ selectedShift.delay_minutes }} mins
                      </span>
                    </span>
                    <span v-if="selectedShift.new_start_time" class="ml-2">New start: <strong class="text-slate-800">{{ selectedShift.new_start_time }}</strong></span>
                  </div> -->
                </div>

               
              </div>
            </div>
          </div>
        </transition>
    </div>
        
        <div v-if="filteredAppointments.length">
          <table class="min-w-full divide-y divide-slate-200 text-sm sm:text-base">
            <thead class="bg-gradient-to-r from-sky-100 via-indigo-100 to-fuchsia-100 text-slate-700">
              <tr>
                <th class="px-4 py-3 text-left font-semibold">#</th>
                <th class="px-4 py-3 text-left font-semibold">Patient</th>
                <th class="px-4 py-3 text-left font-semibold">Mobile</th>
                <th class="px-4 py-3 text-left font-semibold">Time</th>
                <th class="px-4 py-3 text-left font-semibold">Status</th>
                <th class="px-4 py-3 text-left font-semibold">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(item, i) in filteredAppointments" :key="item.id"
                  class="hover:bg-gradient-to-r hover:from-sky-50 hover:to-indigo-50 transition">
                <td class="px-4 py-3">{{ i + 1 }}</td>
                <td class="px-4 py-3 font-medium text-slate-900">{{ item.patient_name }}</td>
                <td class="px-4 py-3 text-slate-600">{{ item.mobile }}</td>
                <td class="px-4 py-3">{{ item.formatted_time }}</td>
                <td class="px-4 py-3">
                  <span :class="[
                    'px-3 py-1 rounded-full text-xs font-medium',
                    statusClass(item.status)
                  ]">
                    {{ item.status }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-3 w-full" >
                    <!-- Patient Details -->
                    <button
                      v-if="normalizeStatus(item.status) !== 'completed' && normalizeStatus(item.status) !== 'cancelled'"
                      @click="openPatientModal(item.id)"
                      class="flex-1 rounded-xl bg-gradient-to-r from-sky-500 to-indigo-500 px-4 py-2 text-white text-sm font-semibold shadow hover:from-sky-600 hover:to-indigo-600 text-center"
                    >
                      + Patient Details
                    </button>

                    <!-- Cancel -->
                    <button
                      v-if="normalizeStatus(item.status) !== 'completed' && normalizeStatus(item.status) !== 'cancelled'"
                      class="flex-1 inline-flex justify-center items-center gap-2 rounded-xl bg-rose-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 disabled:opacity-50 disabled:cursor-not-allowed"
                      :disabled="loadingId === item.id"
                      @click="cancelAppointment(item.id)"
                    >
                      <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                      </svg>
                      Cancel
                    </button>
                  </div>
                </td>


              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="text-center py-6 text-slate-500">
          No appointments found for this shift today.
        </div>
      </div>
    </div>

    <!-- Pre-start Delay Modal -->
<transition enter-active-class="duration-200 ease-out" enter-from-class="opacity-0 scale-95" enter-to-class="opacity-100 scale-100"
            leave-active-class="duration-150 ease-in" leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-95">
  <div v-if="showPreStartModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl p-6">
      <h3 class="text-xl font-bold text-slate-800 mb-3">Start Delay — Pre-start (Shift {{ selectedShiftIndex + 1 }})</h3>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
  <!-- Shift -->
  <div>
    <label class="block text-sm font-medium text-slate-700">Shift</label>
    <div class="mt-1 text-sm text-slate-800">
      {{ selectedShift ? (`Shift ${selectedShiftIndex + 1}: ` + 
        (selectedShift.from || selectedShift.from_time || '—') + ' – ' + 
        (selectedShift.to || selectedShift.to_time || '—')) : 'No shift selected' }}
    </div>
  </div>

  <!-- Delay -->
  <div>
    <label class="block text-sm font-medium text-slate-700">Delay (minutes)</label>
    <input type="number" v-model.number="delayForm.delay_minutes" min="1" step="1"
           class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
  </div>
</div>

<!-- Reason OUTSIDE grid = full width -->
<div class="mb-4">
  <label class="block text-sm font-medium text-slate-700">Reason</label>
  <select v-model="delayForm.reason"
          class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500">
    <option disabled value="">Select reason</option>
    <option v-for="r in predefinedReasons" :key="r" :value="r">{{ r }}</option>
  </select>

  <div v-if="delayForm.reason === 'Other'" class="mt-2">
    <input type="text" v-model="delayForm.custom_reason"
           placeholder="Please enter the reason"
           class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
  </div>
</div>


      

      <!-- Preview -->
      <div class="mb-4">
        <div class="flex items-center justify-between mb-2">
          <h4 class="text-sm font-semibold text-slate-700">Preview (appointments that will move)</h4>
          <button @click="buildPreStartPreview()" class="text-sm px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200">Preview</button>
        </div>

        <div v-if="preview.length" class="max-h-48 overflow-auto border rounded-lg p-2">
          <table class="w-full text-sm">
            <thead class="text-slate-500 text-xs">
              <tr><th class="text-left">#</th><th class="text-left">Patient</th><th class="text-left">Old</th><th class="text-left">New</th></tr>
            </thead>
            <tbody>
              <tr v-for="(p, i) in preview" :key="p.appointment.id" class="even:bg-slate-50">
                <td class="py-1">{{ i + 1 }}</td>
                <td class="py-1">{{ p.appointment.patient_name }}</td>
                <td class="py-1">{{ p.old_time }}</td>
                <td class="py-1 font-medium">{{ p.new_time }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-else class="text-xs text-slate-400">No preview generated yet. Click <b>Preview</b> to see the effect.</div>
      </div>

      <!-- Actions -->
      <div class="flex justify-end gap-3 pt-2">
        <button type="button" @click="showPreStartModal = false"
                class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">
          Close
        </button>
        <button type="button" @click="applyPreStartDelay"
                :disabled="applyingDelay"
                class="rounded-lg bg-gradient-to-r from-yellow-400 to-yellow-500 px-5 py-2 text-sm font-semibold text-slate-900 shadow hover:brightness-95">
          <span v-if="!applyingDelay">Apply Delay</span>
          <span v-else>Applying...</span>
        </button>
      </div>
    </div>
  </div>
</transition>


    <!-- Patient Modal -->
    <transition enter-active-class="duration-200 ease-out" enter-from-class="opacity-0" enter-to-class="opacity-100"
                leave-active-class="duration-150 ease-in" leave-from-class="opacity-100" leave-to-class="opacity-0">
      <div v-if="showPatientModal"
           class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur">
        <PatientDetailsForm :appointment_id="selectedAppointmentId"
                            @close="showPatientModal = false"
                            @saved="showPatientModal = false"/>
      </div>
    </transition>

    <!-- New Appointment Modal -->
    <transition enter-active-class="duration-200 ease-out" enter-from-class="opacity-0 scale-95" enter-to-class="opacity-100 scale-100"
                leave-active-class="duration-150 ease-in" leave-from-class="opacity-100 scale-100" leave-to-class="opacity-0 scale-95">
      <div v-if="showModal"
           class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6">
          <h3 class="text-xl font-bold text-slate-800 mb-4">New Appointment</h3>

          <form @submit.prevent="submit" class="space-y-4">
            <!-- Select Shift -->
            <div v-if="props.shifts.length > 1">
              <label class="block text-sm font-medium text-slate-700">Select Shift</label>
              <select v-model="form.schedule_id" 
                      class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500">
                <option disabled value="">Select shift</option>
                <option v-for="(shift, index) in props.shifts" :key="index" :value="shift.id">
                  Shift {{ index + 1 }}: {{ shift.from_time.slice(0,5) }} – {{ shift.to_time.slice(0,5) }}
                </option>
              </select>
              <p v-if="form.errors.schedule_id" class="text-red-500 text-xs mt-1">{{ form.errors.schedule_id }}</p>
            </div>

            <!-- Patient Name -->
            <div>
              <label class="block text-sm font-medium text-slate-700">Patient Name</label>
              <input type="text" v-model="form.patient_name"
                     class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
              <p v-if="form.errors.patient_name" class="text-red-500 text-xs mt-1">{{ form.errors.patient_name }}</p>
            </div>

            <!-- Mobile -->
            <div>
              <label class="block text-sm font-medium text-slate-700">Mobile</label>
              <input type="text" v-model="form.mobile" @input="onMobileInput"
                     class="w-full rounded-lg border-slate-300 focus:ring-sky-500 focus:border-sky-500"/>
              <p v-if="form.errors.mobile" class="text-red-500 text-xs mt-1">{{ form.errors.mobile }}</p>
            </div>

            <!-- Appointment Time -->
            <div>
              <label class="block text-sm font-medium text-slate-700">Appointment Time</label>
              <input type="text" v-model="form.appointment_time" readonly
                     class="w-full rounded-lg bg-slate-100 border-slate-200"/>
            </div>

            <!-- Actions -->
            <div class="flex justify-end gap-3 pt-2">
              <button type="button" @click="closeModal"
                      class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-300">
                Cancel
              </button>
              <button type="submit"
                      class="rounded-lg bg-gradient-to-r from-sky-500 to-indigo-500 px-5 py-2 text-sm font-semibold text-white shadow hover:from-sky-600 hover:to-indigo-600">
                Save
              </button>
            </div>
          </form>
        </div>
      </div>
    </transition>

  </AuthenticatedLayout>
</template>

