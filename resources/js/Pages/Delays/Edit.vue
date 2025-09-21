<script setup>
import { ref, computed, onMounted } from 'vue'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import { Head, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { successAlert, errorAlert, confirmAlert, warningAlert } from "@/Plugins/alert.js"
import { Inertia } from '@inertiajs/inertia'

// read delay passed by controller
const pageProps = usePage()
const delayProp = pageProps.props?.delay || pageProps.props?.value?.delay || null

if (!delayProp) {
  // If page loaded without prop, user might have navigated directly.
  // Optionally, you can fetch via API here. For now show an error in console.
  console.warn('Edit page loaded without delay prop.')
}

const form = ref({
  start_date: delayProp?.start_date || '',
  end_date: delayProp?.end_date || '',
  effective_at: delayProp?.effective_at ? delayProp.effective_at.substring(11,16) : '',
  delay_minutes: delayProp?.delay_minutes ?? null,
  schedule_id: delayProp?.schedule_id ?? null,
  reason: delayProp?.reason || '',
  type: delayProp?.type || 'OPD',
  status: delayProp?.status || 'active',
})

const submitting = ref(false)
const reasonError = ref('')

const daysAffected = computed(() => {
  if (!form.value.start_date || !form.value.end_date) return 0
  const s = new Date(form.value.start_date)
  const e = new Date(form.value.end_date)
  return Math.max(0, Math.floor((e - s) / (1000*60*60*24)) + 1)
})

async function updateDelay() {
  // client-side validation
  if (!form.value.start_date || !form.value.end_date) {
    return warningAlert('Start date and end date are required.')
  }
  if (!form.value.reason || form.value.reason.trim().length < 10) {
    reasonError.value = 'Please provide a detailed reason (at least 10 characters).'
    return
  }
  reasonError.value = ''
  submitting.value = true

  try {
    const payload = { ...form.value }
    const res = await axios.put(`/delays/${delayProp.id}`, payload)
    successAlert('Delay updated.')
    // redirect back to list
    Inertia.visit(route('delays.index'))
  } catch (err) {
    const msg = err?.response?.data?.message || 'Could not update delay.'
    errorAlert(msg)
  } finally {
    submitting.value = false
  }
}

async function cancelDelay() {
  const ok = await confirmAlert('Cancel this delay?', 'This will mark the delay as cancelled and revert same-day postponed appointments.')
  if (!ok) return

  try {
    await axios.delete(`/delays/${delayProp.id}`)
    successAlert('Delay cancelled.')
    Inertia.visit(route('delays.index'))
  } catch (err) {
    errorAlert('Could not cancel delay.')
  }
}
</script>

<template>
  <Head title="Edit Delay" />

  <AuthenticatedLayout>
    <template #header>
      <h2 class="font-semibold text-xl text-gray-800 leading-tight">Edit Delay #{{ delayProp?.id }}</h2>
    </template>

    <div class="py-6">
      <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
          <div class="space-y-4">
            <div>
              <label class="block text-sm font-medium">Start date</label>
              <input v-model="form.start_date" type="date" class="mt-1 block w-full p-2 border rounded" />
            </div>

            <div>
              <label class="block text-sm font-medium">End date</label>
              <input v-model="form.end_date" type="date" class="mt-1 block w-full p-2 border rounded" />
            </div>

            <div>
              <label class="block text-sm font-medium">Reason (detailed)</label>
              <textarea v-model="form.reason" rows="5" class="mt-1 block w-full p-2 border rounded" />
              <div v-if="reasonError" class="text-rose-600 text-sm mt-1">{{ reasonError }}</div>
            </div>

            <div class="flex items-center gap-3">
              <button :disabled="submitting" @click="updateDelay" class="px-4 py-2 rounded bg-sky-600 text-white">
                {{ submitting ? 'Saving...' : 'Save changes' }}
              </button>

              <button @click="cancelDelay" class="px-4 py-2 rounded border text-rose-600">Cancel Delay</button>

              <button @click="$inertia.visit(route('delays.index'))" class="px-4 py-2 border">Back</button>
            </div>

            <div class="text-sm text-slate-500">Days affected: <strong>{{ daysAffected }}</strong></div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<style scoped>
</style>
