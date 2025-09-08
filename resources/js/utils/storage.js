function saveAppointmentsToStorage(appointments) {
  localStorage.setItem('appointments', JSON.stringify(appointments))
}

function loadAppointmentsFromStorage() {
  const saved = localStorage.getItem('appointments')
  return saved ? JSON.parse(saved) : []
}
