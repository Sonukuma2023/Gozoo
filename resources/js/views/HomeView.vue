<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'
import {
  ArrowLeftRight,
  ArrowRight,
  Calendar,
  Car,
  CheckCircle2,
  Clock,
  Fuel,
  History,
  Search,
  Sparkles,
  Star,
  Users,
  X,
} from 'lucide-vue-next'
import api from '../services/api'
import LocationAutocomplete from '../components/LocationAutocomplete.vue'
import VehicleIcon from '../components/VehicleIcon.vue'
import {
  DRIVER_VEHICLE_TYPES,
  formatVehicleType,
  isCargoVehicleType,
  vehicleTypeBadgeClasses,
} from '../constants/vehicles'

const router = useRouter()

const QUICK_ROUTES = [
  {
    origin: 'Saharanpur',
    destination: 'Biharigarh',
    vehicle_type: 'car',
    originPlace: {
      name: 'Saharanpur',
      city: 'Saharanpur',
      formattedAddress: 'Saharanpur, Uttar Pradesh, India',
      placeId: null,
      lat: 29.968,
      lng: 77.5552,
    },
    destinationPlace: {
      name: 'Biharigarh',
      city: 'Biharigarh',
      formattedAddress: 'Biharigarh, Uttar Pradesh, India',
      placeId: null,
      lat: 30.0956,
      lng: 77.813,
    },
  },
  {
    origin: 'Saharanpur',
    destination: 'Dehradun',
    vehicle_type: 'car',
    originPlace: {
      name: 'Saharanpur',
      city: 'Saharanpur',
      formattedAddress: 'Saharanpur, Uttar Pradesh, India',
      placeId: null,
      lat: 29.968,
      lng: 77.5552,
    },
    destinationPlace: {
      name: 'Dehradun',
      city: 'Dehradun',
      formattedAddress: 'Dehradun, Uttarakhand, India',
      placeId: null,
      lat: 30.3165,
      lng: 78.0322,
    },
  },
  {
    origin: 'Mumbai',
    destination: 'Pune',
    vehicle_type: 'minitruck',
    originPlace: {
      name: 'Mumbai',
      city: 'Mumbai',
      formattedAddress: 'Mumbai, Maharashtra, India',
      placeId: null,
      lat: 19.076,
      lng: 72.8777,
    },
    destinationPlace: {
      name: 'Pune',
      city: 'Pune',
      formattedAddress: 'Pune, Maharashtra, India',
      placeId: null,
      lat: 18.5204,
      lng: 73.8567,
    },
  },
  {
    origin: 'Delhi',
    destination: 'Jaipur',
    vehicle_type: 'bigtruck',
    originPlace: {
      name: 'Delhi',
      city: 'Delhi',
      formattedAddress: 'Delhi, India',
      placeId: null,
      lat: 28.6139,
      lng: 77.209,
    },
    destinationPlace: {
      name: 'Jaipur',
      city: 'Jaipur',
      formattedAddress: 'Jaipur, Rajasthan, India',
      placeId: null,
      lat: 26.9124,
      lng: 75.7873,
    },
  },
]

function getVisitorId() {
  let id = localStorage.getItem('rideshare_visitor_id')
  if (!id) {
    id = typeof crypto !== 'undefined' && crypto.randomUUID
      ? crypto.randomUUID()
      : `visitor-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
    localStorage.setItem('rideshare_visitor_id', id)
  }
  return id
}

const visitorId = getVisitorId()

function getLocalTodayDate() {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const todayDate = getLocalTodayDate()

const form = reactive({
  origin: '',
  destination: '',
  date: todayDate,
  passengers: 1,
  vehicle_type: 'car',
})

const rides = ref([])
const recentSearches = ref([])
const selectedOrigin = ref(null)
const selectedDestination = ref(null)
const loading = ref(false)
const hasSubmitted = ref(false)
const errorMessage = ref('')
const locationError = ref('')

function handleOriginPlaceSelected(place) {
  selectedOrigin.value = place
  if (place) {
    locationError.value = ''
  }
}

function handleDestinationPlaceSelected(place) {
  selectedDestination.value = place
  if (place) {
    locationError.value = ''
  }
}

function isValidPlaceSelection(place) {
  return Boolean(place && (place.placeId || (place.lat != null && place.lng != null)))
}

const visibleRecentSearches = computed(() =>
  recentSearches.value.filter(
    (item) => item.origin_city !== 'Anywhere' && item.destination_city !== 'Anywhere'
  )
)

const activeVehicleOption = computed(() => {
  return (
    DRIVER_VEHICLE_TYPES.find((v) => v.value === form.vehicle_type) ||
    DRIVER_VEHICLE_TYPES[0]
  )
})

const searchButtonLabel = computed(() => {
  if (loading.value) return 'Searching...'
  return `Find ${activeVehicleOption.value.label}`
})

const resultsTitle = computed(() => {
  const vehicleLabel = activeVehicleOption.value.label
  const from = form.origin.trim()
  const to = form.destination.trim()
  return `${vehicleLabel} rides from ${from} to ${to}`
})

function swapCities() {
  const prevOrigin = form.origin
  const prevOriginPlace = selectedOrigin.value
  form.origin = form.destination
  selectedOrigin.value = selectedDestination.value
  form.destination = prevOrigin
  selectedDestination.value = prevOriginPlace
}

async function selectVehicleType(type) {
  form.vehicle_type = type
  if (hasSubmitted.value && form.origin.trim() && form.destination.trim()) {
    await fetchRides({ saveHistory: false })
  }
}

async function applyQuickRoute(preset) {
  locationError.value = ''
  form.origin = preset.origin
  form.destination = preset.destination
  selectedOrigin.value = preset.originPlace || null
  selectedDestination.value = preset.destinationPlace || null
  form.vehicle_type = preset.vehicle_type || 'car'
  hasSubmitted.value = true
  await fetchRides({ saveHistory: true })
}

async function loadRecentSearches() {
  try {
    const { data } = await api.get('/rides/recent-searches', {
      params: { visitor_id: visitorId },
    })
    recentSearches.value = data.recent_searches || []
  } catch {
    // Keep UI functional even if recent search fetch fails
  }
}

function clampTravelDate() {
  if (form.date && form.date < todayDate) {
    form.date = todayDate
  }
}

async function fetchRides({ saveHistory = false } = {}) {
  clampTravelDate()
  loading.value = true
  errorMessage.value = ''

  try {
    const { data } = await api.get('/rides/search', {
      params: {
        origin: form.origin.trim() || undefined,
        destination: form.destination.trim() || undefined,
        origin_address: selectedOrigin.value?.formattedAddress || undefined,
        destination_address: selectedDestination.value?.formattedAddress || undefined,
        origin_place_id: selectedOrigin.value?.placeId || undefined,
        destination_place_id: selectedDestination.value?.placeId || undefined,
        origin_lat: selectedOrigin.value?.lat ?? undefined,
        origin_lng: selectedOrigin.value?.lng ?? undefined,
        destination_lat: selectedDestination.value?.lat ?? undefined,
        destination_lng: selectedDestination.value?.lng ?? undefined,
        date: form.date || undefined,
        passengers: form.passengers,
        vehicle_type: form.vehicle_type || 'car',
        visitor_id: visitorId,
        save_history: saveHistory ? 1 : 0,
      },
    })
    rides.value = data.rides || []
    if (saveHistory) {
      await loadRecentSearches()
    }
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load rides right now. Please try again.'
  } finally {
    loading.value = false
  }
}

async function handleSearch() {
  const origin = form.origin.trim()
  const destination = form.destination.trim()

  if (!origin || !destination) {
    locationError.value = 'Please enter both Starting location and Destination to search for drivers.'
    hasSubmitted.value = false
    rides.value = []
    return
  }

  if (!isValidPlaceSelection(selectedOrigin.value) || !isValidPlaceSelection(selectedDestination.value)) {
    locationError.value = 'Please select valid Starting location and Destination from the Google Maps suggestions.'
    hasSubmitted.value = false
    rides.value = []
    return
  }

  locationError.value = ''
  hasSubmitted.value = true
  await fetchRides({ saveHistory: true })
}

async function applyRecentSearch(item) {
  if (!item.origin_city || !item.destination_city || item.origin_city === 'Anywhere' || item.destination_city === 'Anywhere') {
    return
  }
  locationError.value = ''
  form.origin = item.origin_city
  form.destination = item.destination_city
  selectedOrigin.value =
    item.origin_place_id || (item.origin_lat != null && item.origin_lng != null)
      ? {
          name: item.origin_city,
          city: item.origin_city,
          formattedAddress: item.origin_address || item.origin_city,
          placeId: item.origin_place_id || null,
          lat: item.origin_lat ?? null,
          lng: item.origin_lng ?? null,
        }
      : null
  selectedDestination.value =
    item.destination_place_id || (item.destination_lat != null && item.destination_lng != null)
      ? {
          name: item.destination_city,
          city: item.destination_city,
          formattedAddress: item.destination_address || item.destination_city,
          placeId: item.destination_place_id || null,
          lat: item.destination_lat ?? null,
          lng: item.destination_lng ?? null,
        }
      : null
  form.date = item.journey_date && item.journey_date >= todayDate ? item.journey_date : todayDate
  form.passengers = item.passengers || 1
  form.vehicle_type = item.vehicle_type || 'car'
  hasSubmitted.value = true
  await fetchRides({ saveHistory: true })
}

async function removeRecentSearch(id) {
  recentSearches.value = recentSearches.value.filter((item) => item.id !== id)
  try {
    await api.delete(`/rides/recent-searches/${id}`, {
      params: { visitor_id: visitorId },
    })
  } catch {
    await loadRecentSearches()
  }
}

function clearFilters() {
  form.origin = ''
  form.destination = ''
  selectedOrigin.value = null
  selectedDestination.value = null
  form.date = todayDate
  form.passengers = 1
  form.vehicle_type = 'car'
  hasSubmitted.value = false
  rides.value = []
  errorMessage.value = ''
  locationError.value = ''
}

function openRideDetails(ride) {
  router.push({ name: 'ride-detail', params: { id: ride.id } })
}

onMounted(async () => {
  await loadRecentSearches()
})
</script>

<template>
  <div>
    <!-- Hero + GOZOO Mobility Search Form -->
    <section class="animate-banner-bg relative overflow-hidden bg-gradient-to-br from-slate-950 via-sky-900 to-blue-800 pb-16 pt-10 text-white sm:pt-14">
      <div class="animate-float-slow pointer-events-none absolute -top-24 -right-24 h-80 w-80 rounded-full bg-sky-400/25 blur-3xl" />
      <div class="animate-float-slow pointer-events-none absolute -bottom-24 -left-24 h-80 w-80 rounded-full bg-emerald-400/20 blur-3xl" style="animation-delay: -4s" />

      <div class="relative mx-auto max-w-6xl px-4 sm:px-6">
        <div class="mx-auto max-w-3xl text-center">
          <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3.5 py-1 text-xs font-bold tracking-wide text-sky-100 backdrop-blur-sm">
            <Sparkles class="h-3.5 w-3.5 text-amber-300" />
            GOZOO All-in-One Mobility Platform
          </span>
          <h1 class="mt-4 text-3xl font-extrabold tracking-tight sm:text-5xl lg:text-6xl">
            Travel, Rent &amp; Refuel Smarter
          </h1>
          <p class="mx-auto mt-3 max-w-2xl text-sm text-sky-100/90 sm:text-lg">
            Book verified intercity rides, rent self-drive bikes &amp; cars, or order authorized diesel delivery — all in one place.
          </p>
          <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
            <RouterLink
              to="/diesel-delivery"
              class="inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-amber-300/40 bg-amber-500 px-6 py-3 text-sm font-extrabold text-slate-950 shadow-lg shadow-amber-900/30 transition hover:bg-amber-400 sm:w-auto"
            >
              <Fuel class="h-4 w-4" />
              Diesel Delivery
            </RouterLink>
            <RouterLink
              to="/rentals"
              class="inline-flex w-full items-center justify-center gap-2 rounded-2xl border border-sky-300/40 bg-sky-500 px-6 py-3 text-sm font-extrabold text-white shadow-lg shadow-sky-900/30 transition hover:bg-sky-400 sm:w-auto"
            >
              <Car class="h-4 w-4" />
              Bike &amp; Car Rental
            </RouterLink>
          </div>
        </div>

        <!-- Search Form -->
        <form
          @submit.prevent="handleSearch"
          class="mx-auto mt-8 max-w-5xl rounded-3xl border border-white/20 bg-white/95 p-5 text-slate-900 shadow-2xl backdrop-blur-md"
        >
          <!-- Vehicle Selection Buttons (Car auto-selected by default) -->
          <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
            <div class="grid w-full grid-cols-2 gap-2.5 sm:grid-cols-4">
              <button
                v-for="option in DRIVER_VEHICLE_TYPES"
                :key="option.value"
                type="button"
                @click="selectVehicleType(option.value)"
                class="group relative flex items-center gap-3 rounded-2xl border-2 p-2.5 text-left transition cursor-pointer"
                :class="
                  form.vehicle_type === option.value
                    ? 'border-sky-600 bg-gradient-to-br from-sky-50 to-cyan-50 shadow-sm ring-2 ring-sky-500/20'
                    : 'border-slate-200 bg-slate-50/70 hover:border-sky-300 hover:bg-white'
                "
              >
                <span
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl transition"
                  :class="
                    form.vehicle_type === option.value
                      ? 'bg-sky-600 text-white shadow-xs'
                      : 'bg-white text-slate-600 border border-slate-200 group-hover:text-sky-600'
                  "
                >
                  <VehicleIcon :type="option.value" size-class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                  <p class="truncate text-sm font-bold text-slate-900">{{ option.label }}</p>
                  <p class="truncate text-[11px] text-slate-500">{{ option.tagline }}</p>
                </div>
                <CheckCircle2
                  v-if="form.vehicle_type === option.value"
                  class="absolute top-2 right-2 h-4 w-4 text-sky-600"
                />
              </button>
            </div>
          </div>

          <div class="grid gap-3 lg:grid-cols-12 lg:items-end">
            <!-- Starting Location (Google Maps Autocomplete) -->
            <div class="lg:col-span-3">
              <label for="origin" class="mb-1 block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                Leaving from *
              </label>
              <LocationAutocomplete
                v-model="form.origin"
                input-id="origin"
                :required="true"
                :selected-place="selectedOrigin"
                placeholder="Starting location (city, village, station...)"
                icon-color-class="text-sky-600"
                @place-selected="handleOriginPlaceSelected"
              />
            </div>

            <!-- Swap Button -->
            <div class="flex justify-center lg:col-span-1 lg:pb-0.5">
              <button
                type="button"
                @click="swapCities"
                title="Swap locations"
                class="flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-slate-50 text-slate-600 transition hover:border-sky-300 hover:bg-sky-50 hover:text-sky-700 cursor-pointer"
              >
                <ArrowLeftRight class="h-4 w-4" />
              </button>
            </div>

            <!-- Destination (Google Maps Autocomplete) -->
            <div class="lg:col-span-3">
              <label for="destination" class="mb-1 block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                Going to *
              </label>
              <LocationAutocomplete
                v-model="form.destination"
                input-id="destination"
                :required="true"
                :selected-place="selectedDestination"
                placeholder="Destination (city, village, station...)"
                icon-color-class="text-emerald-600"
                @place-selected="handleDestinationPlaceSelected"
              />
            </div>

            <!-- Travel Date -->
            <div class="lg:col-span-2">
              <label for="journey-date" class="mb-1 block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                Travel date
              </label>
              <div class="relative">
                <Calendar class="pointer-events-none absolute top-3.5 left-3.5 h-4 w-4 text-slate-400" />
                <input
                  id="journey-date"
                  v-model="form.date"
                  type="date"
                  :min="todayDate"
                  @change="clampTravelDate"
                  class="w-full rounded-xl border border-slate-200 bg-slate-50 py-3 pr-3 pl-10 text-sm font-medium text-slate-900 outline-none transition focus:border-sky-500 focus:bg-white focus:ring-2 focus:ring-sky-500/20"
                />
              </div>
            </div>

            <!-- Passengers -->
            <div class="lg:col-span-1">
              <label for="passengers" class="mb-1 block truncate text-[11px] font-bold uppercase tracking-wider text-slate-500">
                {{ activeVehicleOption.seatLabel }}
              </label>
              <div class="relative">
                <Users class="pointer-events-none absolute top-3.5 left-3 h-4 w-4 text-slate-400" />
                <select
                  id="passengers"
                  v-model.number="form.passengers"
                  class="w-full rounded-xl border border-slate-200 bg-slate-50 py-3 pr-2 pl-9 text-sm font-medium text-slate-900 outline-none transition focus:border-sky-500 focus:bg-white focus:ring-2 focus:ring-sky-500/20"
                >
                  <option v-for="count in 6" :key="count" :value="count">
                    {{ count }}
                  </option>
                </select>
              </div>
            </div>

            <!-- Submit Search -->
            <div class="lg:col-span-2">
              <button
                type="submit"
                :disabled="loading"
                class="flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 px-4 py-3 text-sm font-bold text-white shadow-md shadow-sky-600/25 transition hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60 cursor-pointer"
              >
                <Search class="h-4 w-4 shrink-0" />
                <span class="truncate">{{ searchButtonLabel }}</span>
              </button>
            </div>
          </div>

          <!-- Location Validation Message -->
          <p v-if="locationError" class="mt-3 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700">
            {{ locationError }}
          </p>

          <!-- Popular Quick Picks -->
          <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Popular Routes:
            </span>
            <button
              v-for="(preset, idx) in QUICK_ROUTES"
              :key="idx"
              type="button"
              @click="applyQuickRoute(preset)"
              class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-700 transition hover:border-sky-300 hover:bg-sky-50 hover:text-sky-700 cursor-pointer"
            >
              <VehicleIcon :type="preset.vehicle_type" size-class="h-3.5 w-3.5" />
              {{ preset.origin }} → {{ preset.destination }}
            </button>
          </div>
        </form>
      </div>
    </section>

    <!-- Recently Searched & Ride Results List -->
    <section class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
      <!-- Recently Searched -->
      <div class="mb-8">
        <div class="flex items-center gap-2 text-sm font-bold text-slate-800">
          <History class="h-4 w-4 text-sky-600" />
          <h2>Recently searched</h2>
        </div>

        <div v-if="visibleRecentSearches.length > 0" class="mt-3 flex flex-wrap gap-2.5">
          <div
            v-for="item in visibleRecentSearches"
            :key="item.id"
            class="group flex items-center gap-2 rounded-xl border border-slate-200 bg-white pl-3.5 pr-2 py-2 shadow-xs transition hover:border-sky-300 hover:bg-sky-50/50"
          >
            <button
              type="button"
              @click="applyRecentSearch(item)"
              class="flex flex-wrap items-center gap-2 text-left text-sm cursor-pointer"
            >
              <span class="font-semibold text-slate-900">{{ item.origin_city }}</span>
              <ArrowRight class="h-3.5 w-3.5 text-slate-400" />
              <span class="font-semibold text-slate-900">{{ item.destination_city }}</span>
              <span
                class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-bold"
                :class="vehicleTypeBadgeClasses(item.vehicle_type || 'car')"
              >
                <VehicleIcon :type="item.vehicle_type || 'car'" size-class="h-3 w-3" />
                {{ formatVehicleType(item.vehicle_type || 'car') }}
              </span>
              <span class="text-xs text-slate-500">
                · {{ item.passengers }} {{ item.passengers === 1 ? 'seat' : 'seats' }}
                <template v-if="item.journey_date"> · {{ item.journey_date }}</template>
              </span>
              <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">
                {{ item.results_count }}
              </span>
            </button>
            <button
              type="button"
              @click.stop="removeRecentSearch(item.id)"
              title="Remove search"
              class="rounded-md p-1 text-slate-400 transition hover:bg-slate-200/70 hover:text-slate-700 cursor-pointer"
            >
              <X class="h-3.5 w-3.5" />
            </button>
          </div>
        </div>

        <p v-else class="mt-2 text-sm text-slate-500">
          Your recent location searches will appear here after you search.
        </p>
      </div>

      <!-- Results Section (only shown after user searches) -->
      <template v-if="hasSubmitted">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
          <div>
            <h2 class="text-lg font-bold text-slate-900">{{ resultsTitle }}</h2>
            <p class="text-xs text-slate-500">
              {{ rides.length }} {{ rides.length === 1 ? 'ride' : 'rides' }} found
            </p>
          </div>
          <button
            type="button"
            @click="clearFilters"
            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 cursor-pointer"
          >
            Clear Search
          </button>
        </div>

        <div
          v-if="errorMessage"
          class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"
        >
          {{ errorMessage }}
        </div>

        <!-- Loading Skeleton -->
        <div v-else-if="loading" class="mt-5 space-y-3">
          <div v-for="n in 3" :key="n" class="h-28 animate-pulse rounded-2xl bg-slate-200" />
        </div>

        <!-- Empty Results -->
        <div
          v-else-if="rides.length === 0"
          class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center"
        >
          <Car class="mx-auto h-10 w-10 text-slate-300" />
          <h3 class="mt-3 text-base font-bold text-slate-900">No matching rides found</h3>
          <p class="mt-1 text-sm text-slate-500">
            Try a different route or travel date, or publish this ride yourself from your Dashboard.
          </p>
        </div>

        <!-- Ride Results List -->
        <div v-else class="mt-5 space-y-4">
        <article
          v-for="ride in rides"
          :key="ride.id"
          @click="openRideDetails(ride)"
          class="cursor-pointer rounded-2xl border border-slate-200 bg-white p-5 shadow-xs transition hover:border-sky-400 hover:shadow-md"
        >
          <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <!-- Route & Time -->
            <div class="flex-1">
              <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-slate-500">
                <span class="rounded-md bg-sky-50 px-2 py-0.5 text-sky-700">
                  {{ ride.journey_date }}
                </span>
                <span
                  v-if="ride.vehicle?.vehicle_type"
                  class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                  :class="vehicleTypeBadgeClasses(ride.vehicle.vehicle_type)"
                >
                  <VehicleIcon :type="ride.vehicle.vehicle_type" size-class="h-3.5 w-3.5" />
                  {{ formatVehicleType(ride.vehicle.vehicle_type) }}
                </span>
                <span v-if="ride.duration_label" class="inline-flex items-center gap-1">
                  <Clock class="h-3.5 w-3.5" />
                  {{ ride.duration_label }}
                </span>
                <span v-if="ride.distance_km" class="text-slate-400">
                  · {{ ride.distance_km }} km
                </span>
              </div>

              <div class="mt-3 flex flex-wrap items-center gap-3">
                <div>
                  <p class="text-base font-bold text-slate-900">{{ ride.departure_time }}</p>
                  <p class="text-sm font-semibold text-slate-800">{{ ride.origin_city }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 px-2 text-slate-400">
                  <span class="h-2 w-2 rounded-full bg-sky-500" />
                  <template
                    v-for="stop in (ride.pickup_points?.length ? ride.pickup_points : (ride.pickup_point ? ride.pickup_point.split(',').map(s => s.trim()).filter(Boolean) : []))"
                    :key="stop"
                  >
                    <span class="h-0.5 w-3 bg-slate-300" />
                    <span class="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold text-amber-800">
                      {{ stop }}
                    </span>
                  </template>
                  <span class="h-0.5 w-8 bg-slate-300 sm:w-12" />
                  <ArrowRight class="h-4 w-4 text-emerald-600" />
                </div>

                <div>
                  <p class="text-base font-bold text-slate-900">{{ ride.arrival_time || '—' }}</p>
                  <p class="text-sm font-semibold text-slate-800">{{ ride.destination_city }}</p>
                  <p v-if="ride.dropoff_point" class="text-xs text-slate-500">{{ ride.dropoff_point }}</p>
                </div>
              </div>
            </div>

            <!-- Price & Seats / Cargo -->
            <div class="flex items-center justify-between border-t border-slate-100 pt-3 sm:flex-col sm:items-end sm:border-t-0 sm:pt-0">
              <div class="text-right">
                <p class="text-2xl font-extrabold text-slate-900">
                  ₹{{ Number(ride.segment_quote?.total_amount ?? ride.price_per_seat).toFixed(0) }}
                </p>
                <p class="text-xs text-slate-500">
                  <template v-if="ride.segment_quote?.pricing_mode === 'per_km'">
                    {{ ride.segment_quote.segment_distance }} km • ₹{{ ride.segment_quote.price_per_km }}/km
                  </template>
                  <template v-else>
                    {{ isCargoVehicleType(ride.vehicle?.vehicle_type) ? 'cargo / crew rate' : 'per seat' }}
                  </template>
                </p>
              </div>

              <span class="mt-2 inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">
                <Users class="h-3.5 w-3.5" />
                <template v-if="isCargoVehicleType(ride.vehicle?.vehicle_type)">
                  {{ ride.vehicle?.load_capacity ? `${ride.vehicle.load_capacity} KG` : `${ride.segment_available_seats ?? ride.available_seats} crew` }}
                </template>
                <template v-else>
                  {{ ride.segment_available_seats ?? ride.available_seats }} {{ (ride.segment_available_seats ?? ride.available_seats) === 1 ? 'seat' : 'seats' }} left
                </template>
              </span>
            </div>
          </div>

          <!-- Driver & Vehicle Footer -->
          <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs text-slate-600">
            <div class="flex items-center gap-2.5">
              <img
                v-if="ride.driver?.avatar_url"
                :src="ride.driver.avatar_url"
                alt=""
                class="h-7 w-7 rounded-full object-cover"
              />
              <span
                v-else
                class="flex h-7 w-7 items-center justify-center rounded-full bg-sky-100 font-bold text-sky-700"
              >
                {{ ride.driver?.name?.charAt(0) || 'D' }}
              </span>
              <span class="font-semibold text-slate-800">
                Driving: {{ ride.driving_driver_name || ride.driver?.name }}
              </span>
              <span
                v-if="ride.driving_driver_name && ride.driver?.name && ride.driving_driver_name !== ride.driver.name"
                class="text-[11px] text-slate-400"
              >
                (Listed by {{ ride.driver.name }})
              </span>
              <span
                v-if="ride.driver?.driver_profile?.license_verified"
                class="inline-flex items-center gap-1 text-sky-700"
              >
                <CheckCircle2 class="h-3.5 w-3.5" />
                Verified
              </span>
              <span
                v-if="ride.driver?.driver_profile?.rating_avg"
                class="inline-flex items-center gap-1 font-semibold text-amber-600"
              >
                <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
                {{ Number(ride.driver.driver_profile.rating_avg).toFixed(1) }}
              </span>
            </div>

            <div class="flex items-center gap-3">
              <div v-if="ride.vehicle" class="inline-flex items-center gap-1.5 text-slate-500">
                <img
                  v-if="ride.vehicle.vehicle_image_url"
                  :src="ride.vehicle.vehicle_image_url"
                  alt=""
                  class="h-6 w-8 rounded border border-slate-200 object-cover"
                />
                <VehicleIcon v-else :type="ride.vehicle.vehicle_type" size-class="h-4 w-4" />
                <span>
                  {{ ride.vehicle.color }} {{ ride.vehicle.make }} {{ ride.vehicle.model }}
                  <template v-if="ride.vehicle.fuel_type"> · {{ ride.vehicle.fuel_type }}</template>
                </span>
              </div>
              <RouterLink
                :to="{ name: 'ride-detail', params: { id: ride.id } }"
                @click.stop
                class="inline-flex items-center gap-1 rounded-lg bg-sky-50 px-3 py-1.5 font-bold text-sky-700 transition hover:bg-sky-100"
              >
                View Ride &amp; Book
                <ArrowRight class="h-3.5 w-3.5" />
              </RouterLink>
            </div>
          </div>
        </article>
      </div>
      </template>
    </section>
  </div>
</template>
