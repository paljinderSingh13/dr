<script setup>
import { ref, defineProps } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { LayoutDashboard,
  Calendar,
  Activity,
  User,
  LogOut,
  UserCircle,
  CalendarCheck,
  CalendarX} from 'lucide-vue-next';

const props = defineProps({
  collapsed: Boolean
});

const page = usePage(); // contains route name inside page.props.ziggy
console.log('Ziggy from page.props:', page.props.ziggy.location);
console.log('Ziggy from page.props: name', page.props.ziggy.route?.name);

const routeInfo = typeof page.props.ziggy.route === 'function'
  ? page.props.ziggy.route()
  : page.props.ziggy.route;

console.log('Route info:', routeInfo);



const isActive = (routeName) => {
  return page.props.ziggy.location === routeName
}

const navItems = [
  { name: 'Dashboard', icon: LayoutDashboard, routeName: 'dashboard', href: route('dashboard') },
  { name: 'Doctor Profile', icon: UserCircle, routeName: 'profile.edit', href: route('profile.edit') },
  { name: 'Doctor Schedule', icon: Calendar, routeName: 'doctor.schedule', href: route('doctor.schedule') },
  { name: 'Appointments', icon: Activity, routeName: 'dr.appointment', href: route('dr.appointment') },
  { name: 'Dr View Appointments', icon: CalendarCheck, routeName: 'dr.view.appointment', href: route('dr.view.appointment') },
  { name: 'Postpone Schedule', icon: CalendarX, routeName: 'delays.index', href: route('delays.index') },
  { name: 'Patients', icon: User, routeName: null, href: '#' },
  { name: 'logout', icon: LogOut, routeName: null, href: route('logout') }
]

</script>

<template>
  <div class="space-y-4 px-2 py-6 flex flex-col items-center">
    <Link
      v-for="item in navItems"
      :key="item.name"
      :href="item.href"
      class="flex items-center transition-all duration-300 ease-in-out
             shadow-md hover:shadow-lg font-medium"
      :class="[
        // expanded → pill button, collapsed → circle button
        collapsed 
          ? 'w-12 h-12 justify-center rounded-full'
          : 'w-full px-4 py-3 rounded-full',
        isActive(item.href)
          ? 'bg-gradient-to-r from-cyan-400 via-sky-500 to-blue-600 text-white'
          : 'bg-white text-sky-600 hover:from-cyan-50 hover:to-sky-100'
      ]"
    >
      <!-- Icon -->
      <component :is="item.icon" class="w-5 h-5" />

      <!-- Text only visible when expanded -->
      <span
        v-if="!collapsed"
        class="ml-3 whitespace-nowrap transition-opacity duration-300"
      >
        {{ item.name }}
      </span>
    </Link>
  </div>
</template>



