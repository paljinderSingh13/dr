<script setup>
/*
  Schedule.vue
  - per-shift edit/save/delete + bulk save per-day / whole-week
  - Requires axios and Ziggy route() helper. If you don't use route(), replace with string URLs.
*/
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, usePage } from '@inertiajs/vue3';
import { reactive, computed } from 'vue'
import FlatPickr from 'vue-flatpickr-component'
import 'flatpickr/dist/themes/airbnb.css';
import { Inertia } from '@inertiajs/inertia'
import { successAlert, errorAlert, confirmAlert, warningAlert } from "@/Plugins/alert.js";
// import { usePage } from '@inertiajs/inertia-vue3';
import axios from 'axios';
import { Plus, Save, Edit3, Trash2, CalendarDays, RefreshCcw } from "lucide-vue-next";

const props = defineProps({
  savedSchedules: {
    type: Object,
    default: () => ({})
  }
});

const page = usePage();

const weekdays = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];

/* Reactive schedule structure and editing map
   schedule[day] = [ { id, from, to, from_time, to_time, hasFuture } ... ]
   editingMap[day] = [ { mode: 'view'|'edit', saving: false } ... ]
*/
const schedule = reactive({});
const editingMap = reactive({});
const repeatTargets = reactive({});

// initialize
for (const d of weekdays) {
  // map incoming props to local rows
  schedule[d] = (props.savedSchedules?.[d] ?? []).map(s => ({
    id: s.id ?? null,
    from: s.from ?? s.from_time ?? '',
    to: s.to ?? s.to_time ?? '',
    from_time: s.from_time ?? s.from ?? '',
    to_time: s.to_time ?? s.to ?? '',
    hasFuture: s.hasFuture ?? false
  }));
  editingMap[d] = schedule[d].map(() => ({ mode: 'view', saving: false }));
  repeatTargets[d] = [];
}

// ensure empty days are present
for (const d of weekdays) {
  if (!schedule[d]) { schedule[d] = []; editingMap[d] = []; repeatTargets[d] = []; }
}

const timeOptions = {
  enableTime: true,
  noCalendar: true,
  dateFormat: 'h:i K',
  time_24hr: false,
  minuteIncrement: 10,
  defaultHour: 9,
  defaultMinute: 0
};

const hasScheduleData = computed(() => {
  return weekdays.some(day => (schedule[day] && schedule[day].length > 0));
});

/* --- UI actions --- */

function addShift(day) {
  schedule[day].push({
    id: null,
    from: '',
    to: ''
  });
  editingMap[day].push({ mode: 'edit', saving: false });
}

function editShift(day, index) {
  editingMap[day][index].mode = 'edit';
}

function cancelEdit(day, index) {
  const row = schedule[day][index];
  if (!row) return;
  const state = editingMap[day][index];
  if (row.id === null) {
    // remove new unsaved row
    schedule[day].splice(index, 1);
    editingMap[day].splice(index, 1);
  } else {
    // revert to stored values (if you want to keep originals, store backup on edit)
    row.from = row.from_time || row.from;
    row.to = row.to_time || row.to;
    state.mode = 'view';
  }
}

async function saveShift(day, index) {
  const shift = schedule[day][index];
  const state = editingMap[day][index];
  if (!shift) return;

  if (!shift.from || !shift.to) {
    warningAlert("Please fill both From and To times.");
    return;
  }

  state.saving = true;
  try {
    const payload = {
      id: shift.id,
      day,
      from_time: shift.from,
      to_time: shift.to
    };

    const res = await axios.post(route('doctor.schedule.shift.upsert'), payload);

    if (res.data.shift) {
      const s = res.data.shift;
      shift.id = s.id;
      shift.from_time = s.from_time ?? shift.from;
      shift.to_time = s.to_time ?? shift.to;
      shift.from = shift.from_time;
      shift.to = shift.to_time;
    }

    successAlert(payload.id ? "Shift updated successfully!" : "Shift created successfully!");

    if (payload.id == null) {
      window.location.reload();
    }
    state.mode = 'view';
  } catch (err) {
    const msg = err.response?.data?.error ?? 'Failed to save shift.';
    errorAlert(msg);
  } finally {
    state.saving = false;
  }
}




async function deleteShift(day, index) {
  const shift = schedule[day][index];
  if (!shift) return;

  if (!shift.id) {
    schedule[day].splice(index, 1);
    editingMap[day].splice(index, 1);
    return;
  }

  const result = await confirmAlert("Delete this shift? This cannot be undone.");
  if (!result.isConfirmed) return;

  try {
    await axios.delete(route("doctor.schedule.shift.delete", shift.id));
    schedule[day].splice(index, 1);
    editingMap[day].splice(index, 1);
    successAlert("Shift deleted successfully!");
  } catch (err) {
    const msg = err.response?.data?.error ?? "Failed to delete shift.";
    errorAlert(msg);
  }
}


/* Repeat schedule from a day to selected other days */
function repeatSchedule(fromDay) {
  const copied = JSON.parse(JSON.stringify(schedule[fromDay] || []));
  repeatTargets[fromDay].forEach(toDay => {
    // replace the entire target day's schedule with copied shifts (as new rows)
    schedule[toDay] = copied.map(s => ({
      id: null,
      from: s.from,
      to: s.to
    }));
    editingMap[toDay] = schedule[toDay].map(() => ({ mode: 'edit', saving: false }));
  });
  repeatTargets[fromDay] = [];
}

/* Save only one day's schedule in bulk (useful after adding several new rows) */
async function saveDay(day) {
  const payload = (schedule[day] || []).map(s => ({
    id: s.id ?? null,
    from_time: s.from || '',
    to_time: s.to || ''
  }));

  const invalid = payload.some(p => !p.from_time || !p.to_time);
  if (invalid) {
    warningAlert("Please fill all From and To times for the day before saving.");
    return;
  }

  try {
    const response = await axios.post(route("doctor.schedule.saveDay", day), {
      schedule: payload,
    });

    if (response.data && response.data.success) {
      successAlert("Day schedule saved successfully!");
      editingMap[day].forEach(state => {
        state.mode = "view";
        state.saving = false;
      });
    } else {
      successAlert("Day schedule saved!"); // fallback
      editingMap[day].forEach(state => {
        state.mode = "view";
        state.saving = false;
      });
    }
  } catch (error) {
    const msg = error.response?.data?.error ?? "Failed to save day schedule.";
    errorAlert(msg);
  }
}



/* Submit whole-week schedule (keeps backward compatibility) */
function submitSchedule() {
  const payload = [];
  for (const day of weekdays) {
    (schedule[day] || []).forEach(s => {
      if (s.from && s.to) {
        payload.push({
          day,
          from_time: s.from,
          to_time: s.to,
          id: s.id ?? null
        });
      }
    });
  }

  Inertia.post(route('doctor.schedule.store'), { schedule: payload }, {
    onSuccess: () => successAlert("Weekly schedule saved successfully!"),
    onError: () => errorAlert("Failed to save weekly schedule."),
  });
}

</script>

<template>
  <Head title="Doctor Schedule" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-3xl font-extrabold text-gray-900 tracking-tight flex items-center gap-3">
        <CalendarDays class="w-8 h-8 text-gray-800" />
        <span>Doctor Schedule</span>
      </h2>
    </template>

    <div class="py-10">
      <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white rounded-2xl p-8 border border-gray-200">
          <!-- Title -->
          <div class="flex items-center justify-between mb-8">
            <h2 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
              <CalendarDays class="w-6 h-6" /> Manage Weekly Schedule
            </h2>
            <button
              @click="submitSchedule"
              class="flex items-center gap-2 bg-black text-white font-semibold px-6 py-2.5 rounded-lg hover:bg-gray-800 transition"
            >
              <Save class="w-5 h-5" />
              Save All
            </button>
          </div>

          <!-- Weekly overview -->
          <div v-if="hasScheduleData" class="mb-10">
            <h3 class="text-lg font-semibold text-gray-900 mb-3 flex items-center gap-2">
              <CalendarDays class="w-5 h-5 text-gray-700" /> Current Weekly Overview
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div
                v-for="day in weekdays"
                :key="day"
                class="p-4 rounded-xl border border-gray-200 bg-gray-50"
              >
                <h4 class="font-semibold text-gray-800 mb-2">{{ day }}</h4>
                <div class="flex flex-wrap gap-2">
                  <span
                    v-for="(shift, index) in schedule[day]"
                    :key="index"
                    class="px-3 py-1.5 rounded-full text-sm font-medium bg-gray-200 text-gray-800 flex items-center gap-2"
                  >
                    Shift {{ index + 1 }}: {{ shift.from || '--' }} → {{ shift.to || '--' }}
                    <span
                      v-if="shift.hasFuture"
                      class="ml-1 text-xs bg-gray-700 text-white px-2 py-0.5 rounded-full"
                    >
                      Locked
                    </span>
                  </span>
                  <span v-if="schedule[day].length === 0" class="text-gray-400 text-sm italic">No shifts</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Editable per-day panels -->
          <div class="space-y-8">
            <div
              v-for="day in weekdays"
              :key="day"
              class="bg-gray-50 hover:bg-gray-100 rounded-2xl p-6 border border-gray-200 transition"
            >
              <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-gray-800 flex items-center gap-2">
                  <span class="w-2 h-2 rounded-full bg-gray-800"></span>
                  {{ day }}
                </h3>

                <div class="flex items-center gap-3">
                  <button
                    @click="addShift(day)"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm bg-gray-200 text-gray-800 hover:bg-gray-300 transition"
                  >
                    <Plus class="w-4 h-4" />
                    Add Shift
                  </button>
                  <button
                    @click="saveDay(day)"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm bg-black text-white hover:bg-gray-800 transition"
                  >
                    <Save class="w-4 h-4" />
                    Save
                  </button>
                </div>
              </div>

              <!-- Shifts -->
              <div v-for="(shift, index) in schedule[day]" :key="index" class="mb-4">
                <!-- View mode -->
                <div
                  v-if="editingMap[day][index].mode === 'view'"
                  class="flex items-center justify-between bg-white p-4 rounded-xl border border-gray-200"
                >
                  <div class="text-sm text-gray-700">
                    <span class="font-semibold text-gray-900">From:</span> {{ shift.from || '--' }}
                    <span class="mx-2">•</span>
                    <span class="font-semibold text-gray-900">To:</span> {{ shift.to || '--' }}
                  </div>
                  <div class="flex items-center gap-3">
                    <button
                      @click="editShift(day, index)"
                      class="flex items-center gap-1 text-gray-700 hover:underline text-sm"
                    >
                      <Edit3 class="w-4 h-4" /> Edit
                    </button>
                    <button
                      @click="deleteShift(day, index)"
                      class="flex items-center gap-1 text-red-600 hover:underline text-sm"
                      :disabled="shift.hasFuture"
                    >
                      <Trash2 class="w-4 h-4" /> Delete
                    </button>
                  </div>
                </div>

                <!-- Edit mode -->
                <div
                  v-else
                  class="flex flex-wrap items-center gap-4 bg-white p-4 rounded-xl border border-gray-300"
                >
                  <div class="flex items-center gap-4">
                    <div class="flex items-center gap-2">
                      <span class="text-sm font-medium text-gray-700">From</span>
                      <flat-pickr
                        v-model="shift.from"
                        :config="timeOptions"
                        class="w-32 px-3 py-2 rounded-lg border border-gray-400 focus:border-black focus:ring focus:ring-gray-300"
                      />
                    </div>
                    <div class="flex items-center gap-2">
                      <span class="text-sm font-medium text-gray-700">To</span>
                      <flat-pickr
                        v-model="shift.to"
                        :config="timeOptions"
                        class="w-32 px-3 py-2 rounded-lg border border-gray-400 focus:border-black focus:ring focus:ring-gray-300"
                      />
                    </div>
                  </div>
                  <div class="ml-auto flex items-center gap-2">
                    <button
                      @click="saveShift(day, index)"
                      class="flex items-center gap-1 bg-black text-white px-3 py-1.5 rounded-lg text-sm hover:bg-gray-800"
                      :disabled="editingMap[day][index].saving"
                    >
                      <Save class="w-4 h-4" />
                      <span v-if="!editingMap[day][index].saving">Save</span>
                      <span v-else>Saving…</span>
                    </button>
                    <button @click="cancelEdit(day, index)" class="text-gray-600 hover:underline text-sm">Cancel</button>
                  </div>
                </div>
              </div>

              <!-- Repeat block -->
              <div
                v-if="schedule[day].length > 0 && weekdays.filter(d => d !== day && schedule[d].length === 0).length > 0"
                class="mt-4 p-4 rounded-xl bg-gray-100 border border-gray-300"
              >
                <div class="font-medium text-gray-800 mb-2">Repeat {{ day }} schedule on:</div>
                <div class="flex flex-wrap gap-3">
                  <label
                    v-for="otherDay in weekdays.filter(d => d !== day && schedule[d].length === 0)"
                    :key="otherDay"
                    class="flex items-center gap-2 px-3 py-1.5 rounded-lg border border-gray-300 bg-white cursor-pointer hover:bg-gray-100 text-sm"
                  >
                    <input type="checkbox" v-model="repeatTargets[day]" :value="otherDay" class="form-checkbox text-black" />
                    {{ otherDay }}
                  </label>
                </div>
                <button
                  @click="repeatSchedule(day)"
                  class="mt-3 flex items-center gap-1 text-sm font-medium text-gray-800 hover:underline"
                >
                  <RefreshCcw class="w-4 h-4" /> Apply to Selected Days
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>




<style scoped>
/* small tweaks (optional) */
.form-checkbox {
  width: 16px;
  height: 16px;
}

.flatpickr-time input, 
.flatpickr-time .flatpickr-am-pm {
  @apply w-14 h-8 text-center rounded-lg bg-gray-50 border border-gray-200 text-sm font-medium hover:bg-indigo-50 focus:bg-white;
}

.flatpickr-time input:focus,
.flatpickr-time .flatpickr-am-pm:focus {
  @apply outline-none ring-2 ring-indigo-400 border-indigo-500;
}

</style>
