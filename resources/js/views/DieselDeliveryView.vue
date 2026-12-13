<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  Calendar,
  CheckCircle2,
  Clock,
  Droplets,
  Factory,
  Fuel,
  MapPin,
  Navigation,
  Phone,
  ShieldCheck,
  Truck,
  User,
} from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import LocationAutocomplete from '../components/LocationAutocomplete.vue'
import DieselLiveMap from '../components/DieselLiveMap.vue'

const auth = useAuthStore()

const loading = ref(true)
const errorMessage = ref('')
const settings = ref({
  standard_price_per_liter: 92.5,
  bulk_price_per_liter: 89.0,
  delivery_charge_standard: 150,
  delivery_charge_bulk: 500,
  tax_percent: 5,
  allowed_payment_methods: ['upi', 'online', 'cash'],
})
const distributors = ref([])
const myOrders = ref([])
const nowMs = ref(Date.now())

const STANDARD_PRESETS = [20, 50, 100, 250, 500]
const BULK_PRESETS = [1000, 2000, 5000, 10000]

const STATUS_STEPS = [
  { key: 'order_placed', label: 'Order Placed' },
  { key: 'order_accepted', label: 'Order Accepted' },
  { key: 'driver_assigned', label: 'Driver Assigned' },
  { key: 'out_for_delivery', label: 'Out for Delivery' },
  { key: 'delivered', label: 'Delivered' },
]

const todayDate = new Date().toISOString().split('T')[0]

const orderForm = reactive({
  service_type: 'delivery', // 'delivery' | 'bulk'
  customer_name: auth.user?.name || '',
  mobile_number: auth.user?.phone || '',
  diesel_type: 'Standard Diesel (HSD)',
  quantity_liters: 50,
  delivery_address: '',
  delivery_lat: null,
  delivery_lng: null,
  delivery_date: todayDate,
  delivery_time: '10:00',
  vehicle_machinery_details: '',
  payment_method: 'upi',
  distributor_id: '',
  transaction_ref: '',
})

const bulkCustomMode = ref(false)
const submittingOrder = ref(false)
const orderSuccess = ref('')
const orderError = ref('')
const cancellingOrderId = ref(null)
const idempotencyKey = ref(generateIdempotencyKey())

let clockTimer = null
let trackingTimer = null

function generateIdempotencyKey() {
  return `gz_${Date.now()}_${Math.random().toString(36).slice(2, 10)}`
}

watch(
  () => auth.user,
  (u) => {
    if (u) {
      if (!orderForm.customer_name) orderForm.customer_name = u.name || ''
      if (!orderForm.mobile_number) orderForm.mobile_number = u.phone || ''
    }
  },
  { immediate: true }
)

function selectServiceType(type) {
  orderForm.service_type = type
  orderError.value = ''
  if (type === 'bulk') {
    orderForm.diesel_type = 'Bulk Industrial Diesel (HSD)'
    if (Number(orderForm.quantity_liters) < 1000) {
      orderForm.quantity_liters = 1000
    }
    bulkCustomMode.value = false
  } else {
    orderForm.diesel_type = 'Standard Diesel (HSD)'
    if (Number(orderForm.quantity_liters) >= 1000) {
      orderForm.quantity_liters = 50
    }
  }
}

function selectBulkPreset(qty) {
  bulkCustomMode.value = false
  orderForm.quantity_liters = qty
}

const selectedDistributor = computed(() =>
  distributors.value.find((d) => Number(d.id) === Number(orderForm.distributor_id)) || null
)

const activePricePerLiter = computed(() => {
  const isBulk = orderForm.service_type === 'bulk'
  if (selectedDistributor.value) {
    return isBulk
      ? Number(selectedDistributor.value.bulk_per_liter_price)
      : Number(selectedDistributor.value.per_liter_price)
  }
  return isBulk
    ? Number(settings.value.bulk_price_per_liter)
    : Number(settings.value.standard_price_per_liter)
})

const applicableDeliveryCharge = computed(() =>
  orderForm.service_type === 'bulk'
    ? Number(settings.value.delivery_charge_bulk)
    : Number(settings.value.delivery_charge_standard)
)

const subtotalAmount = computed(() => {
  const qty = Math.max(0, Number(orderForm.quantity_liters) || 0)
  return Math.round(qty * activePricePerLiter.value * 100) / 100
})

const taxAmount = computed(() => {
  return Math.round(((subtotalAmount.value * Number(settings.value.tax_percent)) / 100) * 100) / 100
})

const totalPayableAmount = computed(() => {
  return Math.round((subtotalAmount.value + applicableDeliveryCharge.value + taxAmount.value) * 100) / 100
})

async function loadDieselDelivery(silent = false) {
  if (!silent) loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get('/diesel-delivery')
    if (data.settings) {
      settings.value = data.settings
      if (!data.settings.allowed_payment_methods?.includes(orderForm.payment_method)) {
        orderForm.payment_method = data.settings.allowed_payment_methods?.[0] || 'upi'
      }
    }
    distributors.value = data.distributors || []
    myOrders.value = data.my_orders || []
  } catch (err) {
    if (!silent) {
      errorMessage.value = err.response?.data?.message || 'Unable to load Diesel Delivery & Distributor data.'
    }
  } finally {
    if (!silent) loading.value = false
  }
}

function handlePlaceSelected(place) {
  if (!place) return
  orderForm.delivery_address = place.formattedAddress || place.name || orderForm.delivery_address
  orderForm.delivery_lat = place.lat ?? null
  orderForm.delivery_lng = place.lng ?? null
}

function useCurrentBrowserLocation() {
  if (!navigator.geolocation) {
    orderError.value = 'Geolocation is not supported by your browser.'
    return
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      orderForm.delivery_lat = Number(pos.coords.latitude.toFixed(7))
      orderForm.delivery_lng = Number(pos.coords.longitude.toFixed(7))
      if (!orderForm.delivery_address.trim()) {
        orderForm.delivery_address = `GPS (${orderForm.delivery_lat}, ${orderForm.delivery_lng})`
      }
    },
    () => {
      orderError.value = 'Unable to access GPS location. Please allow location permission or enter address manually.'
    }
  )
}

async function submitOrder() {
  orderSuccess.value = ''
  orderError.value = ''

  const qty = Number(orderForm.quantity_liters)
  if (orderForm.service_type === 'bulk' && qty < 1000) {
    orderError.value = 'Bulk Diesel Supply requires a minimum order of 1,000 Litres.'
    return
  }
  if (orderForm.service_type === 'delivery' && qty < 10) {
    orderError.value = 'Minimum diesel delivery order is 10 Litres.'
    return
  }
  if (!orderForm.delivery_address.trim()) {
    orderError.value = 'Please enter a delivery address.'
    return
  }

  submittingOrder.value = true
  try {
    const { data } = await api.post('/diesel-delivery/orders', {
      service_type: orderForm.service_type,
      customer_name: orderForm.customer_name.trim(),
      mobile_number: orderForm.mobile_number.trim(),
      diesel_type: orderForm.diesel_type,
      fuel_type: 'diesel',
      quantity_liters: qty,
      delivery_address: orderForm.delivery_address.trim(),
      delivery_lat: orderForm.delivery_lat,
      delivery_lng: orderForm.delivery_lng,
      delivery_date: orderForm.delivery_date,
      delivery_time: orderForm.delivery_time,
      vehicle_machinery_details: orderForm.vehicle_machinery_details.trim() || null,
      payment_method: orderForm.payment_method,
      distributor_id: orderForm.distributor_id ? Number(orderForm.distributor_id) : null,
      idempotency_key: idempotencyKey.value,
      transaction_ref: orderForm.transaction_ref.trim() || null,
    })
    orderSuccess.value = `${data.message} Order #${data.order.order_number} confirmed.`
    idempotencyKey.value = generateIdempotencyKey()
    orderForm.transaction_ref = ''
    await loadDieselDelivery(true)
  } catch (err) {
    orderError.value = err.response?.data?.message || 'Unable to place diesel order.'
  } finally {
    submittingOrder.value = false
  }
}

function canCancelWithin10Min(order) {
  if (order.status !== 'order_placed' || !order.cancel_deadline_at) return false
  return nowMs.value <= new Date(order.cancel_deadline_at).getTime()
}

function remainingCancelText(order) {
  if (!order.cancel_deadline_at) return ''
  const diffSec = Math.max(0, Math.floor((new Date(order.cancel_deadline_at).getTime() - nowMs.value) / 1000))
  const m = Math.floor(diffSec / 60)
  const s = diffSec % 60
  return `${m}:${String(s).padStart(2, '0')}`
}

async function handleCancelOrder(orderId) {
  cancellingOrderId.value = orderId
  try {
    await api.post(`/diesel-delivery/orders/${orderId}/cancel`, {
      reason: 'Cancelled by customer within 10-minute window',
    })
    await loadDieselDelivery(true)
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to cancel order.'
  } finally {
    cancellingOrderId.value = null
  }
}

function stepIndex(status) {
  return STATUS_STEPS.findIndex((s) => s.key === status)
}

function statusBadgeClass(status) {
  if (status === 'delivered') return 'bg-emerald-100 text-emerald-700'
  if (status === 'out_for_delivery') return 'bg-sky-100 text-sky-700'
  if (status === 'driver_assigned' || status === 'order_accepted') return 'bg-indigo-100 text-indigo-700'
  if (status === 'cancelled') return 'bg-rose-100 text-rose-700'
  return 'bg-amber-100 text-amber-800'
}

function formatStatus(status) {
  return String(status || '').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase())
}

onMounted(async () => {
  await loadDieselDelivery()
  clockTimer = setInterval(() => {
    nowMs.value = Date.now()
  }, 1000)
  trackingTimer = setInterval(() => {
    if (auth.isAuthenticated && myOrders.value.some((o) => ['order_accepted', 'driver_assigned', 'out_for_delivery'].includes(o.status))) {
      loadDieselDelivery(true)
    }
  }, 10000)
})

onUnmounted(() => {
  if (clockTimer) clearInterval(clockTimer)
  if (trackingTimer) clearInterval(trackingTimer)
})
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <!-- Hero Header -->
    <div class="animate-banner-bg relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-xl sm:p-8">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full border border-sky-300/30 bg-sky-500/20 px-3 py-1 text-xs font-bold text-sky-100">
            <Fuel class="h-3.5 w-3.5 text-amber-300" />
            GOZOO Authorized Fuel Network
          </span>
          <h1 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-4xl">
            Diesel Delivery &amp; Distributor
          </h1>
          <p class="mt-2 max-w-2xl text-sm text-sky-100/90">
            Order Diesel directly to your location or schedule Bulk Diesel Supply (1,000+ Litres) through Admin-verified petroleum distributors with live GPS tanker tracking.
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <RouterLink
            to="/diesel-distributor"
            class="inline-flex items-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-4 py-2 text-xs font-bold text-white transition hover:bg-white/20"
          >
            <Truck class="h-4 w-4" />
            Distributor Portal
          </RouterLink>
          <RouterLink
            to="/diesel-driver"
            class="inline-flex items-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-4 py-2 text-xs font-bold text-white transition hover:bg-white/20"
          >
            <Navigation class="h-4 w-4" />
            Driver Panel
          </RouterLink>
        </div>
      </div>
    </div>

    <div v-if="errorMessage" class="mt-5 flex items-center gap-2 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
      <AlertCircle class="h-4 w-4 shrink-0" />
      <span>{{ errorMessage }}</span>
    </div>

    <!-- Two Main Services Selector -->
    <div class="mt-6 grid gap-4 sm:grid-cols-2">
      <button
        type="button"
        @click="selectServiceType('delivery')"
        class="flex items-start gap-4 rounded-3xl border-2 p-5 text-left transition cursor-pointer"
        :class="
          orderForm.service_type === 'delivery'
            ? 'border-sky-600 bg-sky-50/80 shadow-md ring-2 ring-sky-500/20'
            : 'border-slate-200 bg-white hover:border-sky-300'
        "
      >
        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-sky-600 text-white">
          <Truck class="h-6 w-6" />
        </div>
        <div>
          <div class="flex items-center gap-2">
            <h2 class="text-base font-extrabold text-slate-900">A. Diesel Delivery</h2>
            <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-[11px] font-bold text-sky-700">
              ₹{{ settings.standard_price_per_liter }}/Ltr
            </span>
          </div>
          <p class="mt-1 text-xs text-slate-600">
            Order diesel at your location. Select required litres (10+ Ltr), delivery date &amp; time, and see final payable price immediately.
          </p>
        </div>
      </button>

      <button
        type="button"
        @click="selectServiceType('bulk')"
        class="flex items-start gap-4 rounded-3xl border-2 p-5 text-left transition cursor-pointer"
        :class="
          orderForm.service_type === 'bulk'
            ? 'border-blue-700 bg-blue-50/80 shadow-md ring-2 ring-blue-500/20'
            : 'border-slate-200 bg-white hover:border-blue-300'
        "
      >
        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-700 text-white">
          <Factory class="h-6 w-6" />
        </div>
        <div>
          <div class="flex items-center gap-2">
            <h2 class="text-base font-extrabold text-slate-900">B. Bulk Diesel Supply</h2>
            <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-[11px] font-bold text-blue-800">
              ₹{{ settings.bulk_price_per_liter }}/Ltr • Min 1,000 Ltr
            </span>
          </div>
          <p class="mt-1 text-xs text-slate-600">
            Direct industrial supply for factories, construction sites, builders &amp; fleets. Instant pricing — no quotation delay.
          </p>
        </div>
      </button>
    </div>

    <!-- Main Grid: Customer Order Form + Live Orders & Tracking -->
    <div class="mt-6 grid gap-6 lg:grid-cols-12">
      <!-- Left: Customer Order Form -->
      <div class="lg:col-span-7">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center justify-between border-b border-slate-100 pb-4">
            <div>
              <h3 class="text-lg font-extrabold text-slate-900">
                {{ orderForm.service_type === 'bulk' ? 'Bulk Diesel Supply Order' : 'Diesel Delivery Order' }}
              </h3>
              <p class="text-xs text-slate-500">
                Authorized suppliers only • Transparent price calculation before confirmation
              </p>
            </div>
            <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800">
              Diesel Only
            </span>
          </div>

          <div v-if="!auth.isAuthenticated" class="mt-5 rounded-2xl border border-sky-200 bg-sky-50 p-5 text-sm text-sky-900">
            <p class="font-bold">Sign in to place your Diesel order</p>
            <p class="mt-1 text-xs text-sky-800">Please sign in with your GOZOO account to order diesel and track live delivery.</p>
            <RouterLink
              to="/login?redirect=/diesel-delivery"
              class="mt-3 inline-flex items-center rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-700"
            >
              Sign In to Continue
            </RouterLink>
          </div>

          <form v-else @submit.prevent="submitOrder" class="mt-5 space-y-4">
            <div v-if="orderSuccess" class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800">
              <CheckCircle2 class="h-4 w-4 shrink-0" />
              <span>{{ orderSuccess }}</span>
            </div>
            <div v-if="orderError" class="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
              <AlertCircle class="h-4 w-4 shrink-0" />
              <span>{{ orderError }}</span>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label class="block text-xs font-bold text-slate-600">Customer Name</label>
                <input
                  v-model="orderForm.customer_name"
                  type="text"
                  required
                  placeholder="Full Name / Company"
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-sky-600 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600">Mobile Number</label>
                <input
                  v-model="orderForm.mobile_number"
                  type="text"
                  required
                  placeholder="10-digit mobile number"
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-sky-600 focus:outline-none"
                />
              </div>
            </div>

            <!-- Diesel Type & Quantity -->
            <div class="grid gap-3 sm:grid-cols-2">
              <div>
                <label class="block text-xs font-bold text-slate-600">Diesel Type</label>
                <div class="mt-1 flex items-center justify-between rounded-xl border border-sky-200 bg-sky-50 px-3.5 py-2 text-sm font-bold text-slate-900">
                  <span class="flex items-center gap-1.5">
                    <Droplets class="h-4 w-4 text-sky-600" />
                    {{ orderForm.diesel_type }}
                  </span>
                  <span class="text-[10px] uppercase text-sky-700">Diesel Only</span>
                </div>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-600">
                  Quantity in Litres {{ orderForm.service_type === 'bulk' ? '(Min 1,000 Ltr)' : '(Min 10 Ltr)' }}
                </label>
                <input
                  v-model.number="orderForm.quantity_liters"
                  type="number"
                  :min="orderForm.service_type === 'bulk' ? 1000 : 10"
                  max="100000"
                  step="1"
                  required
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm font-bold text-slate-900 focus:border-sky-600 focus:outline-none"
                />
              </div>
            </div>

            <!-- Quantity Presets -->
            <div>
              <div class="flex flex-wrap gap-2">
                <template v-if="orderForm.service_type === 'bulk'">
                  <button
                    v-for="qty in BULK_PRESETS"
                    :key="qty"
                    type="button"
                    @click="selectBulkPreset(qty)"
                    class="rounded-xl border px-3 py-1.5 text-xs font-bold transition cursor-pointer"
                    :class="
                      !bulkCustomMode && Number(orderForm.quantity_liters) === qty
                        ? 'border-blue-700 bg-blue-700 text-white'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-blue-400'
                    "
                  >
                    {{ qty.toLocaleString() }} Ltr
                  </button>
                  <button
                    type="button"
                    @click="bulkCustomMode = true"
                    class="rounded-xl border px-3 py-1.5 text-xs font-bold transition cursor-pointer"
                    :class="
                      bulkCustomMode
                        ? 'border-blue-700 bg-blue-700 text-white'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-blue-400'
                    "
                  >
                    Custom (1,000+ Ltr)
                  </button>
                </template>
                <template v-else>
                  <button
                    v-for="qty in STANDARD_PRESETS"
                    :key="qty"
                    type="button"
                    @click="orderForm.quantity_liters = qty"
                    class="rounded-xl border px-3 py-1.5 text-xs font-bold transition cursor-pointer"
                    :class="
                      Number(orderForm.quantity_liters) === qty
                        ? 'border-sky-600 bg-sky-600 text-white'
                        : 'border-slate-200 bg-slate-50 text-slate-700 hover:border-sky-400'
                    "
                  >
                    {{ qty }} Ltr
                  </button>
                </template>
              </div>
            </div>

            <!-- Delivery Address & GPS Location -->
            <div>
              <div class="flex items-center justify-between">
                <label class="block text-xs font-bold text-slate-600">Delivery Address &amp; GPS Location</label>
                <button
                  type="button"
                  @click="useCurrentBrowserLocation"
                  class="text-[11px] font-bold text-sky-600 hover:underline cursor-pointer"
                >
                  Use My Current GPS
                </button>
              </div>
              <div class="mt-1">
                <LocationAutocomplete
                  v-model="orderForm.delivery_address"
                  placeholder="Search site, factory, or delivery address"
                  @place-selected="handlePlaceSelected"
                />
              </div>
              <p v-if="orderForm.delivery_lat != null" class="mt-1 text-[11px] text-emerald-700">
                GPS pinned: {{ orderForm.delivery_lat }}, {{ orderForm.delivery_lng }}
              </p>
            </div>

            <!-- Date, Time & Machinery -->
            <div class="grid gap-3 sm:grid-cols-3">
              <div>
                <label class="block text-xs font-bold text-slate-600">Delivery Date</label>
                <input
                  v-model="orderForm.delivery_date"
                  type="date"
                  :min="todayDate"
                  required
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-sky-600 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600">Delivery Time</label>
                <input
                  v-model="orderForm.delivery_time"
                  type="time"
                  required
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-sky-600 focus:outline-none"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-600">Vehicle / Machinery</label>
                <input
                  v-model="orderForm.vehicle_machinery_details"
                  type="text"
                  placeholder="e.g. DG Set / Excavator / Fleet"
                  class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-sky-600 focus:outline-none"
                />
              </div>
            </div>

            <!-- Payment Method -->
            <div>
              <label class="block text-xs font-bold text-slate-600">Payment Method</label>
              <select
                v-model="orderForm.payment_method"
                class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm uppercase focus:border-sky-600 focus:outline-none"
              >
                <option v-for="m in settings.allowed_payment_methods" :key="m" :value="m">
                  {{ m === 'upi' ? 'UPI' : m === 'online' ? 'Online Payment' : 'Cash on Delivery' }}
                </option>
              </select>
            </div>

            <div v-if="orderForm.payment_method !== 'cash'">
              <label class="block text-xs font-bold text-slate-600">UPI / Online Transaction Reference (Optional)</label>
              <input
                v-model="orderForm.transaction_ref"
                type="text"
                placeholder="Enter UPI / payment ref if paid upfront"
                class="mt-1 w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm focus:border-sky-600 focus:outline-none"
              />
            </div>

            <!-- Automatic Total Breakdown -->
            <div class="rounded-2xl border border-sky-200 bg-sky-50/70 p-4 text-xs">
              <div class="flex justify-between text-slate-600">
                <span>Diesel ({{ Number(orderForm.quantity_liters) || 0 }} Ltr × ₹{{ activePricePerLiter.toFixed(2) }})</span>
                <span class="font-bold text-slate-900">₹{{ subtotalAmount.toLocaleString() }}</span>
              </div>
              <div class="mt-1.5 flex justify-between text-slate-600">
                <span>Delivery Charges</span>
                <span class="font-bold text-slate-900">₹{{ applicableDeliveryCharge.toLocaleString() }}</span>
              </div>
              <div class="mt-1.5 flex justify-between text-slate-600">
                <span>Applicable Taxes ({{ settings.tax_percent }}%)</span>
                <span class="font-bold text-slate-900">₹{{ taxAmount.toLocaleString() }}</span>
              </div>
              <div class="mt-2.5 flex justify-between border-t border-sky-200 pt-2.5 text-sm font-extrabold text-slate-900">
                <span>Total Payable Amount</span>
                <span class="text-sky-700">₹{{ totalPayableAmount.toLocaleString() }}</span>
              </div>
            </div>

            <button
              type="submit"
              :disabled="submittingOrder"
              class="w-full rounded-xl bg-sky-600 px-5 py-3 text-sm font-extrabold text-white shadow-md transition hover:bg-sky-700 disabled:opacity-60 cursor-pointer"
            >
              {{ submittingOrder ? 'Confirming Order...' : `Confirm Order • ₹${totalPayableAmount.toLocaleString()}` }}
            </button>
          </form>
        </div>
      </div>

      <!-- Right: Customer Orders, Progress, 10-Min Cancel & Live GPS Tracking -->
      <div class="lg:col-span-5 space-y-4">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <h3 class="text-base font-extrabold text-slate-900">Your Diesel Orders &amp; Live Tracking</h3>
          <p class="mt-0.5 text-xs text-slate-500">
            Orders can be cancelled within 10 minutes of placement. Cancel button hides automatically after 10 minutes.
          </p>

          <div v-if="loading" class="mt-4 text-xs text-slate-500">Loading orders...</div>
          <div v-else-if="myOrders.length === 0" class="mt-4 rounded-2xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500">
            No diesel orders placed yet.
          </div>

          <div v-else class="mt-4 space-y-4">
            <div
              v-for="order in myOrders"
              :key="order.id"
              class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-xs font-bold text-slate-500">{{ order.order_number }}</p>
                  <p class="text-sm font-extrabold text-slate-900">
                    {{ Number(order.quantity_liters).toLocaleString() }} Ltr • ₹{{ Number(order.total_amount).toLocaleString() }}
                  </p>
                </div>
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold" :class="statusBadgeClass(order.status)">
                  {{ formatStatus(order.status) }}
                </span>
              </div>

              <p class="mt-2 flex items-start gap-1.5 text-xs text-slate-600">
                <MapPin class="mt-0.5 h-3.5 w-3.5 shrink-0 text-sky-600" />
                <span>{{ order.delivery_address }}</span>
              </p>
              <p class="mt-1 flex items-center gap-3 text-[11px] text-slate-500">
                <span class="inline-flex items-center gap-1"><Calendar class="h-3 w-3" /> {{ order.delivery_date }}</span>
                <span class="inline-flex items-center gap-1"><Clock class="h-3 w-3" /> {{ order.delivery_time }}</span>
                <span class="uppercase font-semibold">{{ order.payment_method }} ({{ order.payment?.status || 'pending' }})</span>
              </p>

              <!-- Order Status Progress Bar -->
              <div v-if="order.status !== 'cancelled'" class="mt-3 grid grid-cols-5 gap-1">
                <div
                  v-for="(step, idx) in STATUS_STEPS"
                  :key="step.key"
                  class="rounded-md px-1 py-1 text-center text-[9px] font-bold"
                  :class="
                    idx <= stepIndex(order.status)
                      ? 'bg-sky-600 text-white'
                      : 'bg-slate-200 text-slate-500'
                  "
                >
                  {{ step.label }}
                </div>
              </div>

              <!-- 10-Minute Auto-Hiding Cancel Button -->
              <div v-if="canCancelWithin10Min(order)" class="mt-3 flex items-center justify-between rounded-xl border border-amber-200 bg-amber-50 px-3 py-2">
                <span class="text-[11px] font-semibold text-amber-800">
                  Cancel available for {{ remainingCancelText(order) }}
                </span>
                <button
                  type="button"
                  @click="handleCancelOrder(order.id)"
                  :disabled="cancellingOrderId === order.id"
                  class="rounded-lg bg-rose-600 px-3 py-1 text-[11px] font-bold text-white hover:bg-rose-700 cursor-pointer"
                >
                  {{ cancellingOrderId === order.id ? 'Cancelling...' : 'Cancel Order' }}
                </button>
              </div>

              <!-- Assigned Driver & Live GPS Tracking (Customer Owner Only) -->
              <div v-if="order.assigned_driver" class="mt-3 space-y-2.5 rounded-xl border border-sky-200 bg-white p-3">
                <div class="flex items-center justify-between gap-2">
                  <div class="flex items-center gap-2.5">
                    <img
                      v-if="order.assigned_driver.profile_photo_url"
                      :src="order.assigned_driver.profile_photo_url"
                      alt="Driver"
                      class="h-9 w-9 rounded-full object-cover"
                    />
                    <div v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-sky-100 text-sky-700">
                      <User class="h-4 w-4" />
                    </div>
                    <div>
                      <p class="text-xs font-extrabold text-slate-900">{{ order.assigned_driver.name }}</p>
                      <p class="text-[11px] text-slate-500">
                        {{ order.assigned_vehicle?.registration_number }} • {{ order.assigned_vehicle?.vehicle_type }}
                        ({{ order.assigned_vehicle?.tanker_capacity_liters }} Ltr)
                      </p>
                    </div>
                  </div>

                  <a
                    :href="`tel:${order.assigned_driver.mobile_number}`"
                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-700"
                  >
                    <Phone class="h-3 w-3" />
                    Call Driver
                  </a>
                </div>

                <div v-if="order.eta_minutes || order.distance_km" class="flex items-center gap-3 text-[11px] font-semibold text-sky-700">
                  <span v-if="order.distance_km">Distance: {{ order.distance_km }} km</span>
                  <span v-if="order.eta_minutes">ETA: ~{{ order.eta_minutes }} mins</span>
                </div>

                <DieselLiveMap
                  v-if="['driver_assigned', 'out_for_delivery'].includes(order.status)"
                  :driver-lat="order.current_driver_lat"
                  :driver-lng="order.current_driver_lng"
                  :delivery-lat="order.delivery_lat"
                  :delivery-lng="order.delivery_lng"
                  :delivery-address="order.delivery_address"
                  :driver-name="order.assigned_driver.name"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- Legal & Safety Notice -->
        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-[11px] text-slate-600">
          <p class="flex items-center gap-1.5 font-bold text-slate-800">
            <ShieldCheck class="h-4 w-4 text-sky-600" />
            Authorized Supply &amp; Safety Compliance
          </p>
          <p class="mt-1">
            All diesel deliveries are fulfilled strictly by Admin-verified distributors holding valid petroleum storage, transport, and dispensing licences.
          </p>
        </div>
      </div>
    </div>
  </div>
</template>
