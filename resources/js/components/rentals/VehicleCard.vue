<script setup>
import { RouterLink } from 'vue-router'
import { Bike, Car, Fuel, MapPin, ShieldCheck, Star, Users } from 'lucide-vue-next'

defineProps({
  vehicle: { type: Object, required: true },
})
</script>

<template>
  <div class="flex flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
    <div class="relative h-44 bg-slate-100">
      <img
        v-if="vehicle.images?.length"
        :src="vehicle.images[0].image_path"
        :alt="`${vehicle.brand} ${vehicle.model}`"
        class="h-full w-full object-cover"
      />
      <div v-else class="flex h-full items-center justify-center text-slate-400">
        <component :is="vehicle.vehicle_type === 'bike' ? Bike : Car" class="h-14 w-14" />
      </div>
      <span class="absolute top-3 left-3 rounded-full bg-slate-900/80 px-2.5 py-1 text-[11px] font-bold uppercase text-white">
        {{ vehicle.vehicle_type }}
      </span>
      <span v-if="vehicle.compliance_verified" class="absolute top-3 right-3 inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-1 text-[10px] font-bold text-white">
        <ShieldCheck class="h-3 w-3" /> Verified
      </span>
    </div>

    <div class="flex flex-1 flex-col p-4">
      <div class="flex items-start justify-between gap-2">
        <div>
          <h3 class="text-base font-extrabold text-slate-900">
            {{ vehicle.brand }} {{ vehicle.model }}
          </h3>
          <p class="text-xs text-slate-500">{{ vehicle.year }} • {{ vehicle.transmission }}</p>
        </div>
        <div class="text-right">
          <p class="text-base font-extrabold text-sky-700">₹{{ Number(vehicle.daily_price).toLocaleString() }}</p>
          <p class="text-[10px] text-slate-500">per day</p>
        </div>
      </div>

      <div class="mt-3 flex flex-wrap gap-2 text-[11px] text-slate-600">
        <span class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1">
          <Fuel class="h-3 w-3 text-sky-600" /> {{ vehicle.fuel_type }}
        </span>
        <span v-if="vehicle.vehicle_type === 'car'" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1">
          <Users class="h-3 w-3 text-sky-600" /> {{ vehicle.seats || 5 }} Seats
        </span>
        <span v-else-if="vehicle.engine_cc" class="inline-flex items-center gap-1 rounded-lg bg-slate-100 px-2 py-1">
          {{ vehicle.engine_cc }} CC
        </span>
        <span class="inline-flex items-center gap-1 rounded-lg bg-amber-50 px-2 py-1 font-semibold text-amber-800">
          <Star class="h-3 w-3 fill-amber-400 text-amber-500" /> {{ Number(vehicle.rating_avg || 0).toFixed(1) }}
        </span>
      </div>

      <p class="mt-2.5 flex items-start gap-1 text-xs text-slate-600">
        <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-600" />
        <span class="line-clamp-1">{{ vehicle.pickup_address }}, {{ vehicle.city }}</span>
      </p>

      <div class="mt-auto pt-4">
        <RouterLink
          :to="`/rentals/vehicles/${vehicle.id}`"
          class="block w-full rounded-xl bg-sky-600 py-2 text-center text-xs font-extrabold text-white hover:bg-sky-700"
        >
          View Details &amp; Book
        </RouterLink>
      </div>
    </div>
  </div>
</template>
