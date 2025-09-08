import { ref, reactive } from 'vue'

export function useDoctorDelay(appointments) {
  const delayMinutes = ref(0)
  const delayMessage = ref('')
  const delayForm = reactive({
    minutes: 0,
    message: '',
  })

  const applyDelay = () => {
    if (!delayForm.minutes || !delayForm.message) return

    delayMinutes.value += delayForm.minutes
    delayMessage.value = delayForm.message

    const firstPending = appointments.findIndex(a => a.status === 'Pending')
    if (firstPending !== -1) {
      appointments[firstPending].time = addMinutes(getCurrentTime(), delayMinutes.value)

      for (let i = firstPending + 1; i < appointments.length; i++) {
        if (appointments[i].status === 'Pending') {
          appointments[i].time = addMinutes(appointments[i - 1].time, 15)
        }
      }
    }

    delayForm.minutes = 0
    delayForm.message = ''
  }

  function getCurrentTime() {
    return new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true })
  }

  function convertTo24Hour(timeStr) {
    const [time, modifier] = timeStr.split(' ')
    let [hours, minutes] = time.split(':').map(Number)
    if (modifier === 'PM' && hours < 12) hours += 12
    if (modifier === 'AM' && hours === 12) hours = 0
    return `${String(hours).padStart(2, '0')}:${minutes}`
  }

  function addMinutes(timeStr, minutesToAdd) {
    const date = new Date(`1970-01-01T${convertTo24Hour(timeStr)}:00`)
    date.setMinutes(date.getMinutes() + minutesToAdd)
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: true })
  }

  return {
    delayMinutes,
    delayMessage,
    delayForm,
    applyDelay,
  }
}
