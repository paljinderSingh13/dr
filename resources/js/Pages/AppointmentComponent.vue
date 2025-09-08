<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';
import { Inertia } from '@inertiajs/inertia'


import {onMounted, reactive, ref } from 'vue'
import { useDoctorDelay } from '@/composables/useDoctorDelay.js'
import { useAppointmentBooking } from '@/composables/useAppointmentBooking.js'

function saveAppointmentsToStorage(appointments) {
  localStorage.setItem('appointments', JSON.stringify(appointments))
}

function loadAppointmentsFromStorage() {
  const saved = localStorage.getItem('appointments')
  return saved ? JSON.parse(saved) : []
}


const appointments = reactive([
  { token: 'A0013', name: 'John Doe 13', mobile: '9999999999', time: '01:00 PM', status: 'Pending' },
  { token: 'A002', name: 'Jane Smith', mobile: '8888888888', time: '01:15 PM',  status: 'Pending' },
  { token: 'A003', name: 'John Doe 1', mobile: '9999999999', time: '01:30 PM', status: 'Pending' },
  { token: 'A004', name: 'Jane Smit1', mobile: '8888888888', time: '01:45 PM', status: 'Pending' },
  { token: 'A005', name: 'John Doew', mobile: '9999999999', time: '02:00 AM', status: 'Pending' },
  { token: 'A006', name: 'Jane Smitwh', mobile: '8888888888', time: '02:15 AM', status: 'Pending' },
])

onMounted(() => {
  // const saved = loadAppointmentsFromStorage()
  // if (Array.isArray(saved)) {
  //   appointments.splice(0, appointments.length, ...saved)
  // }

  adjustAppointmentTimesIfNeeded()
  scheduleAdjustmentForFirstAppointment()
})

// onMounted(() => {
//   const saved = loadAppointmentsFromStorage()
//   if (Array.isArray(saved)) {
//     appointments.push(...saved)
//     }

//     adjustAppointmentTimesIfNeeded();
// })

const {
  delayMinutes,
  delayMessage,
  delayForm,
  applyDelay
} = useDoctorDelay(appointments)

const {
  newForm,
  addAppointment
} = useAppointmentBooking(appointments)

const startAppointment = (index) => {
  appointments[index].status = 'Started'
  saveAppointmentsToStorage(appointments)
}

const endAppointment = (index) => {
  if (appointments[index].status === 'Started') {
    appointments.splice(index, 1);

    if (appointments.length > 0) {
      // Set next appointment to current time
      const now = new Date();
      appointments[0].time = formatTo12Hour(now);

      // Adjust following appointments by 15 minutes each
      for (let i = 1; i < appointments.length; i++) {
        const prev = parseToDate(appointments[i - 1].time);
        const newTime = new Date(prev.getTime() + 15 * 60000);
        appointments[i].time = formatTo12Hour(newTime);
      }
    }
  }
  saveAppointmentsToStorage(appointments)
};



function scheduleAdjustmentForFirstAppointment() {
  if (appointments.length === 0) return;

  const first = appointments[0];
  if (first.status !== 'Pending') return;

  const now = new Date();
  const appointmentTime = parseToDate(first.time);

  // Target time is appointment time + 1 minute
  const targetTime = new Date(appointmentTime.getTime());
  targetTime.setMinutes(targetTime.getMinutes() + 1);
  targetTime.setSeconds(0);
  targetTime.setMilliseconds(0);

  console.log('appointmentTime, targetTime',appointmentTime, targetTime);

  const delay = targetTime - now;
  console.log('delay',delay);
  
 ///nsole.log(`Waiting ${delay}ms until ${targetTime.toLocaleTimeString()}`);
  if (delay <= 0) {
    // Already at or past the target time
    adjustAppointmentTimesIfNeeded();
   //cheduleAdjustmentForFirstAppointment(); // Schedule again for next appointment
    console.log('Triggered immediately at or after target time');
    setTimeout(() => {
     //djustAppointmentTimesIfNeeded();
      console.log('Triggered by setTimeout at', new Date().toLocaleTimeString());
      scheduleAdjustmentForFirstAppointment(); // Repeat for next appointment
    }, 60000);
  } else {
    console.log(`Waiting ${delay}ms until ${targetTime.toLocaleTimeString()}`);
    setTimeout(() => {
      adjustAppointmentTimesIfNeeded();
      console.log('Triggered by setTimeout at', new Date().toLocaleTimeString());
      scheduleAdjustmentForFirstAppointment(); // Repeat for next appointment
    }, delay);
  }
}




function adjustAppointmentTimesIfNeeded() {
  console.log('adjustAppointmentTimesIfNeeded');
  if (appointments.length === 0) return

  const now = new Date()
  const first = appointments[0]

  // Only adjust if first appointment is pending and its time is in the past
  if (
    first.status === 'Pending' &&
    parseToDate(first.time) < now
  ) {
    for (let i = 0; i < appointments.length; i++) {
      const updatedTime = new Date(now.getTime() + i * 15 * 60000)
      appointments[i].time = formatTo12Hour(updatedTime)
    }
    saveAppointmentsToStorage(appointments)
  }
}



// Converts a Date object to 12-hour format with AM/PM
function formatTo12Hour(date) {
  return date.toLocaleTimeString([], {
    hour: '2-digit',
    minute: '2-digit',
    hour12: true
  });
}

// Parses 12-hour time string like "10:15 AM" to Date object
function parseToDate(timeStr) {
  const [time, modifier] = timeStr.split(' ');
  let [hours, minutes] = time.split(':').map(Number);

  if (modifier === 'PM' && hours < 12) hours += 12;
  if (modifier === 'AM' && hours === 12) hours = 0;

  const date = new Date();
  date.setHours(hours);
  date.setMinutes(minutes);
  date.setSeconds(0);
  date.setMilliseconds(0);
  return date;
}


const cancelAppointment = (index) => {
  appointments.splice(index, 1)
  saveAppointmentsToStorage(appointments)
}

const showNewAppointmentModal = ref(false)
const showDelayModal = ref(false)

function closeNewModal() {
  showNewAppointmentModal.value = false
}


// function convertTo24Hour(timeStr) {
//   const [time, modifier] = timeStr.split(' ')
//   let [hours, minutes] = time.split(':').map(Number)
//   if (modifier === 'PM' && hours < 12) hours += 12
//   if (modifier === 'AM' && hours === 12) hours = 0
//   return `${String(hours).padStart(2, '0')}:${minutes}`
// }
</script>

<style scoped>
.container {
  max-width: 960px;
}
</style>



 <template>
  <Head title="Profile" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="text-2xl font-bold text-gray-800">Doctor Schedule</h2>
    </template>

    <div class="max-w-7xl mx-auto p-4">
      <h3 class="text-xl font-semibold mb-4">📋 Appointment List</h3>

      <!-- Doctor Delay Alert -->
      <div v-if="delayMessage" class="bg-yellow-100 border border-yellow-400 text-yellow-700 px-4 py-3 rounded mb-4 text-center">
        <strong>⚠️ Delay:</strong> {{ delayMessage }} ({{ delayMinutes }} min)
      </div>

      <!-- Controls -->
      <div class="flex justify-end gap-2 mb-4">
              <button class="bg-green-600 hover:bg-green-700 px-4 py-2 rounded"
              @click="showNewAppointmentModal = true">
                ➕ New Appointment
          </button>

          <button class="bg-yellow-500 hover:bg-yellow-600  px-4 py-2 rounded"
                  @click="showDelayModal = true">
            🚨 Add Doctor Delay
          </button>

      </div>

      <!-- Appointments Table -->
      <div class="overflow-x-auto">
        <table class="min-w-full bg-white border rounded shadow">
          <thead class="bg-gray-800 text-white">
            <tr>
              <th class="px-4 py-2 text-left">Token</th>
              <th class="px-4 py-2 text-left">Patient Name</th>
              <th class="px-4 py-2 text-left">Mobile</th>
              <th class="px-4 py-2 text-left">Appointment Time</th>
              <th class="px-4 py-2 text-left">Status</th>
              <th class="px-4 py-2 text-left">Actions</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(appointment, index) in appointments" :key="appointment.token" class="border-t">
              <td class="px-4 py-2">{{ appointment.token }}</td>
              <td class="px-4 py-2">{{ appointment.name }}</td>
              <td class="px-4 py-2">{{ appointment.mobile || '-' }}</td>
              <td class="px-4 py-2">{{ appointment.time }}</td>
              <td class="px-4 py-2">
                <span :class="{
                  'bg-yellow-300 text-yellow-900 px-2 py-1 rounded': appointment.status === 'Pending',
                  'bg-green-500 text-white px-2 py-1 rounded': appointment.status === 'Started',
                  'bg-gray-400 text-white px-2 py-1 rounded': appointment.status === 'Ended'
                }">
                  {{ appointment.status }}
                </span>
              </td>
              <td class="px-4 py-2 space-x-1">
                <button
                  class="bg-blue-500 hover:bg-blue-600 text-white text-sm px-3 py-1 rounded"
                  @click="startAppointment(index)"
                  :disabled="appointment.status !== 'Pending' || index !== 0"
                >
                  Start
                </button>
                <button
                  class="bg-green-600 hover:bg-green-700 text-white text-sm px-3 py-1 rounded"
                  @click="endAppointment(index)"
                  :disabled="appointment.status !== 'Started'"
                >
                  End
                </button>
                <button
                  class="bg-red-500 hover:bg-red-600 text-white text-sm px-3 py-1 rounded"
                  @click="cancelAppointment(index)"
                  :disabled="appointment.status !== 'Pending'"
                >
                  Cancel
                </button>
              </td>
            </tr>
            <tr v-if="appointments.length === 0">
              <td colspan="6" class="text-center text-gray-500 px-4 py-3">No appointments scheduled</td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- New Appointment Modal -->
        <div v-if="showNewAppointmentModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
          <div class="bg-white rounded-lg w-full max-w-md p-6 text-gray-800">
            <h5 class="text-lg font-bold mb-4">New Appointment</h5>

            <label class="block mb-2 font-medium">Patient Name</label>
            <input type="text" v-model="newForm.name"
                  class="w-full border rounded px-3 py-2 mb-4" placeholder="John Doe" />

            <label class="block mb-2 font-medium">Mobile Number</label>
            <input type="tel" v-model="newForm.mobile"
                  class="w-full border rounded px-3 py-2" placeholder="9876543210" />

            <div class="flex justify-end mt-6 gap-2">
              <button class="bg-gray-500 text-white px-4 py-2 rounded" @click="closeNewModal">Cancel</button>
              <button class="bg-green-600 text-white px-4 py-2 rounded"
                      @click="() => { addAppointment(); closeNewModal() }">Add</button>
            </div>
          </div>
        </div>



      <!-- Delay Modal -->
        <div v-if="showDelayModal"
          class="fixed inset-0 z-50 flex items-center justify-center bg-black/50">
          <div class="bg-white rounded-lg w-full max-w-md p-6 text-gray-800">
            <h5 class="text-lg font-bold mb-4">Doctor Delay</h5>

            <label class="block mb-2 font-medium">Reason</label>
            <input type="text" v-model="delayForm.message"
                  class="w-full border rounded px-3 py-2 mb-4" placeholder="Emergency case" />

            <label class="block mb-2 font-medium">Delay Duration (minutes)</label>
            <input type="number" v-model.number="delayForm.minutes"
                  class="w-full border rounded px-3 py-2" min="1" />

            <div class="flex justify-end mt-6 gap-2">
              <button class="bg-gray-500 text-white px-4 py-2 rounded" @click="showDelayModal = false">Cancel</button>
              <button class="bg-yellow-500 text-white px-4 py-2 rounded"
                      @click="() => { applyDelay(); showDelayModal = false }">Apply</button>
            </div>
          </div>
      </div>










     
    </div>
  </AuthenticatedLayout>
</template>



