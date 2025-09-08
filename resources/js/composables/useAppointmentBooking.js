import { reactive } from 'vue'


function saveAppointmentsToStorage(appointments) {
  localStorage.setItem('appointments', JSON.stringify(appointments))
}



export function useAppointmentBooking(appointments) {
  const newForm = reactive({
    name: '',
    mobile: ''
  })

  function addAppointment() {
    if (!newForm.name || !newForm.mobile) {
      alert('Please fill in all fields')
      return
    }

    const last = appointments[appointments.length - 1]
    const lastTime = last ? last.time : getCurrentTime()

    const newToken = `A${String(appointments.length + 1).padStart(3, '0')}`
    const newTime = addMinutes(lastTime, 15)

    appointments.push({
      token: newToken,
      name: newForm.name,
      mobile: newForm.mobile,
      time: newTime,
      status: 'Pending'
    })

    saveAppointmentsToStorage(appointments)

    // Reset form
    newForm.name = ''
    newForm.mobile = ''
  }

  // function getCurrentTime() {
  //   return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true })
  // }

  function getCurrentTime() {
      return new Date().toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: true
      })
}

function convertTo24Hour(timeStr) {
  const parts = timeStr.trim().split(' ')
  if (parts.length !== 2) {
    console.warn('Invalid time format:', timeStr)
    return '00:00'
  }

  const [time, modifier] = parts
  let [hours, minutes] = time.split(':').map(Number)
  if (modifier === 'PM' && hours < 12) hours += 12
  if (modifier === 'AM' && hours === 12) hours = 0
  return `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}`
}


  // function convertTo24Hour(timeStr) {
  //   const [time, modifier] = timeStr.split(' ')
  //   let [hours, minutes] = time.split(':').map(Number)
  //   if (modifier === 'PM' && hours < 12) hours += 12
  //   if (modifier === 'AM' && hours === 12) hours = 0
  //   return `${String(hours).padStart(2, '0')}:${minutes}`
  // }

  function addMinutes(timeStr, minutesToAdd) {
    const date = new Date(`1970-01-01T${convertTo24Hour(timeStr)}:00`)
    date.setMinutes(date.getMinutes() + minutesToAdd)
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true })
  }

  return {
    newForm,
    addAppointment
  }
}
