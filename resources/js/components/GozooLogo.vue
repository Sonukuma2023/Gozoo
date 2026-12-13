<script setup>
defineProps({
  dark: { type: Boolean, default: false },
})
</script>

<template>
  <div class="group inline-flex items-center gap-2.5 select-none">
    <div class="relative flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 via-blue-600 to-indigo-700 text-white shadow-md shadow-sky-600/25 transition-transform duration-300 group-hover:scale-105">
      <!-- Animated orbital ring -->
      <svg class="h-7 w-7" viewBox="0 0 36 36" fill="none" aria-hidden="true">
        <circle
          cx="18"
          cy="18"
          r="14"
          stroke="currentColor"
          stroke-opacity="0.28"
          stroke-width="2"
          stroke-dasharray="22 10"
          class="origin-center animate-[spin_7s_linear_infinite]"
        />
        <!-- Stylized G / Road Motion Mark -->
        <path
          d="M23.5 14.2A6.5 6.5 0 1 0 24.5 18H18.5"
          stroke="#ffffff"
          stroke-width="2.8"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
        <circle cx="24.5" cy="18" r="2" fill="#fbbf24" class="animate-pulse" />
      </svg>
    </div>

    <div>
      <span
        class="block text-lg font-extrabold tracking-tight leading-none"
        :class="dark ? 'text-white' : 'text-slate-900'"
      >
        GO<span class="text-sky-500">ZOO</span>
      </span>
      <span
        class="mt-0.5 block text-[10px] font-semibold tracking-wide"
        :class="dark ? 'text-slate-400' : 'text-slate-500'"
      >
        Mobility • Rentals • Fuel
      </span>
    </div>
  </div>
</template>
