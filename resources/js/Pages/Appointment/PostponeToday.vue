<script setup>
import { ref, computed, watchEffect, onMounted, onBeforeUnmount } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, usePage, Link } from '@inertiajs/vue3'

const page = usePage()

function getPageProps() {
  if (page && page.props && typeof page.props === 'object' && 'value' in page.props) {
    return page.props.value || {}
  }
  return (page && page.props) || {}
}

const props = getPageProps()
const postpones = ref(props.postpones || [])
const today = ref(props.today || new Date().toISOString().slice(0,10))
const isUnavailable = computed(() => (postpones.value || []).length > 0)

// auto-refresh timer (optional)
let intervalId = null
onMounted(() => {
  // intervalId = setInterval(() => { location.reload() }, 120000)
})
onBeforeUnmount(() => { if (intervalId) clearInterval(intervalId) })

watchEffect(() => {
  const p = getPageProps()
  postpones.value = p.postpones || []
  today.value = p.today || today.value
})

function formatDate(d) {
  try { return new Date(d).toLocaleDateString() } catch (e) { return d }
}
function formatDateTime(d) {
  try { return new Date(d).toLocaleString() } catch (e) { return d }
}

function refresh() { location.reload() }
function goToManagePostpones() { window.location.href = route('delays.index') }
function backToDashboard() { window.location.href = route('dashboard') }

// return array of weekday objects { name: 'Monday', date: '2025-09-01' } between start and end (inclusive)
function getWeekDaysBetween(startIso, endIso) {
  try {
    const start = new Date(startIso)
    const end = new Date(endIso)
    if (isNaN(start) || isNaN(end) || start > end) return []

    const days = []
    for (let d = new Date(start); d <= end; d.setDate(d.getDate() + 1)) {
      const copy = new Date(d)
      const name = copy.toLocaleDateString(undefined, { weekday: 'long' })
      const iso = copy.toISOString().slice(0,10)
      days.push({ name, date: iso })
    }
    return days
  } catch (e) {
    return []
  }
}
</script>

<template>
  <Head title="Appointment" />

  <AuthenticatedLayout>
    <template #header>
      <div class="relative w-full flex items-center">
        <!-- Left: Title -->
        <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-800 tracking-tight">Manage Appointment</h2>
      </div>
    </template>

    <!-- Gradient background container -->
    <div class="min-h-[60vh]  py-10">
      <div class="max-w-4xl mx-auto px-4">

        <div v-if="isUnavailable" class="bg-white/80 backdrop-blur-sm rounded-2xl p-6 shadow-lg border border-gray-100">
          <div class="flex items-start justify-between">
            <div>
              <h3 class="text-2xl font-bold text-red-700">Doctor not available today</h3>
              <p class="mt-2 text-sm text-red-600">The doctor has postponed OPD for the selected date ({{ today }}). See details below.</p>
            </div>
            <div class="text-sm text-right text-gray-500">
              <p v-if="postpones.length">{{ postpones.length }} record(s)</p>
            </div>
          </div>

          <div class="mt-4 space-y-3">
            <div v-for="p in postpones" :key="p.id" class="bg-gradient-to-r from-sky-100 via-indigo-100 to-fuchsia-100 border border-gray-100 p-4 rounded-lg shadow-sm">
              <div class="flex flex-col md:flex-row md:justify-between gap-4">
                <div class="flex-1">
                  <p class="font-semibold text-gray-800">{{ formatDate(p.start_date) }} — {{ formatDate(p.end_date) }}</p>
                  <p class="text-sm text-gray-600 mt-1">Reason: {{ p.reason }}</p>
                  <p v-if="p.type || p.status" class="text-xs text-gray-500 mt-2">Type: {{ p.type || '-'}} &nbsp;|&nbsp; Status: {{ p.status || '-' }}</p>
                </div>

                <div class="text-sm text-gray-500 text-right">
                  <p v-if="p.delay_minutes">Delay: {{ p.delay_minutes }} mins</p>
                  <p v-if="p.schedule_id">Schedule: #{{ p.schedule_id }}</p>
                  <p v-if="p.created_at" class="mt-2">Created: {{ formatDateTime(p.created_at) }}</p>
                </div>
              </div>

              <!-- Show days between start and end. If more than one day, show a table -->
              <div class="mt-4">
                <template v-if="getWeekDaysBetween(p.start_date, p.end_date).length === 1">
                  <div class="text-sm text-slate-700">Day: {{ getWeekDaysBetween(p.start_date, p.end_date)[0].name }} ({{ getWeekDaysBetween(p.start_date, p.end_date)[0].date }})</div>
                </template>

                <template v-else>
                  <div class="overflow-x-auto mt-2">
                    <table class="min-w-full text-sm divide-y divide-gray-200">
                      <thead class="bg-gradient-to-r from-sky-100 via-indigo-100 to-fuchsia-100">
                        <tr class="text-left text-xs text-gray-500 uppercase">
                          <th class="px-3 py-2">Day</th>
                          <th class="px-3 py-2">Date</th>
                        </tr>
                      </thead>
                      <tbody class="bg-white divide-y divide-gray-200 bg-gradient-to-r from-sky-100 via-indigo-100 to-fuchsia-100">
                        <tr v-for="d in getWeekDaysBetween(p.start_date, p.end_date)" :key="d.date">
                          <td class="px-3 py-2">{{ d.name }}</td>
                          <td class="px-3 py-2">{{ d.date }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </template>
              </div>
            </div>
          </div>

          <div class="mt-6 flex flex-wrap gap-3">
            <button @click="backToDashboard" class="px-4 py-2 rounded bg-gray-200 hover:bg-gray-300">Back to dashboard</button>
            <button @click="goToManagePostpones" class="px-4 py-2 rounded bg-blue-600 text-white hover:bg-blue-700">Manage Postpones</button>
            <button @click="refresh" class="px-4 py-2 rounded border">Refresh</button>
          </div>
        </div>

        <div v-else class="bg-white/80 backdrop-blur-sm rounded-2xl p-6 shadow-lg border border-gray-100">
          <h3 class="text-xl font-semibold text-slate-800">No postpones for today</h3>
          <p class="mt-2 text-sm text-slate-600">You can create appointments and access shift tabs as usual.</p>

          <div class="mt-4">
            <Link :href="route('appointments.index')" class="px-4 py-2 rounded bg-green-600 text-white hover:bg-green-700">Go to Appointments</Link>
          </div>
        </div>

      </div>
    </div>
  </AuthenticatedLayout>
</template>
