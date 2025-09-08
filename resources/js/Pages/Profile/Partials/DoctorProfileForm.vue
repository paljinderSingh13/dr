<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
//import TextArea from '@/Components/TextArea.vue'; // Optional if you use a custom textarea
import { useForm, usePage } from '@inertiajs/vue3';

// Assuming doctor profile is pre-filled from props
const user = usePage().props.auth.user;

const form = useForm({
    specialist_in: user.specialist_in || '',
    education: user.education || '',
    detail: user.detail || '',
    awards: user.awards || '',
    organization: user.organization || '',
    address: user.address || '',
    state: user.state || '',
    city: user.city || '',
    phone: user.phone || '',
});
</script>

<template>
    <section>
        <header>
            <h2 class="text-lg font-medium text-gray-900">Doctor Profile</h2>
            <p class="mt-1 text-sm text-gray-600">
                Fill in your professional details.
            </p>
        </header>

        <form
            @submit.prevent="form.patch(route('profile.update'))"
            class="mt-6 space-y-6"
        >
            <div>
                <InputLabel for="specialist_in" value="Specialist In" />
                <TextInput
                    id="specialist_in"
                    v-model="form.specialist_in"
                    type="text"
                    class="mt-1 block w-full"
                    autocomplete="off"
                />
                <InputError class="mt-2" :message="form.errors.specialist_in" />
            </div>

            <div>
                <InputLabel for="education" value="Education" />
                <TextInput
                    id="education"
                    v-model="form.education"
                    type="text"
                    class="mt-1 block w-full"
                />
                <InputError class="mt-2" :message="form.errors.education" />
            </div>

            <div>
                <InputLabel for="detail" value="Detail" />
                <textarea
                    id="detail"
                    v-model="form.detail"
                    rows="4"
                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                ></textarea>
                <InputError class="mt-2" :message="form.errors.detail" />
            </div>

            <div>
                <InputLabel for="awards" value="Awards" />
                <textarea
                    id="awards"
                    v-model="form.awards"
                    rows="3"
                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                ></textarea>
                <InputError class="mt-2" :message="form.errors.awards" />
            </div>

            <div>
                <InputLabel for="organization" value="Organization: Hosiptal / Clinic Name" />
                <TextInput
                    id="organization"
                    v-model="form.organization"
                    type="text"
                    class="mt-1 block w-full"
                />
                <InputError class="mt-2" :message="form.errors.organization" />
            </div>

            <div>
                <InputLabel for="address" value="Address" />
                <textarea
                    id="address"
                    v-model="form.address"
                    rows="3"
                    class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:ring-indigo-500 focus:border-indigo-500"
                ></textarea>
                <InputError class="mt-2" :message="form.errors.address" />
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <InputLabel for="state" value="State" />
                    <TextInput
                        id="state"
                        v-model="form.state"
                        type="text"
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-2" :message="form.errors.state" />
                </div>

                <div>
                    <InputLabel for="city" value="City" />
                    <TextInput
                        id="city"
                        v-model="form.city"
                        type="text"
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-2" :message="form.errors.city" />
                </div>
            </div>

            <div>
                <InputLabel for="phone" value="Phone" />
                <TextInput
                    id="phone"
                    v-model="form.phone"
                    type="text"
                    class="mt-1 block w-full"
                />
                <InputError class="mt-2" :message="form.errors.phone" />
            </div>

            <div class="flex items-center gap-4">
                <PrimaryButton :disabled="form.processing">Save</PrimaryButton>

                <Transition
                    enter-active-class="transition ease-in-out"
                    enter-from-class="opacity-0"
                    leave-active-class="transition ease-in-out"
                    leave-to-class="opacity-0"
                >
                    <p
                        v-if="form.recentlySuccessful"
                        class="text-sm text-gray-600"
                    >
                        Saved.
                    </p>
                </Transition>
            </div>
        </form>
    </section>
</template>
