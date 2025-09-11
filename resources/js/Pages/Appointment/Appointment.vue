<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import PatientDetailsForm from './Partials/PatientDetailsForm.vue'
import axios from 'axios'
import echo from '../../echo'

// SweetAlert helpers (assumes resources/js/Plugins/alert.js exists)
import { successAlert, errorAlert, confirmAlert, warningAlert } from "@/Plugins/alert.js";

const doctorId = 1 /* TODO: pull from auth: page.props.auth.user.id or page.props.doctor_id */
let chan
const loadingId = ref(null)

const page = usePage()
// ✅ Flash props (renamed to flashProps so it doesn’t conflict with props)
const { props: flashProps } = usePage()
const flash = flashProps.flash || {}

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

// ✅ Correctly bind props to a variable
const props = defineProps({
  shifts: Array,
  appointments: Array,
})

const appointments = ref([...props.appointments])

// ✅ Local state
const selectedShiftIndex = ref(0)

// ✅ Computed shift
const selectedShift = computed(() => {
  return props.shifts[selectedShiftIndex.value] || null
})

const showModal = ref(false)

const openModal = () => {
  showModal.value = true
  // Set shift_id from selected shift
  newAppointment.value.shift_id = selectedShift.value?.id || null

  // Optionally set appointment_time to shift.from_time for now
  newAppointment.value.appointment_time = selectedShift.value?.from_time || ''
}

const closeModal = () => {
  showModal.value = false
}

const form = useForm({
  patient_name: '',
  mobile: '',
  appointment_time: props.shifts[0]?.from_time || '',
  schedule_id: props.shifts[0]?.id || '',
})

// Book appointment using Inertia form but show SweetAlert feedback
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
      // show success toast
      // successAlert('Appointment booked successfully!')
      // optionally refetch local appointments
      fetchAppointments().catch(() => {})
    },
    onError: (errors) => {
      const msg = errors?.message || 'Failed to book appointment.'
      errorAlert(msg)
    },
  })
}

const onMobileInput = (event) => {
  // Keep only digits, max 10 digits
  const cleaned = event.target.value.replace(/[^0-9]/g, '').slice(0, 10)
  form.mobile = cleaned
}

const filteredAppointments = computed(() => {
  if (!selectedShift.value) return []
  return appointments.value.filter((a) => a.schedule_id === selectedShift.value.id)
})

const successMessage = ref(null)
watch(() => form.schedule_id, (id) => {
  const shift = props.shifts.find(s => s.id === id)
  form.appointment_time = shift?.from_time || ''
})
watch(() => page.props.flash.success, (newMessage) => {
  if (newMessage) {
    successMessage.value = newMessage
    // show a SweetAlert toast (optional)
    successAlert(newMessage)
    // Auto-hide after 3s in local state (still showing the toast above)
    setTimeout(() => {
      successMessage.value = null
    }, 3000)
  }
})

const refreshReceipt = () => {
  // if you want a success toast on refresh, you could add one
  location.reload() // reloads the whole page
}

const fetchAppointments = async () => {
  try {
    const { data } = await axios.get(`/fetch_appointment`)
    appointments.value = data
  } catch (e) {
    // show error toast but don't break UI
    errorAlert('Failed to fetch appointments.')
    console.error(e)
  }
}

// --- beep helper (Web Audio API) ---
function playBeep({ frequency = 880, duration = 150, type = 'sine', volume = 0.15 } = {}) {
  try {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) return; // unsupported

    const ctx = new AudioCtx();
    // create oscillator + gain
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();

    osc.type = type;
    osc.frequency.value = frequency; // pitch
    gain.gain.value = volume;

    osc.connect(gain);
    gain.connect(ctx.destination);

    // start + stop
    osc.start();
    setTimeout(() => {
      osc.stop();
      // close context after small delay to release resources
      setTimeout(() => {
        if (ctx && typeof ctx.close === 'function') ctx.close();
      }, 50);
    }, duration);
  } catch (e) {
    // graceful fallback: do nothing if Audio API causes error
    console.warn('playBeep error', e);
  }
}


onMounted(() => {
  try {
    //console.log('[Echo] subscribing to reverb', `doctor.${doctorId}`)
    chan = echo.channel(`doctor.${doctorId}`)
      .subscribed(() => console.log('[Echo] subscribed OK'))
      .listen('.appointment.created', (payload) => {
        console.log('New appointment event:', payload)
        // show a small toast and refresh list
       // successAlert(payload.message || 'New appointment created')
        fetchAppointments().catch(() => {})
      })
      .listen('.appointment.status.updated', (payload) => {
       console.log('Status update event 1:', payload.status)
        if(payload?.status == "completed"){
          playBeep({ frequency: 700, duration: 200, volume: 0.18, type: 'square' });
        }
       // successAlert(payload.message || 'Appointment status updated')
        fetchAppointments().catch(() => {})
      })
  } catch (e) {
    console.error('Echo init error', e)
  }
})

// helper to normalize status safely
const normalizeStatus = (s) => {
  if (!s) return '' // handle null/undefined
  return String(s).trim().toLowerCase()
}

// Cancel appointment with SweetAlert confirm + success/error handling
const cancelAppointment = async (id) => {
  const result = await confirmAlert('Are you sure you want to cancel this appointment?', 'Yes, cancel it')
  if (!result.isConfirmed) return

  try {
    loadingId.value = id
    const res = await axios.post(`/appointments/${id}/cancel`)
    // update local state if endpoint returned updated appointment
    const appt = appointments.value.find(a => a.id === id)
    if (appt) {
      appt.status = res.data?.status ?? 'cancelled'
    } else {
      // fallback: refetch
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
</script>


<template>
  <Head title="Appointment" />

  <!-- Success Alert -->
  <transition enter-active-class="duration-300 ease-out" enter-from-class="opacity-0 -translate-y-2" enter-to-class="opacity-100 translate-y-0"
              leave-active-class="duration-200 ease-in" leave-from-class="opacity-100" leave-to-class="opacity-0">
    <div v-if="successMessage"
         class="mb-4 rounded-xl bg-emerald-500 text-white px-5 py-3 shadow-lg flex items-center justify-between">
      <span>{{ successMessage }}</span>
      <button @click="successMessage = null" class="ml-4 text-white/80 hover:text-white">✕</button>
    </div>
  </transition>

  <AuthenticatedLayout>
    <!-- HEADER -->
    <template #header>
      <div class="flex items-center justify-between">
        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight">
          Doctor Shifts
        </h2>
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
</div>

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

      <!-- APPOINTMENTS TABLE -->
      <div v-if="selectedShift" class="rounded-2xl bg-white/90 backdrop-blur shadow-xl ring-1 ring-slate-200 p-6">
        <h3 class="text-lg font-bold text-slate-800 mb-4 flex items-center gap-2">
          <span class="h-2 w-2 rounded-full bg-indigo-500"></span>
          Appointments for Shift {{ selectedShiftIndex + 1 }}
        </h3>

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

