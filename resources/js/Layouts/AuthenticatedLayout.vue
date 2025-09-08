<script setup>
import { ref } from 'vue';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import SidebarItem from '@/Components/SidebarItem.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import { Link, usePage  } from '@inertiajs/vue3';


const sidebarOpen = ref(true); // Sidebar toggle
</script>

<template>
  <div class="min-h-screen flex bg-gray-100">

    
    <!-- Sidebar -->
    <aside
      :class="[
        'bg-[#0A1128] text-white flex flex-col transition-all duration-300 ease-in-out bg-primary',
        sidebarOpen ? 'w-64' : 'w-16'
      ]"
    >
      <!-- Top Bar: Logo + Collapse Button -->
      <div class="flex items-center justify-between px-4 h-16 border-b border-blue-900">
        <Link :href="route('dashboard')" class="flex items-center space-x-2 overflow-hidden">
          <svg class="w-6 h-6 text-blue-400" fill="currentColor" viewBox="0 0 24 24">
            <path d="M3 13h2v-2H3v2zm4 0h14v-2H7v2z" />
          </svg>
          <span v-if="sidebarOpen" class="text-xl font-bold">Designer</span>
        </Link>
        <button @click="sidebarOpen = !sidebarOpen" class="text-white focus:outline-none">
          <svg v-if="sidebarOpen" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
          <svg v-else class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>
      </div>

      <!-- User Dropdown -->
      <!-- <div v-if="sidebarOpen" class="px-4 py-3 border-t border-blue-900">
        <Dropdown align="right" width="48" content-classes="origin-top-right absolute mt-2 right-0 rounded-md shadow-lg z-50 bg-white text-gray-700">
          <template #trigger>
            <button type="button" class="w-full flex items-center justify-between px-2 py-1 text-sm font-medium text-white hover:text-blue-300">
              {{ $page.props.auth.user.name }}
              <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.586l3.71-3.354a.75.75 0 111.04 1.08l-4 3.61a.75.75 0 01-1.04 0l-4-3.61a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
              </svg>
            </button>
          </template>
          <template #content>
            <DropdownLink :href="route('profile.edit')">Profile</DropdownLink>
            <DropdownLink :href="route('logout')" method="post" as="button">Log Out</DropdownLink>
          </template>
        </Dropdown>
      </div> -->

      <!-- Sidebar Items -->
      <nav class="flex flex-col mt-4 px-2 text-sm flex-1 overflow-y-auto">
        <SidebarItem :collapsed="!sidebarOpen" />
      </nav>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col">
      <!-- Mobile Header with Toggle -->
      <div class="bg-white shadow md:hidden flex items-center justify-between px-4 h-16">
        <button @click="sidebarOpen = !sidebarOpen" class="text-gray-800">
          <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>
        <h1 class="font-bold text-lg">Doctor Schedule</h1>
      </div>

      <header v-if="$slots.header" class="bg-white shadow hidden md:block">
        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
          <slot name="header" />
        </div>
      </header>

      <main class="flex-1 p-4">
        <slot />
      </main>
    </div>
  </div>
</template>
