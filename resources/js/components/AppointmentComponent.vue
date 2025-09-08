<template>
  <div class="container mt-4">
    <h3 class="mb-3">📋 Appointment List</h3>

    <!-- Doctor Delay Alert -->
    <div v-if="delayMessage" class="alert alert-warning text-center">
      <strong>⚠️ Delay:</strong> {{ delayMessage }} ({{ delayMinutes }} min)
    </div>

    <!-- Controls -->
    <div class="d-flex justify-content-end gap-2 mb-3">
      <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#newAppointmentModal">
        ➕ New Appointment
      </button>
      <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#delayModal">
        🚨 Add Doctor Delay
      </button>
    </div>

    <!-- Appointments Table -->
    <div class="table-responsive">
      <table class="table table-bordered table-hover align-middle">
        <thead class="table-dark">
          <tr>
            <th>Token</th>
            <th>Patient Name</th>
            <th>Mobile</th>
            <th>Appointment Time</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(appointment, index) in appointments" :key="appointment.token">
            <td>{{ appointment.token }}</td>
            <td>{{ appointment.name }}</td>
            <td>{{ appointment.mobile || '-' }}</td>
            <td>{{ appointment.time }}</td>
            <td>
              <span :class="{
                'badge bg-warning text-dark': appointment.status === 'Pending',
                'badge bg-success': appointment.status === 'Started',
                'badge bg-secondary': appointment.status === 'Ended'
              }">
                {{ appointment.status }}
              </span>
            </td>
            <td>
              <button
                class="btn btn-sm btn-primary me-1"
                @click="startAppointment(index)"
                :disabled="appointment.status !== 'Pending' || index !== 0"
              >
                Start
              </button>
              <button
                class="btn btn-sm btn-success me-1"
                @click="endAppointment(index)"
                :disabled="appointment.status !== 'Started'"
              >
                End
              </button>
              <button
                class="btn btn-sm btn-danger"
                @click="cancelAppointment(index)"
                :disabled="appointment.status !== 'Pending'"
              >
                Cancel
              </button>
            </td>
          </tr>
          <tr v-if="appointments.length === 0">
            <td colspan="6" class="text-center text-muted">No appointments scheduled</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- New Appointment Modal -->
    <div class="modal fade" id="newAppointmentModal" tabindex="-1" aria-labelledby="newAppointmentLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="newAppointmentLabel">New Appointment</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <label class="form-label">Patient Name</label>
            <input type="text" v-model="newForm.name" class="form-control mb-3" placeholder="John Doe" />

            <label class="form-label">Mobile Number</label>
            <input type="tel" v-model="newForm.mobile" class="form-control" placeholder="9876543210" />
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-success" @click="addAppointment" data-bs-dismiss="modal">Add</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Delay Modal -->
    <div class="modal fade" id="delayModal" tabindex="-1" aria-labelledby="delayModalLabel" aria-hidden="true">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="delayModalLabel">Doctor Delay</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <label class="form-label">Reason</label>
            <input type="text" class="form-control mb-3" v-model="delayForm.message" placeholder="Emergency case" />

            <label class="form-label">Delay Duration (minutes)</label>
            <input type="number" class="form-control" v-model.number="delayForm.minutes" min="1" />
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            <button class="btn btn-warning" @click="applyDelay" data-bs-dismiss="modal">Apply</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>


<script setup>


import {onMounted, reactive } from 'vue'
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
