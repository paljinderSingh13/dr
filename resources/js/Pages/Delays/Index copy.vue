<template>
  <div class="p-6 max-w-6xl mx-auto">
    <div class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-3xl font-extrabold text-slate-800">Doctor Delays</h1>
        <p class="text-sm text-slate-500 mt-1">Manage your OPD postponements. Future days are automatically marked unavailable for patients.</p>
      </div>

      <div class="flex items-center gap-3">
        <button @click="goToCreate" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg shadow-sm bg-sky-600 text-white hover:bg-sky-700">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
          New Delay
        </button>

        <div class="bg-white border rounded-lg p-2 flex items-center gap-2">
          <input v-model="filters.q" @input="applyFilters" placeholder="Search reason or type..." class="w-60 px-3 py-2 text-sm bg-transparent outline-none" />
          <select v-model="filters.status" @change="applyFilters" class="text-sm px-2 py-2 border rounded">
            <option value="">All status</option>
            <option value="active">Active</option>
            <option value="pending">Pending</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
      <div class="col-span-2">
        <div class="bg-white border rounded-lg shadow-sm overflow-hidden">
          <table class="w-full table-auto">
            <thead class="bg-slate-50">
              <tr class="text-left text-sm text-slate-600">
                <th class="px-4 py-3">#</th>
                <th class="px-4 py-3">Range</th>
                <th class="px-4 py-3">Type</th>
                <th class="px-4 py-3">Reason</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Actions</th>
              </tr>
            </thead>

            <tbody class="text-sm text-slate-700">
              <tr v-for="d in pagedDelays" :key="d.id" class="border-t hover:bg-slate-50">
                <td class="px-4 py-3 font-medium">{{ d.id }}</td>
                <td class="px-4 py-3">
                  <div>{{ formatDate(d.start_date) }}<span class="text-slate-400"> — </span>{{ formatDate(d.end_date) }}</div>
                  <div class="text-xs text-slate-400 mt-1">{{ dayRangeLabel(d) }}</div>
                </td>
                <td class="px-4 py-3 capitalize">{{ d.type || 'OPD' }}</td>
                <td class="px-4 py-3 truncate max-w-[280px]" :title="d.reason">{{ d.reason }}</td>
                <td class="px-4 py-3">
                  <span :class="statusBadgeClass(d.status)">{{ d.status || 'active' }}</span>
                </td>
                <td class="px-4 py-3 flex items-center gap-2">
                  <button @click="goToEdit(d.id)" class="px-3 py-1 rounded border text-sm">Edit</button>

                  <button v-if="d.status !== 'cancelled'" @click="confirmCancel(d)" class="px-3 py-1 rounded border text-sm text-rose-600">Cancel</button>

                  <button @click="viewDetails(d)" class="px-3 py-1 rounded border text-sm">Details</button>
                </td>
              </tr>

              <tr v-if="filtered.length === 0">
                <td colspan="6" class="p-6 text-center text-slate-500">No delays found.</td>
              </tr>
            </tbody>
          </table>

          <div class="flex items-center justify-between px-4 py-3 bg-slate-50">
            <div class="text-sm text-slate-600">Showing {{ startIndex }} - {{ endIndex }} of {{ filtered.length }}</div>
            <div class="flex items-center gap-2">
              <button :disabled="page === 1" @click="page = Math.max(1, page - 1)" class="px-3 py-1 border rounded">Prev</button>
              <span class="text-sm">Page {{ page }}</span>
              <button :disabled="endIndex >= filtered.length" @click="page = page + 1" class="px-3 py-1 border rounded">Next</button>
            </div>
          </div>
        </div>
      </div>

      <aside class="bg-white border rounded-lg shadow-sm p-4">
        <h3 class="text-lg font-semibold mb-3">Summary</h3>
        <div class="space-y-3 text-sm text-slate-700">
          <div class="flex justify-between"><span>Total delays</span><strong>{{ delays.length }}</strong></div>
          <div class="flex justify-between"><span>Active</span><strong>{{ filtered.filter(d => d.status === 'active').length }}</strong></div>
          <div class="flex justify-between"><span>Pending</span><strong>{{ filtered.filter(d => d.status === 'pending').length }}</strong></div>
          <div class="flex justify-between"><span>Cancelled</span><strong>{{ filtered.filter(d => d.status === 'cancelled').length }}</strong></div>

          <div class="pt-3 border-t mt-3">
            <div class="text-xs text-slate-500">Help</div>
            <div class="text-sm text-slate-600 mt-1">Create a delay to make future OPD days unavailable to patients. If the range includes today, existing today appointments will be postponed automatically.</div>
          </div>
        </div>
      </aside>
    </div>

    <!-- Details drawer / modal -->
    <transition name="fade">
      <div v-if="selected" class="fixed inset-0 bg-black/40 z-40 flex items-end lg:items-center justify-center">
        <div class="bg-white rounded-t-lg lg:rounded-lg w-full lg:w-3/5 max-h-[80vh] overflow-auto p-6 z-50">
          <div class="flex items-start justify-between">
            <div>
              <h2 class="text-xl font-bold">Delay #{{ selected.id }}</h2>
              <div class="text-sm text-slate-500">{{ formatDate(selected.start_date) }} — {{ formatDate(selected.end_date) }}</div>
            </div>
            <button @click="selected = null" class="text-slate-400">Close</button>
          </div>

          <div class="mt-4 space-y-4 text-sm text-slate-700">
            <div><strong>Type: </strong>{{ selected.type || 'OPD' }}</div>
            <div><strong>Reason: </strong>{{ selected.reason }}</div>
            <div><strong>Status: </strong><span :class="statusBadgeClass(selected.status)">{{ selected.status }}</span></div>
            <div><strong>Effective at: </strong>{{ selected.effective_at ? formatDateTime(selected.effective_at) : '—' }}</div>
            <div><strong>Delay minutes: </strong>{{ selected.delay_minutes ?? '—' }}</div>
          </div>

          <div class="mt-6 flex justify-end gap-3">
            <button @click="selected = null" class="px-4 py-2 border rounded">Close</button>
            <button v-if="selected.status !== 'cancelled'" @click="confirmCancel(selected)" class="px-4 py-2 rounded bg-rose-600 text-white">Cancel Delay</button>
          </div>
        </div>
      </div>
    </transition>

    <!-- Cancel confirmation modal -->
    <div v-if="confirming" class="fixed inset-0 z-50 grid place-items-center bg-black/40">
      <div class="bg-white rounded-lg p-6 w-full max-w-md">
        <h3 class="text-lg font-semibold">Cancel delay?</h3>
        <p class="text-sm text-slate-600 mt-2">This will mark the delay as cancelled and revert any same-day postponed appointments. This action cannot be undone.</p>

        <div class="mt-4 flex justify-end gap-3">
          <button @click="confirming = null" class="px-3 py-2 border rounded">No, keep</button>
          <button @click="cancelConfirmed" class="px-3 py-2 rounded bg-rose-600 text-white">Yes, cancel</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Inertia } from '@inertiajs/inertia';

const props = defineProps({
  delays: { type: Array, default: () => [] }
});

const delays = ref(props.delays || []);
const filters = ref({ q: '', status: '' });
const page = ref(1);
const perPage = 10;

const selected = ref(null);
const confirming = ref(null);

const filtered = computed(() => {
  let out = [...delays.value];
  if (filters.value.q) {
    const q = filters.value.q.toLowerCase();
    out = out.filter(d => (d.reason || '').toLowerCase().includes(q) || (d.type || '').toLowerCase().includes(q));
  }
  if (filters.value.status) {
    out = out.filter(d => (d.status || 'active') === filters.value.status);
  }
  // sort by start_date desc then created_at
  out.sort((a, b) => (new Date(b.start_date) - new Date(a.start_date)) || (new Date(b.created_at) - new Date(a.created_at)));
  return out;
});

const startIndex = computed(() => (page.value - 1) * perPage + 1);
const endIndex = computed(() => Math.min(page.value * perPage, filtered.value.length));
const pagedDelays = computed(() => filtered.value.slice((page.value - 1) * perPage, page.value * perPage));

watch([() => filters.value.q, () => filters.value.status], () => { page.value = 1; });

function applyFilters() { page.value = 1; }

function formatDate(d) {
  if (!d) return '—';
  try {
    return new Date(d).toLocaleDateString();
  } catch (e) { return d; }
}

function formatDateTime(dt) {
  if (!dt) return '—';
  try {
    return new Date(dt).toLocaleString();
  } catch (e) { return dt; }
}

function dayRangeLabel(d) {
  const today = new Date();
  const s = new Date(d.start_date);
  const e = new Date(d.end_date);
  if (s.toDateString() === today.toDateString() && e.toDateString() === today.toDateString()) return 'Today';
  if (s > today) return 'Future only';
  if (s <= today && e >= today) return 'Includes today';
  return '';
}

function statusBadgeClass(status) {
  const s = (status || 'active');
  const base = 'inline-flex items-center px-2 py-0.5 rounded text-xs font-medium';
  if (s === 'active') return base + ' bg-emerald-100 text-emerald-800';
  if (s === 'pending') return base + ' bg-amber-100 text-amber-800';
  if (s === 'cancelled') return base + ' bg-rose-100 text-rose-800';
  return base + ' bg-slate-100 text-slate-800';
}

function goToCreate() {
  Inertia.visit(route('delays.create'));
}

function goToEdit(id) {
  Inertia.visit(route('delays.edit', { id }));
}

function viewDetails(d) {
  selected.value = d;
}

function confirmCancel(d) {
  confirming.value = d;
}

async function cancelConfirmed() {
  const d = confirming.value;
  if (!d) return;
  try {
    await Inertia.delete(`/doctor-delays/${d.id}`, {
      onSuccess: (page) => {
        // remove local copy to reflect change immediately
        delays.value = delays.value.map(x => x.id === d.id ? { ...x, status: 'cancelled' } : x);
        confirming.value = null;
        selected.value = null;
      }
    });
  } catch (e) {
    console.error(e);
    alert('Could not cancel.');
  }
}
</script>
