<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { reactive, computed } from 'vue'
import FlatPickr from 'vue-flatpickr-component'
import 'flatpickr/dist/themes/airbnb.css';
import { Inertia } from '@inertiajs/inertia'

const props = defineProps({
  savedSchedules: Array // because it's an array
})

const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

const hasScheduleData = computed(() => {
  return weekdays.some(day => schedule[day].length > 0)
})

const repeatTargets = reactive({})
// Initialize repeatTargets
for (const day of weekdays) {
  repeatTargets[day] = []
}

function repeatSchedule(fromDay) {
  const copied = JSON.parse(JSON.stringify(schedule[fromDay]))
  repeatTargets[fromDay].forEach(toDay => {
    schedule[toDay] = [...copied]
  })
  repeatTargets[fromDay] = []
}

const schedule = reactive({
  Monday: [{ from: '', to: '' }],
  Tuesday: [],
  Wednesday: [],
  Thursday: [],
  Friday: [],
  Saturday: [],
  Sunday: []
})

console.log(props.savedSchedules['Monday'])
for (const day of weekdays) {
  schedule[day] = props.savedSchedules[day] ?? []
}

const timeOptions = {
  enableTime: true,
  noCalendar: true,
  dateFormat: 'h:i K', // 12-hour with AM/PM
  time_24hr: false,
  minuteIncrement: 10,
  defaultHour: 9,
  defaultMinute: 0
}

function addShift(day) {
  schedule[day].push({ from: '', to: '' })
}

function removeShift(day, index) {
  schedule[day].splice(index, 1)
}

function submitSchedule() {
  const payload = [];

  for (const day in schedule) {
    schedule[day].forEach(shift => {
      if (shift.from && shift.to) {
        payload.push({
          day,
          from_time: shift.from,
          to_time: shift.to
        });
      }
    });
  }

  Inertia.post(route('doctor.schedule.store'), {
    schedule: payload,
  });
 
}

</script>

<template>
  <Head title="Profile" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-3xl font-extrabold text-gray-900 tracking-tight">
        Doctor Schedule
      </h2>
    </template>

    <div class="py-10">
      <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-gradient-to-br from-indigo-50 via-white to-blue-50 shadow-xl rounded-2xl p-8 border border-gray-100">
          <h2 class="text-2xl font-bold text-indigo-700 mb-6 flex items-center gap-2">
            <span class="text-3xl">🗓️</span> Weekly Schedule
          </h2>

          <!-- Current Schedule Section -->
          <div v-if="hasScheduleData" class="mb-10">
            <h3 class="text-xl font-semibold text-gray-700 mb-4 border-b pb-2">
              Current Weekly Schedule
            </h3>

            <div class="overflow-x-auto bg-white shadow-md rounded-xl border border-gray-200">
              <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gradient-to-r from-indigo-600 to-blue-500 text-white text-sm">
                  <tr>
                    <th class="px-4 py-3 text-left">Day</th>
                    <th class="px-4 py-3 text-left">Shifts</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-sm text-gray-800">
                  <tr v-for="day in weekdays" :key="day" class="hover:bg-indigo-50">
                    <td class="px-4 py-3 font-medium text-indigo-700">{{ day }}</td>
                    <td class="px-4 py-3 space-y-2">
                      <div
                        v-for="(shift, index) in schedule[day]"
                        :key="index"
                        class="inline-flex items-center gap-2 bg-gradient-to-r from-indigo-100 to-blue-100 px-3 py-1.5 rounded-full shadow-sm hover:shadow-md transition cursor-pointer"
                      >
                        <span class="font-semibold text-indigo-700">Shift {{ index + 1 }}:</span>
                        <span>{{ shift.from || '--' }} - {{ shift.to || '--' }}</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- Schedule Form -->
          <form @submit.prevent="submitSchedule" class="space-y-8">
            <div
              v-for="day in weekdays"
              :key="day"
              class="bg-white shadow-md rounded-xl p-6 border border-gray-100 hover:shadow-lg transition"
            >
              <h3 class="text-lg font-bold text-indigo-600 mb-4 flex items-center gap-2">
                <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                {{ day }}
              </h3>

              <!-- Shifts -->
              <div
                v-for="(shift, index) in schedule[day]"
                :key="index"
                class="flex flex-wrap items-center gap-4 mb-4 bg-indigo-50/40 p-4 rounded-lg border border-indigo-100"
              >
                <div class="flex items-center gap-2">
                  <span class="font-medium text-gray-700">From</span>
                  <flat-pickr
                    v-model="shift.from"
                    :config="timeOptions"
                    class="w-32 border border-gray-300 rounded-lg px-3 py-2 focus:ring-indigo-400 focus:border-indigo-400 shadow-sm"
                  />
                </div>

                <div class="flex items-center gap-2">
                  <span class="font-medium text-gray-700">To</span>
                  <flat-pickr
                    v-model="shift.to"
                    :config="timeOptions"
                    class="w-32 border border-gray-300 rounded-lg px-3 py-2 focus:ring-indigo-400 focus:border-indigo-400 shadow-sm"
                  />
                </div>

                <button
                  type="button"
                  @click="removeShift(day, index)"
                  class="ml-auto text-red-600 hover:text-red-800 font-medium transition"
                >
                  ✖ Remove
                </button>
              </div>

              <!-- Add Shift Button -->
              <button
                type="button"
                @click="addShift(day)"
                class="mt-2 inline-block text-sm font-semibold text-indigo-600 hover:underline"
              >
                + Add Shift
              </button>

              <!-- Repeat Schedule -->
              <div
                v-if="schedule[day].length > 0"
                class="mt-6 border-t pt-4 bg-gray-50 p-4 rounded-lg"
              >
                <div class="font-medium text-gray-800 mb-2">
                  Repeat {{ day }} schedule on:
                </div>
                <div class="flex flex-wrap gap-3 mt-2">
                  <label
                    v-for="otherDay in weekdays.filter(d => d !== day)"
                    :key="otherDay"
                    class="flex items-center gap-2 text-sm bg-white border border-gray-200 px-3 py-1.5 rounded-lg hover:bg-indigo-50 cursor-pointer"
                  >
                    <input
                      type="checkbox"
                      v-model="repeatTargets[day]"
                      :value="otherDay"
                      class="form-checkbox text-indigo-600"
                    />
                    {{ otherDay }}
                  </label>
                </div>

                <button
                  type="button"
                  class="mt-3 inline-block text-indigo-600 hover:underline text-sm font-semibold"
                  @click="repeatSchedule(day)"
                >
                  Apply to Selected Days
                </button>
              </div>
            </div>

            <div class="text-right">
              <button
                type="submit"
                class="bg-gradient-to-r from-indigo-600 to-blue-500 hover:from-indigo-700 hover:to-blue-600 text-white font-semibold px-8 py-3 rounded-xl shadow-lg transition"
              >
                Save Weekly Schedule
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

