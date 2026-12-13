<script setup>
import { onMounted, onUnmounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  ExternalLink,
  Fuel,
  MapPin,
  Navigation,
  Phone,
  RefreshCw,
  Truck,
} from 'lucide-vue-next'
import api from '../services/api'
import DieselLiveMap from '../components/DieselLiveMap.vue'

const loading = ref(true)
const orders = ref([])
const driverProfiles = ref([])
const errorMessage = ref('')
const successMessage = ref('')
const sharingOrderId = ref(null)
const updatingOrderId = ref(null)
const sendingSingleGps = ref(false)

let watchId = null

async function loadAssignedOrders(silent = false) {
  if (!silent) loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get('/diesel-driver/orders')
    driverProfiles.value = data.driver_profiles || []
    orders.value = data.orders || []
  } catch (err) {
    if (!silent) {
      errorMessage.value = err.response?.data?.message || 'Unable to load assigned diesel deliveries.'
    }
  } finally {
    if (!silent) loading.value = false
  }
}

async function sendGpsCoordinate(orderId, coords) {
  const { data } = await api.post(`/diesel-driver/orders/${orderId}/gps`, {
    latitude: coords.latitude,
    longitude: coords.longitude,
    speed_kmh: coords.speed != null ? Math.round(coords.speed * 3.6) : null,
    heading: coords.heading ?? null,
  })

  const target = orders.value.find((o) => o.id === orderId)
  if (target) {
    target.current_driver_lat = coords.latitude
    target.current_driver_lng = coords.longitude
    target.gps_updated_at = new Date().toISOString()
    if (data.distance_km != null) target.distance_km = data.distance_km
    if (data.eta_minutes != null) target.eta_minutes = data.eta_minutes
  }
}

function sendCurrentGpsOnce(orderId) {
  if (!navigator.geolocation) {
    errorMessage.value = 'Geolocation is not supported on this device.'
    return
  }
  sendingSingleGps.value = true
  errorMessage.value = ''
  navigator.geolocation.getCurrentPosition(
    async (pos) => {
      try {
        await sendGpsCoordinate(orderId, pos.coords)
        successMessage.value = 'Live GPS location (T) updated on map.'
      } catch (err) {
        errorMessage.value = err.response?.data?.message || 'Unable to send GPS location.'
      } finally {
        sendingSingleGps.value = false
      }
    },
    () => {
      errorMessage.value = 'GPS permission denied or unavailable. Please enable location access.'
      sendingSingleGps.value = false
    },
    { enableHighAccuracy: true, timeout: 10000 }
  )
}

async function updateStatus(orderId, status) {
  updatingOrderId.value = orderId
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.patch(`/diesel-driver/orders/${orderId}/status`, { status })
    successMessage.value = data.message
    if (status === 'out_for_delivery') {
      sendCurrentGpsOnce(orderId)
      startLiveGps(orderId)
    } else if (status === 'delivered') {
      stopLiveGps()
    }
    await loadAssignedOrders(true)
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to update delivery status.'
  } finally {
    updatingOrderId.value = null
  }
}

function startLiveGps(orderId) {
  if (!navigator.geolocation) {
    errorMessage.value = 'Geolocation is not supported on this device.'
    return
  }
  stopLiveGps()
  sharingOrderId.value = orderId

  watchId = navigator.geolocation.watchPosition(
    async (pos) => {
      try {
        await sendGpsCoordinate(orderId, pos.coords)
      } catch {
        // Silent retry on next GPS tick
      }
    },
    () => {
      errorMessage.value = 'GPS permission denied or unavailable. Please enable location sharing.'
      stopLiveGps()
    },
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
  )
}

function stopLiveGps() {
  if (watchId !== null && navigator.geolocation) {
    navigator.geolocation.clearWatch(watchId)
    watchId = null
  }
  sharingOrderId.value = null
}

function navigationUrl(order) {
  if (order.current_driver_lat != null && order.delivery_lat != null) {
    return `https://www.google.com/maps/dir/?api=1&origin=${order.current_driver_lat},${order.current_driver_lng}&destination=${order.delivery_lat},${order.delivery_lng}&travelmode=driving`
  }
  if (order.delivery_lat != null && order.delivery_lng != null) {
    return `https://www.google.com/maps/dir/?api=1&destination=${order.delivery_lat},${order.delivery_lng}&travelmode=driving`
  }
  return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(order.delivery_address || '')}`
}

onMounted(loadAssignedOrders)
onUnmounted(stopLiveGps)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-gradient-to-r from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-lg">
      <div>
        <h1 class="text-2xl font-extrabold">Diesel Driver Delivery Panel</h1>
        <p class="mt-1 text-xs text-sky-100">
          View assigned diesel tanker deliveries, track live T → D route on Google Maps, share GPS, and complete deliveries.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <button
          type="button"
          @click="loadAssignedOrders(false)"
          class="inline-flex items-center gap-1 rounded-xl bg-white/15 px-3 py-2 text-xs font-bold text-white hover:bg-white/25 cursor-pointer"
        >
          <RefreshCw class="h-3.5 w-3.5" />
          Refresh
        </button>
        <RouterLink to="/diesel-delivery" class="rounded-xl bg-white/15 px-4 py-2 text-xs font-bold text-white hover:bg-white/25">
          ← Diesel Home
        </RouterLink>
      </div>
    </div>

    <!-- Driver Profile Summary -->
    <div v-if="driverProfiles.length > 0" class="mt-4 grid gap-3 sm:grid-cols-2">
      <div
        v-for="prof in driverProfiles"
        :key="prof.id"
        class="flex items-center justify-between rounded-2xl border border-sky-200 bg-sky-50/70 px-4 py-3 text-xs"
      >
        <div>
          <p class="font-extrabold text-slate-900">{{ prof.name }} • {{ prof.license_number }}</p>
          <p class="text-slate-600">
            {{ prof.distributor?.company_name || 'Authorized Distributor' }}
            <span v-if="prof.vehicle"> • {{ prof.vehicle.registration_number }} ({{ prof.vehicle.tanker_capacity_liters }} Ltr)</span>
          </p>
        </div>
        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-bold text-emerald-700">Active Driver</span>
      </div>
    </div>

    <div v-if="errorMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">
      <AlertCircle class="h-4 w-4 shrink-0" />
      <span>{{ errorMessage }}</span>
    </div>
    <div v-if="successMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
      <CheckCircle2 class="h-4 w-4 shrink-0" />
      <span>{{ successMessage }}</span>
    </div>

    <div v-if="loading" class="mt-6 text-sm text-slate-500">Loading assigned deliveries...</div>
    <div v-else-if="orders.length === 0" class="mt-6 rounded-3xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
      No diesel deliveries assigned to your account yet. Make sure your driver email or phone matches the one registered by the Distributor.
    </div>

    <div v-else class="mt-6 space-y-5">
      <div v-for="order in orders" :key="order.id" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="text-xs font-bold text-slate-500">{{ order.order_number }} • {{ order.service_type === 'bulk' ? 'Bulk Supply' : 'Standard Delivery' }}</p>
            <h2 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
              <Fuel class="h-4 w-4 text-sky-600" />
              {{ Number(order.quantity_liters).toLocaleString() }} Ltr Diesel • {{ order.customer_name }}
            </h2>
          </div>
          <span
            class="rounded-full px-3 py-1 text-xs font-bold uppercase"
            :class="
              order.status === 'delivered'
                ? 'bg-emerald-100 text-emerald-700'
                : order.status === 'out_for_delivery'
                ? 'bg-sky-100 text-sky-700'
                : 'bg-amber-100 text-amber-800'
            "
          >
            {{ order.status.replace(/_/g, ' ') }}
          </span>
        </div>

        <div class="grid gap-2 text-xs text-slate-600 sm:grid-cols-2">
          <p class="flex items-start gap-1.5">
            <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-600" />
            <span><strong>Destination (D):</strong> {{ order.delivery_address }}</span>
          </p>
          <p class="flex items-center gap-2">
            <Clock class="h-3.5 w-3.5 text-slate-400" />
            <span>Schedule: <strong>{{ order.delivery_date }}</strong> at <strong>{{ order.delivery_time }}</strong></span>
          </p>
        </div>

        <!-- Live Google Map (T -> D) for Active Deliveries -->
        <div v-if="['driver_assigned', 'out_for_delivery'].includes(order.status)" class="space-y-2">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="font-bold text-slate-700">
              Live Delivery Map (T: Tanker GPS → D: Customer Location)
            </span>
            <span v-if="order.distance_km || order.eta_minutes" class="font-semibold text-sky-700">
              <template v-if="order.distance_km">{{ order.distance_km }} km</template>
              <template v-if="order.eta_minutes"> • ETA ~{{ order.eta_minutes }} mins</template>
            </span>
          </div>

          <DieselLiveMap
            :driver-lat="order.current_driver_lat"
            :driver-lng="order.current_driver_lng"
            :delivery-lat="order.delivery_lat"
            :delivery-lng="order.delivery_lng"
            :delivery-address="order.delivery_address"
            :driver-name="order.assigned_driver?.name || 'Tanker Driver'"
          />
        </div>

        <!-- Action Buttons -->
        <div class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
          <a
            :href="`tel:${order.mobile_number}`"
            class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100"
          >
            <Phone class="h-3.5 w-3.5 text-emerald-600" />
            Call Customer ({{ order.mobile_number }})
          </a>

          <a
            :href="navigationUrl(order)"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex items-center gap-1 rounded-xl border border-sky-200 bg-sky-50 px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-100"
          >
            Open T → D Route
            <ExternalLink class="h-3.5 w-3.5" />
          </a>

          <button
            v-if="order.status === 'driver_assigned'"
            type="button"
            @click="updateStatus(order.id, 'out_for_delivery')"
            :disabled="updatingOrderId === order.id"
            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-sky-700 cursor-pointer"
          >
            <Truck class="h-3.5 w-3.5" />
            Start Delivery &amp; Share GPS
          </button>

          <button
            v-if="['driver_assigned', 'out_for_delivery'].includes(order.status)"
            type="button"
            @click="sendCurrentGpsOnce(order.id)"
            :disabled="sendingSingleGps"
            class="inline-flex items-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-bold text-indigo-700 hover:bg-indigo-100 cursor-pointer"
          >
            <Navigation class="h-3.5 w-3.5" />
            {{ sendingSingleGps ? 'Updating GPS...' : 'Ping GPS Now' }}
          </button>

          <button
            v-if="order.status === 'out_for_delivery' && sharingOrderId !== order.id"
            type="button"
            @click="startLiveGps(order.id)"
            class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-indigo-700 cursor-pointer"
          >
            <Navigation class="h-3.5 w-3.5" />
            Resume Live GPS
          </button>

          <button
            v-if="sharingOrderId === order.id"
            type="button"
            @click="stopLiveGps"
            class="inline-flex items-center gap-1.5 rounded-xl bg-amber-100 px-3 py-1.5 text-xs font-bold text-amber-800 cursor-pointer"
          >
            Live GPS Active (Click to Pause)
          </button>

          <button
            v-if="order.status === 'out_for_delivery'"
            type="button"
            @click="updateStatus(order.id, 'delivered')"
            :disabled="updatingOrderId === order.id"
            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer"
          >
            <CheckCircle2 class="h-3.5 w-3.5" />
            Mark Delivered
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
