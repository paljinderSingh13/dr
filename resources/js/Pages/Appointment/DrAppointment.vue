<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { usePage, Link } from '@inertiajs/vue3'
import axios from 'axios'
import echo from '../../echo'

const page = usePage()
const doctorId = 1 /* TODO: pull from auth: page.props.auth.user.id or page.props.doctor_id */
let chan

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest'
axios.defaults.headers.common['X-CSRF-TOKEN'] =
  document.querySelector('meta[name="csrf-token"]').getAttribute('content')

const appointments = ref(page.props.appointments || [])
const shift = ref(page.props.shift || null)
const loadingId = ref(null)

/* ---------- helpers ---------- */
const normalizeStatus = (s) => String(s || '').toLowerCase()
const statusClass = (status) => {
  const s = normalizeStatus(status)
  if (s.includes('completed')) return 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200'
  if (s.includes('inprogress') || s.includes('ongoing') || s.includes('started')) return 'bg-indigo-100 text-indigo-700 ring-1 ring-indigo-200'
  if (s.includes('cancel')) return 'bg-rose-100 text-rose-700 ring-1 ring-rose-200'
  return 'bg-amber-100 text-amber-700 ring-1 ring-amber-200'
}

const canStart = (a) => !['completed','cancelled','started'].includes(normalizeStatus(a.status))
const canEnd   = (a) => normalizeStatus(a.status) === 'started'

/* first appointment that is NOT completed/cancelled is "active" */
const activeIndex = computed(() =>
  filteredAppointments.value.findIndex(a => {
    const st = normalizeStatus(a.status)
    return st !== 'completed' && st !== 'cancelled'
  })
)

const statusCounts = computed(() => {
  const c = { total: 0, completed: 0, pending: 0 }
  const list = appointments.value || []
  c.total = list.length
  for (const a of list) {
    const s = normalizeStatus(a?.status)
    if (s === 'completed') c.completed++
    if (!s || s === 'pending') c.pending++
  }
  return c
})

const filteredAppointments = computed(() => {
  return appointments.value.filter(
    (a) => normalizeStatus(a.status) === 'pending' || normalizeStatus(a.status) === 'started'
  )
})

const fetchAppointments = async () => {
  console.log('fetchAppointments');
  if (!shift.value) return
  try {
    const { data } = await axios.get(`/doctor/${doctorId}/shift/${shift.value.id}/appointments`)
    appointments.value = data
  } catch (err) {
    console.error('Failed to fetch appointments:', err)
  }
}

/* ---------- realtime ---------- */
onMounted(() => {
  console.log('[Echo] subscribing to reverb', `doctor.${doctorId}.shift.${shift.value.id}`)
  chan = echo.channel(`doctor.${doctorId}`)
    .subscribed(() => console.log('[Echo] subscribed OK'))
    .listen('.appointment.created', (payload) => {
      console.log('New appointment event:', payload)
      fetchAppointments()   // 🔑 re-fetch list from server
    }).listen('.appointment.status.updated', (payload) => {
      console.log('Status update event:', payload)
      fetchAppointments()  // re-fetch full list after status change
    })

  window.addEventListener('keydown', onKey)
})


onBeforeUnmount(() => {
  if (chan) echo.leave(`doctor.${doctorId}.shift.${shift.value.id}`)
  window.removeEventListener('keydown', onKey)
})

/* ---------- actions ---------- */
const startAppointment = async (id) => {
  try {
    loadingId.value = id
    await axios.get(`/appointments/${id}/start`)
    const appt = appointments.value.find(a => a.id === id)
    if (appt) appt.status = 'started'
  } catch (e) { console.error(e) }
  finally { loadingId.value = null }
}

const endAppointment = async (id) => {
  try {
    loadingId.value = id
    await axios.post(`/appointments/${id}/end`)
    const appt = appointments.value.find(a => a.id === id)
    if (appt) appt.status = 'completed'
  } catch (e) { console.error(e) }
  finally { loadingId.value = null }
}

/* ---------- modal + misc ---------- */
const isViewOpen = ref(false)
const viewLoading = ref(false)
const viewError = ref('')
const patient = ref(null)

const onKey = (e) => { if (e.key === 'Escape') isViewOpen.value = false }

const openView = async (appointmentId) => {
  isViewOpen.value = true
  viewLoading.value = true
  viewError.value = ''
  patient.value = null
  try {
    const url = typeof route === 'function'
      ? route('patient.detail.show', appointmentId)
      : `/patient-detail/${appointmentId}`
    const { data } = await axios.get(url)
    patient.value = data?.data || null
    if (!patient.value) viewError.value = 'No patient found for this appointment.'
  } catch (err) {
    console.error(err)
    viewError.value = 'Failed to fetch patient details. Please try again.'
  } finally {
    viewLoading.value = false
  }
}

const closeView = ()=>{
    isViewOpen.value = false;
}
</script>




<template>
  <div class="min-h-screen bg-gradient-to-br from-sky-50 via-white to-fuchsia-50 p-4 sm:p-6">
    <div class="mx-auto w-full max-w-6xl">
      <!-- HEADER -->
      <div
        class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-sky-500 via-indigo-500 to-fuchsia-500
               px-4 py-5 sm:px-6 sm:py-7 md:px-8 md:py-8 shadow-lg
               flex flex-col gap-3 sm:gap-4 md:flex-row md:items-center md:justify-between">
        <!-- decorative bubble (won’t block clicks) -->
        <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-white/10 blur-2xl"></div>

        <div class="relative z-10">
          <h1 class="text-xl sm:text-2xl md:text-3xl font-extrabold text-white tracking-tight">
            Today’s Appointment List
          </h1>

          <p v-if="shift" class="mt-2 text-white/90">
            <span class="inline-flex items-center gap-2 rounded-xl bg-white/15 px-3 py-1 text-xs sm:text-sm">
              <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
              </svg>
              Upcoming Shift:
              <strong class="ml-1">{{ shift.from_time }}</strong> – <strong>{{ shift.to_time }}</strong>
            </span>
          </p>
          <p v-else class="mt-2 text-white/90 text-sm">No upcoming shifts for today.</p>
        </div>

        <!-- RIGHT: BACK LINK (responsive & clickable) -->
        <!-- If Ziggy's route() is not available here, replace :href with href="/appointment" -->
        <Link
          :href="route('dr.appointment')"
          class="relative z-10 inline-flex items-center justify-center self-start md:self-auto
                 gap-2 rounded-xl bg-white/20 px-3 py-2 sm:px-4 text-sm font-semibold text-white
                 shadow-sm hover:bg-white/30 focus:outline-none focus-visible:ring-2 focus-visible:ring-white/60">
          <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
          </svg>
          Back to Appointments
        </Link>
      </div>

      <!-- CARD -->
      <div class="mt-6 rounded-2xl bg-white/90 backdrop-blur ring-1 ring-black/5 shadow-md">
        <!-- CARD HEADER -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between p-4 sm:p-6 gap-3">
            
            <!-- Counts -->
            <div class="flex flex-col sm:flex-row sm:items-center gap-2 text-sm text-slate-600">
                <span class="inline-flex items-center gap-2">
                <span class="inline-block h-2 w-2 rounded-full bg-emerald-500"></span>
                {{ statusCounts.total }} appointment{{ statusCounts.total === 1 ? '' : 's' }}
                </span>

                <div class="flex flex-wrap gap-2">
                <span class="inline-flex items-center rounded-full bg-emerald-100 text-emerald-700 
                            ring-1 ring-emerald-200 px-2.5 py-0.5 text-xs sm:text-sm">
                    Completed: <strong class="ml-1">{{ statusCounts.completed }}</strong>
                </span>
                <span class="inline-flex items-center rounded-full bg-amber-100 text-amber-700 
                            ring-1 ring-amber-200 px-2.5 py-0.5 text-xs sm:text-sm">
                    Pending: <strong class="ml-1">{{ statusCounts.pending }}</strong>
                </span>
                </div>
            </div>

            <!-- Instruction text -->
            <div class="text-xs text-slate-500">
                Click <strong>Start</strong> when the patient arrives, then <strong>End</strong> when completed.
            </div>
            </div>
<!-- MOBILE CARD LIST (shows only on < sm) -->
<div class="sm:hidden p-4 space-y-3">
  <div
    v-for="(a, i) in filteredAppointments"
    :key="a.id"
    class="rounded-xl bg-white ring-1 ring-black/5 shadow-sm p-4"
  >
    <!-- Top: avatar + name + status -->
    <div class="flex items-start justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <div class="flex h-10 w-10 items-center justify-center rounded-xl
                    bg-gradient-to-br from-indigo-100 to-fuchsia-100 ring-1 ring-indigo-200/50">
          <span class="text-sm font-semibold text-indigo-700">
            {{ (a.patient_name || '?').charAt(0).toUpperCase() }}
          </span>
        </div>
        <div class="min-w-0">
          <div class="truncate font-medium text-slate-900">{{ a.patient_name }}</div>
          <div class="text-xs text-slate-500">ID: {{ a.id }}</div>
        </div>
      </div>

      <span :class="['shrink-0 inline-flex items-center rounded-full px-3 py-1 text-xs font-medium', statusClass(a.status)]">
        {{ a.status || 'pending' }}
      </span>
    </div>

    <!-- Middle: time -->
    <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
      <div class="text-slate-500">Appointment</div>
      <div class="text-right text-slate-700">{{ a.formatted_time }}</div>
    </div>

    <!-- Bottom: actions (only on the FIRST non-completed record) -->
    <div v-if="i === activeIndex" class="mt-3 flex gap-2">
      <!-- Start -->
      <button
        v-if="canStart(a)"
        class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl bg-indigo-600
               px-3 py-3 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700
               focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500
               disabled:opacity-50 disabled:cursor-not-allowed"
        :disabled="loadingId === a.id"
        @click="startAppointment(a.id)"
      >
        <svg v-if="loadingId === a.id" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
          <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/>
          <path d="M22 12a10 10 0 00-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
        </svg>
        <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7-7 7M21 12H3"/>
        </svg>
        Start
      </button>

      <!-- End -->
      <button
        v-if="canEnd(a)"
        class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl bg-emerald-600
               px-3 py-3 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700
               focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500
               disabled:opacity-50 disabled:cursor-not-allowed"
        :disabled="loadingId === a.id"
        @click="endAppointment(a.id)"
      >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
        </svg>
        End
      </button>

      <!-- View -->
      <button
        v-if="normalizeStatus(a.status) === 'started'"
        class="flex-1 inline-flex items-center justify-center gap-2 rounded-xl bg-sky-600
               px-3 py-3 text-sm font-semibold text-white shadow-sm hover:bg-sky-700
               focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
        @click="openView(a.id)"
        aria-label="View patient details"
      >
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>
          <circle cx="12" cy="12" r="3" />
        </svg>
        View
      </button>
    </div>
  </div>
</div>

        <!-- TABLE (scrolls horizontally on small screens) -->
       <!-- DESKTOP/TABLE VIEW -->
        <div v-if="appointments.length" class="overflow-x-auto hidden sm:block">

          <table class="min-w-full border-separate border-spacing-0 text-sm sm:text-base">
            <thead>
              <tr class="text-left text-slate-600">
                <th class="sticky top-0 bg-white/90 px-3 sm:px-4 py-3 text-xs font-semibold uppercase tracking-wider">#</th>
                <th class="sticky top-0 bg-white/90 px-3 sm:px-4 py-3 text-xs font-semibold uppercase tracking-wider">Patient Name</th>
                <th class="sticky top-0 bg-white/90 px-3 sm:px-4 py-3 text-xs font-semibold uppercase tracking-wider">Appointment Time</th>
                <th class="sticky top-0 bg-white/90 px-3 sm:px-4 py-3 text-xs font-semibold uppercase tracking-wider">Status</th>
                <th class="sticky top-0 bg-white/90 px-3 sm:px-4 py-3 text-xs font-semibold uppercase tracking-wider">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(appointment, index) in filteredAppointments"
                :key="appointment.id"
                class="transition hover:bg-sky-50/60 odd:bg-white even:bg-slate-50"
              >
                <td class="px-3 sm:px-4 py-3 text-slate-700">{{ index + 1 }}</td>
                <td class="px-3 sm:px-4 py-3">
                  <div class="flex items-center gap-3">
                    <div class="flex h-8 w-8 sm:h-9 sm:w-9 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-100 to-fuchsia-100 ring-1 ring-indigo-200/50">
                      <span class="text-xs sm:text-sm font-semibold text-indigo-700">
                        {{ (appointment.patient_name || '?').charAt(0).toUpperCase() }}
                      </span>
                    </div>
                    <div class="min-w-0">
                      <div class="truncate font-medium text-slate-900">{{ appointment.patient_name }}</div>
                      <div class="text-xs text-slate-500">ID: {{ appointment.id }}</div>
                    </div>
                  </div>
                </td>
                <td class="px-3 sm:px-4 py-3 text-slate-700">{{ appointment.formatted_time }}</td>
                <td class="px-3 sm:px-4 py-3">
                  <span :class="['inline-flex items-center rounded-full px-3 py-1 text-xs font-medium', statusClass(appointment.status)]">
                    {{ appointment.status || 'pending' }}
                  </span>
                </td>
             <td class="px-4 py-3">
  <div
    v-if="normalizeStatus(appointment.status) === 'pending' && index === activeIndex"
    class="flex flex-wrap gap-2"
  >
    <!-- Start -->
    <button
      v-if="canStart(appointment)"
      class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm
              hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed"
      :disabled="loadingId === appointment.id"
      @click="startAppointment(appointment.id)"
    >
      <svg v-if="loadingId === appointment.id" class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none">
        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-opacity=".25" stroke-width="4"/>
        <path d="M22 12a10 10 0 00-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
      </svg>
      <svg v-else class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7-7 7M21 12H3"/>
      </svg>
      Start
    </button>
  </div>

  <div
    v-if="normalizeStatus(appointment.status) === 'started' && index === activeIndex"
    class="flex flex-wrap gap-2"
  >
    <!-- End -->
    <button
      class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700
              focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed"
      :disabled="loadingId === appointment.id"
      @click="endAppointment(appointment.id)"
    >
      <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
      </svg>
      End
    </button>
     <button
                        v-if="normalizeStatus(appointment.status) === 'started'"
                        class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-3 py-2 text-sm font-semibold text-white shadow-sm
                                hover:bg-sky-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
                        @click="openView(appointment.id)"
                        aria-label="View patient details"
                        >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/>
                            <circle cx="12" cy="12" r="3" />
                        </svg>
                        View
                        </button>
  </div>
</td>

                 <!-- View (visible when started) -->
                       

              </tr>
            </tbody>
          </table>
        </div>

        <!-- EMPTY STATE -->
        <div v-else class="p-8 sm:p-10 text-center">
          <div class="mx-auto mb-3 flex h-12 w-12 sm:h-14 sm:w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-100 to-indigo-100 ring-1 ring-sky-200">
            <svg class="h-6 w-6 sm:h-7 sm:w-7 text-sky-700" viewBox="0 0 24 24" fill="none" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M8 7V3m8 4V3M3 11h18M5 19h14a2 2 0 002-2V7H3v10a2 2 0 002 2z"/>
            </svg>
          </div>
          <p class="text-slate-700 font-medium">No appointments found for this shift.</p>
          <p class="text-slate-500 text-sm">When appointments are created, they’ll appear here.</p>
        </div>
      </div>
    </div>
  </div>


  <!-- Patient Details Modal -->
<transition enter-active-class="duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0">
  <div v-if="isViewOpen"
       class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6">
    <!-- overlay -->
    <div class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" @click="closeView"></div>

    <!-- dialog -->
    <div class="relative z-10 w-full max-w-lg rounded-2xl bg-white shadow-xl ring-1 ring-black/10">
      <div class="flex items-center justify-between px-5 py-4 border-b border-slate-100">
        <h3 class="text-lg font-semibold text-slate-900">Patient Details</h3>
        <button class="rounded-full p-2 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500"
                @click="closeView" aria-label="Close">
          <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
          </svg>
        </button>
      </div>

      <!-- content -->
      <div class="px-5 py-4">
        <!-- Loading skeleton -->
        <div v-if="viewLoading" class="animate-pulse space-y-3">
          <div class="h-4 w-32 bg-slate-200 rounded"></div>
          <div class="h-10 w-full bg-slate-200 rounded"></div>
          <div class="h-10 w-full bg-slate-200 rounded"></div>
          <div class="h-10 w-full bg-slate-200 rounded"></div>
        </div>

        <!-- Error / Empty -->
        <div v-else-if="viewError" class="rounded-lg bg-rose-50 text-rose-700 p-3 text-sm">
          {{ viewError }}
        </div>

        <!-- Details -->
        <div v-else-if="patient" class="space-y-4">
          <div class="flex items-center gap-3">
            <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-100 to-fuchsia-100 ring-1 ring-indigo-200/50">
              <span class="text-base font-semibold text-indigo-700">
                {{ (patient.name || patient.patient_name || '?').charAt(0).toUpperCase() }}
              </span>
            </div>
            <div>
              <div class="text-slate-900 font-medium">
                {{ patient.name || patient.patient_name || 'Patient' }}
              </div>
              <div class="text-xs text-slate-500">Appointment ID: {{ patient.appointment_id }}</div>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="rounded-lg border border-slate-100 p-3">
              <div class="text-xs text-slate-500">Age</div>
              <div class="font-medium text-slate-800">{{ patient.age ?? '—' }}</div>
            </div>
            <div class="rounded-lg border border-slate-100 p-3">
              <div class="text-xs text-slate-500">Gender</div>
              <div class="font-medium text-slate-800">{{ patient.gender ?? '—' }}</div>
            </div>
            <div class="rounded-lg border border-slate-100 p-3">
              <div class="text-xs text-slate-500">Weight (kg)</div>
              <div class="font-medium text-slate-800">{{ patient.weight ?? '—' }}</div>
            </div>
            <div class="rounded-lg border border-slate-100 p-3">
              <div class="text-xs text-slate-500">Blood Pressure</div>
              <div class="font-medium text-slate-800">{{ patient.blood_pressure ?? '—' }}</div>
            </div>
            <div class="rounded-lg border border-slate-100 p-3">
              <div class="text-xs text-slate-500">Fever (°F)</div>
              <div class="font-medium text-slate-800">{{ patient.fever ?? '—' }}</div>
            </div>
          </div>

          <div v-if="patient.symptoms?.length" class="mt-2">
            <div class="text-xs text-slate-500 mb-2">Symptoms</div>
            <div class="flex flex-wrap gap-2">
              <span v-for="(s, i) in patient.symptoms" :key="i"
                    class="rounded-full bg-sky-50 text-sky-700 ring-1 ring-sky-200 px-3 py-1 text-xs">
                {{ s }}
              </span>
            </div>
          </div>

          <div v-if="patient.notes" class="mt-2">
            <div class="text-xs text-slate-500 mb-1">Notes</div>
            <div class="rounded-lg border border-slate-100 p-3 text-sm text-slate-700">
              {{ patient.notes }}
            </div>
          </div>

          <div v-if="patient.additional_info.length" class="mt-2">
            <div class="text-xs text-slate-500 mb-2">Symptoms</div>
                <div class="flex flex-wrap gap-2">
                    <span v-for="(s, i) in patient.additional_info" :key="i"
                        class="rounded-full bg-sky-50 text-sky-700 ring-1 ring-sky-200 px-3 py-1 text-xs">
                    {{ s }}
                    </span>
                </div>
            </div>
        </div>
      </div>

            <!-- Symptoms -->
        

      <div class="flex justify-end gap-2 px-5 pb-5">
        <button class="rounded-xl bg-slate-100 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-200"
                @click="closeView">
          Close
        </button>
      </div>
    </div>
  </div>
</transition>
</template>

<style scoped>
table td, table th { border-bottom: 1px solid rgba(2, 6, 23, 0.06); }
table thead th { border-bottom: 1px solid rgba(2,6,23,.06); }
tbody tr:last-child td { border-bottom-left-radius: 16px; border-bottom-right-radius: 16px; }

</style>
