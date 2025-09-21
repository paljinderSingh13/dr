<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { successAlert, errorAlert, confirmAlert, warningAlert } from "@/Plugins/alert.js"
import { Inertia } from '@inertiajs/inertia'

// Inertia page props (rename to avoid conflict with pagination `page`)
const pageProps = usePage()

// robustly read the delays prop whether it's at pageProps.props.delays or pageProps.props.value.delays
const serverDelays =
  (pageProps.props && pageProps.props.value && pageProps.props.value.delays) ||
  (pageProps.props && pageProps.props.delays) ||
  []

const initialDelays = ref(Array.isArray(serverDelays) ? serverDelays : [])

// form state (simple reactive)
const defaultForm = () => ({
  start_date: '',
  end_date: '',
  effective_at: '',
  delay_minutes: null,
  schedule_id: null,
  reason_select: 'Traveling out of station for personal or professional reasons',
  reason: '',
  type: 'full_day',
  status: 'active'
})

const form = ref(defaultForm())

const reasons = [
  'Traveling out of station for personal or professional reasons',
  'Attending a medical conference or seminar',
  'Personal family emergency',
  'Health issue (doctor unwell / taking rest)',
  'Unexpected surgery or hospital emergency duty',
  'Clinic maintenance or technical issue',
  'Public holiday / festival closure',
  'Traffic disruption or unavoidable delay in reaching clinic',
  'Weather conditions (heavy rain, storm, etc.)',
  'Other (please specify)'
]

// Modal control
const showModal = ref(false)
const previewVisible = ref(false)
const impactedCount = ref(0)
const submitting = ref(false)

// editing state: null = create, id = editing
const editingId = ref(null)

// Cancel a delay
async function cancelDelay(delay) {
  const ok = await confirmAlert(
    'Cancel this delay?',
    'This will mark the delay as cancelled and revert same-day appointments.'
  )
  if (!ok) return

  try {
    await axios.delete(`/delays/${delay.id}`)
    // update local list — mark as cancelled
    initialDelays.value = initialDelays.value.map(d =>
      d.id === delay.id ? { ...d, status: 'cancelled' } : d
    )
    successAlert('Delay cancelled.')
  } catch (e) {
    errorAlert('Could not cancel delay.')
  }
}

// Open modal for creating new delay
function openCreateModal() {
  editingId.value = null
  form.value = defaultForm()
  previewVisible.value = false
  impactedCount.value = 0
  showModal.value = true
  // autofocus handled by browser; we can add autoFocus attribute on first input if desired
}

// Open modal for editing an existing delay (prefill form)
function openEditModal(delay) {
  editingId.value = delay.id
  // copy values from delay to form — keep keys consistent with your API
  form.value = {
    start_date: delay.start_date || '',
    end_date: delay.end_date || '',
    effective_at: delay.effective_at || '',
    delay_minutes: delay.delay_minutes ?? null,
    schedule_id: delay.schedule_id ?? null,
    // If the stored reason matches one of the options keep option, else use Other and place text into reason
    reason_select: reasons.includes(delay.reason) ? delay.reason : (delay.reason ? 'Other (please specify)' : reasons[0]),
    reason: reasons.includes(delay.reason) ? '' : (delay.reason || ''),
    type: delay.type || 'full_day',
    status: delay.status || 'active'
  }
  // Open preview for the selected dates (optional) — triggering watch will attempt preview if dates are valid
  showModal.value = true
}

// computed helpers
const daysAffected = computed(() => {
  if (!form.value.start_date || !form.value.end_date) return 0
  const s = new Date(form.value.start_date)
  const e = new Date(form.value.end_date)
  return Math.max(0, Math.floor((e - s) / (1000*60*60*24)) + 1)
})

// list & pagination (very small client-side page)
const page = ref(1)        // pagination page (kept name `page`)
const perPage = 10
const filtered = computed(() => {
  // simple order: newest first
  return [...initialDelays.value].sort((a,b) => new Date(b.created_at) - new Date(a.created_at))
})
const paged = computed(() => {
  const start = (page.value - 1) * perPage
  return filtered.value.slice(start, start + perPage)
})

// watch date range to call preview endpoint (shows impacted today appointments)
watch([() => form.value.start_date, () => form.value.end_date], async () => {
  previewVisible.value = false
  impactedCount.value = 0
  if (!form.value.start_date || !form.value.end_date) return
  if (form.value.start_date > form.value.end_date) return
  try {
    const res = await axios.get('/delays/preview', { params: { start_date: form.value.start_date, end_date: form.value.end_date } })
    impactedCount.value = res.data.impacted
    previewVisible.value = true
  } catch (err) {
    impactedCount.value = 'error'
    previewVisible.value = true
  }
})

// saveDelay handles both create and update
async function saveDelay() {
  // prepare reason
  if (form.value.reason_select !== 'Other (please specify)') {
    form.value.reason = form.value.reason_select
  } else {
    // keep typed reason in form.reason
  }

  // simple validation
  if (!form.value.start_date || !form.value.end_date || !form.value.reason) {
    return warningAlert('Please fill start date, end date and reason.')
  }
  if (form.value.start_date > form.value.end_date) {
    return warningAlert('Start date cannot be after end date.')
  }

  submitting.value = true
  try {
    const payload = { ...form.value }

    if (editingId.value) {
      // Update existing delay
      const res = await axios.put(`/delays/${editingId.value}`, payload)
      if (res?.data?.delay) {
        // replace the item in local list
        initialDelays.value = initialDelays.value.map(d => d.id === editingId.value ? res.data.delay : d)
      } else {
        // fallback: try to update fields locally
        initialDelays.value = initialDelays.value.map(d => d.id === editingId.value ? ({ ...d, ...payload }) : d)
      }
      successAlert('Delay updated.')
    } else {
      // Create new delay
      const res = await axios.post('/delays', payload)
      if (res?.data?.delay) {
        initialDelays.value.unshift(res.data.delay)
      } else if (res?.data) {
        // server might return created object elsewhere
        initialDelays.value.unshift(res.data)
      }
      successAlert('Delay created.')
    }

    // reset form & close modal
    form.value = defaultForm()
    previewVisible.value = false
    impactedCount.value = 0
    editingId.value = null
    showModal.value = false
  } catch (err) {
    // handle validation or server error
    const msg = err?.response?.data?.message || 'Could not save delay.'
    errorAlert(msg)
  } finally {
    submitting.value = false
  }
}

// keyboard handling for ESC to close modal
function onKey(e) {
  if (e.key === 'Escape' && showModal.value) {
    showModal.value = false
    editingId.value = null
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey)
})
</script>

<template>
  <Head title="Doctor Delays" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">Postpone Schedule</h2>
    </template>

    <div class="py-6">
      <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4">
          <div class="flex items-center justify-between mb-4">
            <div>
              <h3 class="text-lg font-semibold">Recent Postpone Schedule</h3>
              <p class="text-sm text-slate-500">Manage and view postponements</p>
            </div>
            <!-- Open modal button -->
            <div>
              <button @click="openCreateModal"
                      class="bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400 inline-flex items-center gap-2 px-4 py-2 rounded text-white hover:bg-sky-500 shadow">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                  <path fill-rule="evenodd" d="M10 5a1 1 0 011 1v3h3a1 1 0 110 2h-3v3a1 1 0 11-2 0v-3H6a1 1 0 110-2h3V6a1 1 0 011-1z" clip-rule="evenodd" />
                </svg>
                Postpone OPD
              </button>
            </div>
          </div>

          <!-- Delays list card -->
          <div class="bg-white border rounded shadow-sm">
            <table class="w-full table-auto">
              <thead class="bg-gradient-to-r from-sky-100 via-indigo-100 to-fuchsia-100 text-slate-700 text-sm">
                <tr>
                  <th class="p-3 text-left">#</th>
                  <th class="p-3 text-left">Range</th>
                  <th class="p-3 text-left">Reason</th>
                  <th class="p-3 text-left">Status</th>
                  <th class="p-3 text-left">Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="d in paged" :key="d.id" class="border-t">
                  <td class="p-3 text-sm">{{ d.id }}</td>
                  <td class="p-3 text-sm">{{ new Date(d.start_date).toLocaleDateString() }} — {{ new Date(d.end_date).toLocaleDateString() }}</td>
                  <td class="p-3 text-sm max-w-md break-words">{{ d.reason }}</td>
                  <td class="p-3 text-sm">{{ d.status || 'active' }}</td>
                  <td class="p-3 text-sm space-x-2">
                    <button
                        v-if="d.status !== 'cancelled'"
                        @click="openEditModal(d)"
                        class="px-2 py-1 rounded border text-sky-600"
                    >
                        Edit
                    </button>
                    <button
                        v-if="d.status !== 'cancelled'"
                        @click="cancelDelay(d)"
                        class="px-2 py-1 rounded border text-rose-600"
                    >
                        Cancel
                    </button>
                    <span v-if="d.status === 'cancelled'" class="text-slate-400 italic">Cancelled</span>
                    </td>
                </tr>

                <tr v-if="initialDelays.length === 0">
                  <td colspan="5" class="p-6 text-center text-sm text-slate-500">No delays yet</td>
                </tr>
              </tbody>
            </table>

            <div class="p-3 flex items-center justify-between text-sm text-slate-600">
              <div>Showing {{ ((page-1)*perPage)+1 }} - {{ Math.min(page*perPage, initialDelays.length) }} of {{ initialDelays.length }}</div>
              <div class="flex items-center gap-2">
                <button :disabled="page===1" @click="page--" class="px-2 py-1 border rounded">Prev</button>
                <span>Page {{ page }}</span>
                <button :disabled="page*perPage >= initialDelays.length" @click="page++" class="px-2 py-1 border rounded">Next</button>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>

   <!-- Modal + transition -->
<transition name="modal-fade" appear>
  <div v-if="showModal"
       class="fixed inset-0 z-50 flex items-center justify-center"
       aria-modal="true"
       role="dialog">

    <!-- backdrop -->
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" @click="showModal = false"></div>

    <!-- modal panel -->
    <div
      class="relative p-[2px] rounded-2xl bg-gradient-to-r from-sky-200 via-indigo-200 to-fuchsia-200 shadow-2xl w-full max-w-lg mx-4 transform-gpu modal-panel overflow-hidden"
      @click.stop
    >
      <!-- inner white panel -->
      <div class="bg-white rounded-2xl">

        <!-- Close button -->
        <button @click="showModal = false; editingId = null"
                class="absolute right-3 top-3 text-slate-500 hover:text-slate-700 transition-colors z-10">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd"
                  d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z"
                  clip-rule="evenodd" />
          </svg>
        </button>

        <!-- header -->
        <div class="bg-gradient-to-r from-sky-500 via-indigo-500 to-fuchsia-500 px-6 py-4 rounded-t-2xl">
          <h3 class="text-lg font-semibold text-white">
            {{ editingId ? 'Edit Postpone' : 'Postpone OPD' }}
          </h3>
        </div>

        <!-- body -->
        <div class="p-6 space-y-5">
          <!-- Start Date -->
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Start date</label>
            <div class="p-[1px] rounded-lg bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400">
              <input v-model="form.start_date" type="date"
                     class="w-full px-3 py-2 rounded-lg bg-white text-slate-700 focus:outline-none" />
            </div>
          </div>

          <!-- End Date -->
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">End date</label>
            <div class="p-[1px] rounded-lg bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400">
              <input v-model="form.end_date" type="date"
                     class="w-full px-3 py-2 rounded-lg bg-white text-slate-700 focus:outline-none" />
            </div>
          </div>

          <!-- Reason -->
          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Reason</label>
            <div class="p-[1px] rounded-lg bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400">
              <select v-model="form.reason_select"
                      class="w-full px-3 py-2 rounded-lg bg-white text-slate-700 focus:outline-none">
                <option v-for="r in reasons" :key="r">{{ r }}</option>
              </select>
            </div>

            <div v-if="form.reason_select === 'Other (please specify)'" class="mt-2">
              <div class="p-[1px] rounded-lg bg-gradient-to-r from-sky-400 via-indigo-400 to-fuchsia-400">
                <textarea v-model="form.reason" rows="3"
                          class="w-full px-3 py-2 rounded-lg bg-white text-slate-700 focus:outline-none"
                          placeholder="Please describe your reason in detail"></textarea>
              </div>
            </div>

            <div v-else class="text-sm text-slate-600 mt-2">
              Selected reason: <strong class="text-slate-800">{{ form.reason_select }}</strong>
            </div>
          </div>

          <!-- Preview -->
          <div v-if="previewVisible"
               class="p-4 rounded-lg bg-slate-50 border border-slate-200 text-sm text-slate-700">
            <div>Days affected: <strong>{{ daysAffected }}</strong></div>
            <div>Impacted appointments (today): <strong>{{ impactedCount }}</strong></div>
          </div>

          <!-- Footer buttons -->
          <div class="flex justify-end gap-3 pt-2">
            <button @click="showModal = false; editingId = null"
                    class="px-4 py-2 rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-100 transition">
              Cancel
            </button>
            <button :disabled="submitting"
                    @click="saveDelay"
                    class="px-5 py-2 rounded-lg bg-sky-600 text-white font-medium shadow hover:bg-sky-500 disabled:opacity-50 disabled:cursor-not-allowed transition">
              <span v-if="submitting">Saving...</span>
              <span v-else>{{ editingId ? 'Update Delay' : 'Create Delay' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</transition>

  </AuthenticatedLayout>
</template>

<style scoped>
/* Transition: fade + slight slide-up + scale for modal content */
.modal-panel {
  will-change: transform, opacity;
}

/* Entering */
.modal-fade-enter-from {
  opacity: 0;
  transform: translateY(12px) scale(0.98);
}
.modal-fade-enter-active {
  transition: all 220ms cubic-bezier(.2,.9,.2,1);
}
.modal-fade-enter-to {
  opacity: 1;
  transform: translateY(0) scale(1);
}

/* Leaving */
.modal-fade-leave-from {
  opacity: 1;
  transform: translateY(0) scale(1);
}
.modal-fade-leave-active {
  transition: all 180ms cubic-bezier(.4,.8,.2,1);
}
.modal-fade-leave-to {
  opacity: 0;
  transform: translateY(8px) scale(0.98);
}
</style>
