<script setup>
import { useForm } from '@inertiajs/vue3'
import { onMounted } from 'vue';
import axios from 'axios'
const props = defineProps({
  appointment_id: {
    type: Number,
    required: true
  }
});

const emit = defineEmits(['close', 'saved'])

const symptomsList = ['Cough', 'Cold', 'Headache', 'Body Pain', 'Breathlessness']

const form = useForm({
  id:'',
  appointment_id: '',
  age: '',
  gender: '',
  bp: '',
  weight: '',
  fever: '',
  selectedSymptoms: []
})

onMounted(async () => {
  
  form.appointment_id = props.appointment_id;
 
  try {
    const response = await axios.get(route('patient.detail.show', props.appointment_id))
 
    if (response.data.data) {
      const patient = response.data.data
      // Prefill form
      form.id = patient.id || ''
      form.age = patient.age || ''
      form.gender = patient.gender || ''
      form.weight = patient.weight || ''
      form.bp = patient.bp || ''
      form.fever = patient.fever || ''
      form.selectedSymptoms = patient.additional_info || []
    }
  } catch (err) {
    
    console.log("No existing patient details found, starting fresh")
  }
});
// const submit = () => {
//   form.post(route('appointments.store'), {
//     onSuccess: () => {
//       closeModal()
//       form.reset()
//     },
//   })
// }

const submit = () => {
  if (form.id) {
    alert('update')
    // update existing
    form.put(route('patient.detail.update', form.id), {
      onSuccess: () => {
        form.reset()
        emit('saved')
        emit('close')
      }
    })
  } else {
        form.post(route('patient.detail.store'), {
          onSuccess: () => {
            form.reset()
            emit('saved')
            emit('close')
          }
        })
      }
}
</script>

<template>
  <div class="p-6 bg-white rounded-lg shadow-md max-w-md mx-auto">
    <h2 class="text-lg font-semibold mb-4">Patient Details {{ appointmentId }}</h2>

    <form @submit.prevent="submit" class="space-y-4">
      <div>
        <label>Age</label>
        <input type="number" v-model="form.age" class="input" />
      </div>

      <div>
        <label>Gender</label>
        <select v-model="form.gender" class="input">
          <option value="">Select</option>
          <option>Male</option>
          <option>Female</option>
          <option>Other</option>
        </select>
      </div>
       <div>
        <label>Weight (kg)</label>
        <input type="number" v-model="form.weight" class="input" />
      </div>

      <div>
        <label>Blood Pressure</label>
        <input type="text" v-model="form.bp" class="input" />
      </div>

     

      <div>
        <label>Fever (°F)</label>
        <input type="number" v-model="form.fever" class="input" />
      </div>
      <div class="mb-4">
    <label class="font-semibold block mb-1">Symptoms</label>
    <div class="flex flex-wrap gap-4">
      <label v-for="symptom in symptomsList" :key="symptom" class="flex items-center gap-2">
        <input
          type="checkbox"
          :value="symptom"
          v-model="form.selectedSymptoms"
          class="form-checkbox"
        />
        {{ symptom }}
      </label>
    </div>
  </div>

      <div class="flex justify-end gap-2">
        <button type="button" @click="$emit('close')" class="btn-secondary">Cancel</button>
       
        <button type="submit" class="btn-primary"> {{ form.id ? 'Update' : 'Save' }} </button>
      </div>
    </form>
  </div>
</template>

<style scoped>
.input {
  width: 100%;
  padding: 0.5rem;
  border: 1px solid #ccc;
  border-radius: 6px;
}
.btn-primary {
  background-color: #2563eb;
  color: white;
  padding: 0.5rem 1rem;
  border-radius: 6px;
}
.btn-secondary {
  background-color: #e5e7eb;
  padding: 0.5rem 1rem;
  border-radius: 6px;
}
</style>
