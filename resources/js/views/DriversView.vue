<script setup>
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  ArrowRight,
  CheckCircle2,
  MapPin,
  Phone,
  PlusCircle,
  Search,
  Star,
} from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import VehicleIcon from '../components/VehicleIcon.vue'
import { formatVehicleType, vehicleTypeBadgeClasses } from '../constants/vehicles'

const auth = useAuthStore()

const drivers = ref([])
const loading = ref(true)
const searchQuery = ref('')
const errorMessage = ref('')

async function fetchDrivers() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get('/drivers', {
      params: { search: searchQuery.value.trim() || undefined },
    })
    drivers.value = data.drivers || []
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load drivers.'
  } finally {
    loading.value = false
  }
}

onMounted(fetchDrivers)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <!-- Header -->
    <div class="flex flex-col justify-between gap-4 rounded-2xl bg-gradient-to-r from-sky-700 to-cyan-600 p-6 text-white shadow-sm sm:flex-row sm:items-center">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight sm:text-3xl">
          Active Drivers &amp; Rides
        </h1>
        <p class="mt-1 text-sm text-sky-100">
          Browse users who have added a car and published rides. Click any driver or ride to view details and book seats.
        </p>
      </div>

      <RouterLink
        :to="auth.isAuthenticated ? '/dashboard?tab=rides' : '/login?redirect=/dashboard?tab=rides'"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-white px-4 py-2.5 text-sm font-bold text-sky-700 shadow-sm transition hover:bg-sky-50 sm:self-auto"
      >
        <PlusCircle class="h-4 w-4" />
        Publish a Ride
      </RouterLink>
    </div>

    <div
      v-if="errorMessage"
      class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"
    >
      {{ errorMessage }}
    </div>

    <!-- Search Drivers Bar -->
    <form @submit.prevent="fetchDrivers" class="mt-6 flex gap-2.5">
      <div class="relative flex-1">
        <Search class="pointer-events-none absolute top-3 left-3.5 h-4 w-4 text-slate-400" />
        <input
          v-model="searchQuery"
          type="text"
          placeholder="Filter drivers by name, city, or car..."
          class="w-full rounded-xl border border-slate-200 bg-white py-2.5 pr-3.5 pl-10 text-sm outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20"
        />
      </div>
      <button
        type="submit"
        class="rounded-xl bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-slate-800 cursor-pointer"
      >
        Filter
      </button>
    </form>

    <!-- Driver Cards -->
    <div v-if="loading" class="mt-6 grid gap-4 md:grid-cols-2">
      <div v-for="n in 4" :key="n" class="h-44 animate-pulse rounded-2xl bg-slate-200" />
    </div>

    <div
      v-else-if="drivers.length === 0"
      class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center"
    >
      <h3 class="text-base font-bold text-slate-900">No drivers found</h3>
      <p class="mt-1 text-sm text-slate-500">
        Sign in with Google, add your car, and publish a ride from your Dashboard.
      </p>
    </div>

    <div v-else class="mt-6 grid gap-5 md:grid-cols-2">
      <article
        v-for="driver in drivers"
        :key="driver.id"
        class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-sky-300 hover:shadow-md"
      >
        <div>
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <img
                v-if="driver.avatar_url"
                :src="driver.avatar_url"
                alt=""
                class="h-12 w-12 rounded-2xl object-cover"
              />
              <span
                v-else
                class="flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-100 text-lg font-bold text-sky-700"
              >
                {{ driver.name?.charAt(0) || 'D' }}
              </span>
              <div>
                <div class="flex items-center gap-2">
                  <h2 class="text-base font-bold text-slate-900">{{ driver.name }}</h2>
                  <CheckCircle2
                    v-if="driver.driver_profile?.license_verified"
                    class="h-4 w-4 text-sky-600"
                    title="Verified Driver"
                  />
                  <span
                    v-if="auth.user?.id === driver.id"
                    class="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700"
                  >
                    You
                  </span>
                </div>
                <p class="flex items-center gap-1.5 text-xs text-slate-500">
                  <Phone class="h-3.5 w-3.5" />
                  {{ driver.phone || driver.email }}
                </p>
              </div>
            </div>

            <div class="flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-700">
              <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
              {{ Number(driver.driver_profile?.rating_avg || 5).toFixed(1) }}
            </div>
          </div>

          <p v-if="driver.bio" class="mt-3 text-xs text-slate-600">{{ driver.bio }}</p>

          <!-- Vehicle Badge -->
          <div v-if="driver.vehicles?.length" class="mt-4 flex flex-wrap gap-2">
            <span
              v-for="vehicle in driver.vehicles"
              :key="vehicle.id"
              class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"
            >
              <span
                class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-bold"
                :class="vehicleTypeBadgeClasses(vehicle.vehicle_type)"
              >
                <VehicleIcon :type="vehicle.vehicle_type" size-class="h-3 w-3" />
                {{ formatVehicleType(vehicle.vehicle_type) }}
              </span>
              {{ vehicle.color }} {{ vehicle.make }} {{ vehicle.model }} · {{ vehicle.plate_number }}
            </span>
          </div>

          <!-- Upcoming Routes Preview -->
          <div class="mt-4 space-y-1.5">
            <p class="text-[11px] font-bold uppercase tracking-wide text-slate-400">
              Upcoming Rides ({{ driver.rides?.length || 0 }})
            </p>
            <div v-if="driver.rides?.length" class="space-y-1.5">
              <RouterLink
                v-for="ride in driver.rides.slice(0, 2)"
                :key="ride.id"
                :to="`/rides/${ride.id}`"
                class="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-xs transition hover:bg-sky-50"
              >
                <span class="inline-flex items-center gap-1.5 font-semibold text-slate-800">
                  <MapPin class="h-3.5 w-3.5 text-sky-600" />
                  {{ ride.origin_city }} → {{ ride.destination_city }}
                  <span class="font-normal text-slate-500">({{ ride.journey_date }})</span>
                </span>
                <span class="font-bold text-sky-700">₹{{ Number(ride.price_per_seat).toFixed(0) }}</span>
              </RouterLink>
            </div>
            <p v-else class="text-xs text-slate-400">No upcoming rides scheduled yet.</p>
          </div>
        </div>

        <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
          <span class="text-xs text-slate-500">
            {{ driver.driver_profile?.years_experience || 0 }} yrs exp ·
            {{ driver.driver_profile?.total_trips || 0 }} trips
          </span>

          <RouterLink
            :to="`/drivers/${driver.id}`"
            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-sky-700"
          >
            {{ auth.user?.id === driver.id ? 'Manage Routes & Requests' : 'View Details & Book' }}
            <ArrowRight class="h-3.5 w-3.5" />
          </RouterLink>
        </div>
      </article>
    </div>
  </div>
</template>
