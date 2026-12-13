<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { Bike, Car, ShieldCheck, SlidersHorizontal } from 'lucide-vue-next'
import api from '../../services/api'
import RentalSearchForm from '../../components/rentals/RentalSearchForm.vue'
import VehicleCard from '../../components/rentals/VehicleCard.vue'

const props = defineProps({
  defaultType: { type: String, default: '' },
})

const route = useRoute()
const loading = ref(true)
const vehicles = ref([])
const errorMessage = ref('')

const filters = reactive({
  vehicle_type: props.defaultType || (route.meta.vehicleType || ''),
  city: '',
  location: '',
  brand: '',
  fuel_type: '',
  transmission: '',
  max_price: '',
  min_rating: '',
  pickup_at: '',
  return_at: '',
})

watch(
  () => [props.defaultType, route.meta.vehicleType],
  ([propType, metaType]) => {
    filters.vehicle_type = propType || metaType || ''
    fetchVehicles()
  }
)

const pageTitle = computed(() => {
  if (filters.vehicle_type === 'bike') return 'Self-Drive Bike Rentals'
  if (filters.vehicle_type === 'car') return 'Self-Drive Car Rentals'
  return 'GOZOO Self-Drive Bike & Car Rentals'
})

async function fetchVehicles(searchPayload = null) {
  if (searchPayload) {
    Object.assign(filters, searchPayload)
  }
  loading.value = true
  errorMessage.value = ''
  try {
    const params = {}
    Object.entries(filters).forEach(([k, v]) => {
      if (v !== '' && v !== null && v !== undefined) params[k] = v
    })
    const { data } = await api.get('/rentals/vehicles', { params })
    vehicles.value = data.vehicles || []
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load rental vehicles.'
  } finally {
    loading.value = false
  }
}

onMounted(() => fetchVehicles())
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <!-- Hero -->
    <div class="animate-banner-bg relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-xl sm:p-8">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full border border-sky-300/30 bg-sky-500/20 px-3 py-1 text-xs font-bold text-sky-100">
            <ShieldCheck class="h-3.5 w-3.5 text-emerald-300" />
            Verified Self-Drive Marketplace
          </span>
          <h1 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-4xl">{{ pageTitle }}</h1>
          <p class="mt-1.5 max-w-2xl text-sm text-sky-100/90">
            Rent KYC-verified third-party bikes &amp; cars with RC, insurance, and self-drive permit compliance.
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <RouterLink to="/rentals/bikes" class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white hover:bg-white/25">
            <Bike class="h-4 w-4" /> Bikes
          </RouterLink>
          <RouterLink to="/rentals/cars" class="inline-flex items-center gap-1.5 rounded-xl bg-white/15 px-3.5 py-2 text-xs font-bold text-white hover:bg-white/25">
            <Car class="h-4 w-4" /> Cars
          </RouterLink>
          <RouterLink to="/rentals/owner" class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-extrabold text-slate-950 hover:bg-amber-400">
            List Your Vehicle
          </RouterLink>
          <RouterLink to="/rentals/my-bookings" class="rounded-xl border border-white/25 bg-white/10 px-4 py-2 text-xs font-bold text-white hover:bg-white/20">
            My Rental Bookings
          </RouterLink>
        </div>
      </div>
    </div>

    <div class="mt-6">
      <RentalSearchForm :initial-type="filters.vehicle_type" @search="fetchVehicles" />
    </div>

    <!-- Filters Bar -->
    <div class="mt-5 flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 text-xs">
      <span class="inline-flex items-center gap-1 font-bold text-slate-700">
        <SlidersHorizontal class="h-3.5 w-3.5 text-sky-600" /> Filters:
      </span>
      <input v-model="filters.brand" @change="fetchVehicles()" placeholder="Brand" class="rounded-lg border border-slate-300 px-2.5 py-1.5" />
      <select v-model="filters.fuel_type" @change="fetchVehicles()" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
        <option value="">All Fuel Types</option>
        <option value="Petrol">Petrol</option>
        <option value="Diesel">Diesel</option>
        <option value="Electric">Electric</option>
        <option value="CNG">CNG</option>
      </select>
      <select v-model="filters.transmission" @change="fetchVehicles()" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
        <option value="">All Transmissions</option>
        <option value="Manual">Manual</option>
        <option value="Automatic">Automatic</option>
      </select>
      <input v-model="filters.max_price" @change="fetchVehicles()" type="number" placeholder="Max ₹/day" class="w-28 rounded-lg border border-slate-300 px-2.5 py-1.5" />
      <select v-model="filters.min_rating" @change="fetchVehicles()" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
        <option value="">Any Rating</option>
        <option value="4">4+ Stars</option>
        <option value="3">3+ Stars</option>
      </select>
    </div>

    <div v-if="errorMessage" class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-700">
      {{ errorMessage }}
    </div>

    <div v-if="loading" class="mt-8 text-sm text-slate-500">Finding available self-drive vehicles...</div>
    <div v-else-if="vehicles.length === 0" class="mt-8 rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
      No approved vehicles match your search right now. Try adjusting your filters or dates.
    </div>
    <div v-else class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
      <VehicleCard v-for="v in vehicles" :key="v.id" :vehicle="v" />
    </div>
  </div>
</template>
