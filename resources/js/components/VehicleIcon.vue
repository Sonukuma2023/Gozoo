<script setup>
defineProps({
  type: {
    type: String,
    default: 'car',
  },
  sizeClass: {
    type: String,
    default: 'h-5 w-5',
  },
})
</script>

<template>
  <!-- Bike / Motorcycle Icon -->
  <svg
    v-if="type === 'bike' || type === 'bicycle'"
    :class="sizeClass"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.9"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <circle cx="5.5" cy="17" r="3.2" />
    <circle cx="18.5" cy="17" r="3.2" />
    <path d="M5.5 17H10l3.2-6H16l2.5 6" />
    <path d="M10 11h3.5l2-3.5H18" />
    <path d="M7.5 11.5 10 14" />
  </svg>

  <!-- Mini Truck (Compact Pickup / Tempo) Icon -->
  <svg
    v-else-if="type === 'minitruck'"
    :class="sizeClass"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.9"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path d="M2 13h10V7H3.5A1.5 1.5 0 0 0 2 8.5V13Z" />
    <path d="M12 9h4.8a2 2 0 0 1 1.7 1l2.1 3.4A1.5 1.5 0 0 1 21 14.3V17h-2" />
    <path d="M2 13v4h3" />
    <path d="M9 17h6" />
    <circle cx="7" cy="17.5" r="2.2" />
    <circle cx="17" cy="17.5" r="2.2" />
  </svg>

  <!-- Big Truck (Heavy Freight Lorry / Semi) Icon -->
  <svg
    v-else-if="type === 'bigtruck'"
    :class="sizeClass"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.9"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <rect x="1.5" y="5" width="13.5" height="10.5" rx="1.5" />
    <path d="M15 8.5h4.2a1.8 1.8 0 0 1 1.6 1l1.5 3.1a1.5 1.5 0 0 1 .2.7V16a1 1 0 0 1-1 1h-1.8" />
    <path d="M1.5 15.5V17h2.8" />
    <path d="M8.7 17h6.6" />
    <circle cx="6.2" cy="17.5" r="2.2" />
    <circle cx="11.5" cy="17.5" r="2.2" />
    <circle cx="18" cy="17.5" r="2.2" />
  </svg>

  <!-- Car (Default) Icon -->
  <svg
    v-else
    :class="sizeClass"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.9"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path d="M5 11 7.2 5.8A2 2 0 0 1 9 4.5h6a2 2 0 0 1 1.8 1.3L19 11" />
    <path d="M3 12.5A2.5 2.5 0 0 1 5.5 10h13A2.5 2.5 0 0 1 21 12.5V16a1 1 0 0 1-1 1h-1.2" />
    <path d="M5.2 17H4a1 1 0 0 1-1-1v-3.5" />
    <path d="M9.2 17h5.6" />
    <circle cx="7.2" cy="17" r="2" />
    <circle cx="16.8" cy="17" r="2" />
  </svg>
</template>
