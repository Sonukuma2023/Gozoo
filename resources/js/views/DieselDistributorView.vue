<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  CheckCircle2,
  Fuel,
  MapPin,
  Navigation,
  Pencil,
  Plus,
  RefreshCw,
  ShieldCheck,
  Trash2,
  Truck,
  UserPlus,
} from 'lucide-vue-next'
import DieselLiveMap from '../components/DieselLiveMap.vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()

const loading = ref(true)
const distributor = ref(null)
const orders = ref([])
const payments = ref([])
const errorMessage = ref('')
const successMessage = ref('')
const activeTab = ref('orders')
const editingVehicleId = ref(null)
const editingDriverId = ref(null)
const trackingDrivers = ref([])
const selectedTrackedDriverId = ref(null)
const trackingLoading = ref(false)
let trackingPollTimer = null

const regForm = reactive({
  company_name: '',
  owner_name: auth.user?.name || '',
  mobile_number: auth.user?.phone || '',
  email: auth.user?.email || '',
  gst_number: '',
  petroleum_licence_number: '',
  petroleum_licence_details: '',
  business_address: '',
  service_areas: '',
  authorized_supply_details: '',
  tank_capacity_liters: 10000,
  available_stock_liters: 8000,
  per_liter_price: 92.5,
  bulk_per_liter_price: 89.0,
  delivery_vehicles_summary: '',
  bank_account_holder: '',
  bank_name: '',
  bank_account_number: '',
  bank_ifsc: '',
  upi_id: '',
})

const stockForm = reactive({
  available_stock_liters: 0,
  per_liter_price: 92.5,
  bulk_per_liter_price: 89.0,
})

const vehicleForm = reactive({
  registration_number: '',
  vehicle_type: 'Diesel Tanker Truck',
  tanker_capacity_liters: 5000,
  pesc_approval_number: '',
  is_active: true,
})

const driverForm = reactive({
  name: '',
  mobile_number: '',
  email: '',
  license_number: '',
  vehicle_id: '',
  profile_photo_url: '',
  is_active: true,
})

const selectedTrackedDriver = computed(() =>
  trackingDrivers.value.find((d) => d.id === selectedTrackedDriverId.value) || trackingDrivers.value[0] || null
)

const assignSelection = reactive({})

const newOrders = computed(() => orders.value.filter((o) => o.status === 'order_placed'))
const activeOrders = computed(() =>
  orders.value.filter((o) => ['order_accepted', 'driver_assigned', 'out_for_delivery'].includes(o.status))
)
const historyOrders = computed(() =>
  orders.value.filter((o) => ['delivered', 'cancelled'].includes(o.status))
)

async function loadDashboard() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get('/diesel-distributor/dashboard')
    distributor.value = data.distributor
    orders.value = data.orders || []
    payments.value = data.payments || []
    if (distributor.value) {
      stockForm.available_stock_liters = distributor.value.available_stock_liters
      stockForm.per_liter_price = distributor.value.per_liter_price
      stockForm.bulk_per_liter_price = distributor.value.bulk_per_liter_price
    }
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load distributor dashboard.'
  } finally {
    loading.value = false
  }
}

async function submitRegistration() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post('/diesel-distributor/register', regForm)
    successMessage.value = data.message
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Registration failed.'
  }
}

async function updateStockAndPrice() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.put('/diesel-distributor/stock-price', stockForm)
    successMessage.value = data.message
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to update stock & price.'
  }
}

function resetVehicleForm() {
  editingVehicleId.value = null
  vehicleForm.registration_number = ''
  vehicleForm.vehicle_type = 'Diesel Tanker Truck'
  vehicleForm.tanker_capacity_liters = 5000
  vehicleForm.pesc_approval_number = ''
  vehicleForm.is_active = true
}

function startEditVehicle(veh) {
  editingVehicleId.value = veh.id
  vehicleForm.registration_number = veh.registration_number
  vehicleForm.vehicle_type = veh.vehicle_type
  vehicleForm.tanker_capacity_liters = veh.tanker_capacity_liters
  vehicleForm.pesc_approval_number = veh.pesc_approval_number || ''
  vehicleForm.is_active = veh.is_active !== false
}

async function saveVehicle() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    if (editingVehicleId.value) {
      const { data } = await api.put(`/diesel-distributor/vehicles/${editingVehicleId.value}`, vehicleForm)
      successMessage.value = data.message
    } else {
      const { data } = await api.post('/diesel-distributor/vehicles', vehicleForm)
      successMessage.value = data.message
    }
    resetVehicleForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to save vehicle.'
  }
}

async function deleteVehicle(veh) {
  if (!window.confirm(`Delete tanker vehicle ${veh.registration_number}?`)) return
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.delete(`/diesel-distributor/vehicles/${veh.id}`)
    successMessage.value = data.message
    if (editingVehicleId.value === veh.id) resetVehicleForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to delete vehicle.'
  }
}

function resetDriverForm() {
  editingDriverId.value = null
  driverForm.name = ''
  driverForm.mobile_number = ''
  driverForm.email = ''
  driverForm.license_number = ''
  driverForm.vehicle_id = ''
  driverForm.profile_photo_url = ''
  driverForm.is_active = true
}

function startEditDriver(drv) {
  editingDriverId.value = drv.id
  driverForm.name = drv.name
  driverForm.mobile_number = drv.mobile_number
  driverForm.email = drv.email || ''
  driverForm.license_number = drv.license_number
  driverForm.vehicle_id = drv.vehicle_id || ''
  driverForm.profile_photo_url = drv.profile_photo_url || ''
  driverForm.is_active = drv.is_active !== false
}

async function saveDriver() {
  errorMessage.value = ''
  successMessage.value = ''
  const payload = {
    ...driverForm,
    vehicle_id: driverForm.vehicle_id ? Number(driverForm.vehicle_id) : null,
  }
  try {
    if (editingDriverId.value) {
      const { data } = await api.put(`/diesel-distributor/drivers/${editingDriverId.value}`, payload)
      successMessage.value = data.message
    } else {
      const { data } = await api.post('/diesel-distributor/drivers', payload)
      successMessage.value = data.message
    }
    resetDriverForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to save driver.'
  }
}

async function deleteDriver(drv) {
  if (!window.confirm(`Delete driver ${drv.name}?`)) return
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.delete(`/diesel-distributor/drivers/${drv.id}`)
    successMessage.value = data.message
    if (editingDriverId.value === drv.id) resetDriverForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to delete driver.'
  }
}

async function loadLiveTracking() {
  if (!distributor.value) return
  trackingLoading.value = true
  try {
    const { data } = await api.get('/diesel-distributor/tracking')
    trackingDrivers.value = data.drivers || []
    if (!selectedTrackedDriverId.value && trackingDrivers.value.length > 0) {
      selectedTrackedDriverId.value = trackingDrivers.value[0].id
    }
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load driver live locations.'
  } finally {
    trackingLoading.value = false
  }
}

function trackDriverLive(drv) {
  selectedTrackedDriverId.value = drv.id
  activeTab.value = 'tracking'
}

watch(activeTab, (tab) => {
  if (trackingPollTimer) {
    clearInterval(trackingPollTimer)
    trackingPollTimer = null
  }
  if (tab === 'tracking') {
    loadLiveTracking()
    trackingPollTimer = setInterval(loadLiveTracking, 10000)
  }
})

async function decideOrder(orderId, decision) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/diesel-distributor/orders/${orderId}/decision`, { decision })
    successMessage.value = data.message
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Action failed.'
  }
}

async function assignDriverToOrder(orderId) {
  const sel = assignSelection[orderId] || {}
  if (!sel.driver_id || !sel.vehicle_id) {
    errorMessage.value = 'Please select both driver and tanker vehicle.'
    return
  }
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/diesel-distributor/orders/${orderId}/assign-driver`, {
      driver_id: Number(sel.driver_id),
      vehicle_id: Number(sel.vehicle_id),
    })
    successMessage.value = data.message
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to assign driver.'
  }
}

function ensureAssignModel(orderId) {
  if (!assignSelection[orderId]) {
    assignSelection[orderId] = {
      driver_id: distributor.value?.drivers?.[0]?.id || '',
      vehicle_id: distributor.value?.vehicles?.[0]?.id || '',
    }
  }
  return assignSelection[orderId]
}

onMounted(loadDashboard)

onUnmounted(() => {
  if (trackingPollTimer) {
    clearInterval(trackingPollTimer)
    trackingPollTimer = null
  }
})
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-gradient-to-r from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-lg">
      <div>
        <h1 class="text-2xl font-extrabold">GOZOO Distributor Portal</h1>
        <p class="mt-1 text-xs text-sky-100">
          Register your authorized petroleum distributorship, manage stock, prices, tanker vehicles, drivers &amp; diesel orders.
        </p>
      </div>
      <RouterLink to="/diesel-delivery" class="rounded-xl bg-white/15 px-4 py-2 text-xs font-bold text-white hover:bg-white/25">
        ← Diesel Home
      </RouterLink>
    </div>

    <div v-if="errorMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">
      <AlertCircle class="h-4 w-4 shrink-0" />
      <span>{{ errorMessage }}</span>
    </div>
    <div v-if="successMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
      <CheckCircle2 class="h-4 w-4 shrink-0" />
      <span>{{ successMessage }}</span>
    </div>

    <div v-if="loading" class="mt-8 text-sm text-slate-500">Loading distributor portal...</div>

    <!-- Registration Form if no distributor exists yet -->
    <form v-else-if="!distributor" @submit.prevent="submitRegistration" class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
      <h2 class="text-lg font-extrabold text-slate-900">Distributor Registration</h2>
      <p class="text-xs text-slate-500">All distributor accounts require Admin verification of GST and petroleum licences before supplying diesel.</p>

      <div class="grid gap-3 sm:grid-cols-2">
        <input v-model="regForm.company_name" required placeholder="Company Name" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
        <input v-model="regForm.owner_name" required placeholder="Owner Name" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
        <input v-model="regForm.mobile_number" required placeholder="Mobile Number" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
        <input v-model="regForm.email" type="email" required placeholder="Email Address" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
        <input v-model="regForm.gst_number" required placeholder="GST Number" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm uppercase" />
        <input v-model="regForm.petroleum_licence_number" required placeholder="Petroleum Licence Number" class="rounded-xl border border-slate-300 px-3.5 py-2 text-sm uppercase" />
      </div>

      <input v-model="regForm.petroleum_licence_details" placeholder="Petroleum Licence Details (PESO / Explosive / Storage)" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
      <input v-model="regForm.business_address" required placeholder="Business Address" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
      <input v-model="regForm.service_areas" required placeholder="Service Areas (Cities / Industrial Zones)" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />
      <textarea v-model="regForm.authorized_supply_details" rows="2" placeholder="Authorized Diesel Supply Details" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />

      <div class="grid gap-3 sm:grid-cols-4">
        <div>
          <label class="text-[11px] font-bold text-slate-600">Tank Capacity (Ltr)</label>
          <input v-model.number="regForm.tank_capacity_liters" type="number" min="500" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-600">Available Stock (Ltr)</label>
          <input v-model.number="regForm.available_stock_liters" type="number" min="0" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-600">Selling Price (₹/Ltr)</label>
          <input v-model.number="regForm.per_liter_price" type="number" step="0.1" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-600">Bulk Price (₹/Ltr)</label>
          <input v-model.number="regForm.bulk_per_liter_price" type="number" step="0.1" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        </div>
      </div>

      <input v-model="regForm.delivery_vehicles_summary" placeholder="Delivery Vehicles Summary (e.g. 2x 5000L Bowsers)" class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm" />

      <div class="grid gap-3 sm:grid-cols-5">
        <input v-model="regForm.bank_account_holder" required placeholder="Account Holder" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="regForm.bank_name" required placeholder="Bank Name" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="regForm.bank_account_number" required placeholder="Account Number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="regForm.bank_ifsc" required placeholder="IFSC Code" class="rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
        <input v-model="regForm.upi_id" placeholder="UPI ID (Optional)" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
      </div>

      <button type="submit" class="rounded-xl bg-sky-600 px-6 py-3 text-sm font-extrabold text-white hover:bg-sky-700 cursor-pointer">
        Submit Distributor Registration
      </button>
    </form>

    <!-- Distributor Dashboard -->
    <div v-else class="mt-6 space-y-6">
      <!-- Verification Banner + Stats -->
      <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-lg font-extrabold text-slate-900">{{ distributor.company_name }}</h2>
            <p class="text-xs text-slate-500">
              GST: {{ distributor.gst_number }} • Licence: {{ distributor.petroleum_licence_number }} • {{ distributor.service_areas }}
            </p>
          </div>
          <span
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold uppercase"
            :class="
              distributor.verification_status === 'approved'
                ? 'bg-emerald-100 text-emerald-700'
                : distributor.verification_status === 'rejected'
                ? 'bg-rose-100 text-rose-700'
                : 'bg-amber-100 text-amber-800'
            "
          >
            <ShieldCheck class="h-3.5 w-3.5" />
            {{ distributor.verification_status }}
          </span>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-4">
          <div class="rounded-2xl bg-sky-50 p-3.5">
            <p class="text-[11px] font-bold text-sky-700">Available Stock</p>
            <p class="mt-1 text-xl font-extrabold text-slate-900">{{ Number(distributor.available_stock_liters).toLocaleString() }} Ltr</p>
          </div>
          <div class="rounded-2xl bg-amber-50 p-3.5">
            <p class="text-[11px] font-bold text-amber-700">New Orders</p>
            <p class="mt-1 text-xl font-extrabold text-slate-900">{{ newOrders.length }}</p>
          </div>
          <div class="rounded-2xl bg-indigo-50 p-3.5">
            <p class="text-[11px] font-bold text-indigo-700">Active Deliveries</p>
            <p class="mt-1 text-xl font-extrabold text-slate-900">{{ activeOrders.length }}</p>
          </div>
          <div class="rounded-2xl bg-emerald-50 p-3.5">
            <p class="text-[11px] font-bold text-emerald-700">Payments</p>
            <p class="mt-1 text-xl font-extrabold text-slate-900">{{ payments.length }}</p>
          </div>
        </div>
      </div>

      <!-- Navigation Tabs -->
      <div class="flex flex-wrap gap-2">
        <button
          v-for="tab in [
            { id: 'orders', label: 'Orders & Dispatch' },
            { id: 'fleet', label: 'Drivers & Tanker Vehicles' },
            { id: 'tracking', label: 'Live Driver Tracking' },
            { id: 'stock', label: 'Stock & Price' },
            { id: 'history', label: 'Delivery & Payment History' },
          ]"
          :key="tab.id"
          type="button"
          @click="activeTab = tab.id"
          class="rounded-xl px-4 py-2 text-xs font-bold transition cursor-pointer"
          :class="activeTab === tab.id ? 'bg-sky-600 text-white' : 'bg-white border border-slate-200 text-slate-700'"
        >
          {{ tab.label }}
        </button>
      </div>

      <!-- Orders & Dispatch Tab -->
      <div v-if="activeTab === 'orders'" class="space-y-4">
        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <h3 class="text-base font-extrabold text-slate-900">New &amp; Active Orders</h3>
          <div v-if="newOrders.length + activeOrders.length === 0" class="mt-3 text-xs text-slate-500">
            No pending or active orders right now.
          </div>
          <div v-else class="mt-3 space-y-3">
            <div v-for="order in [...newOrders, ...activeOrders]" :key="order.id" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="font-extrabold text-slate-900">{{ order.order_number }}</span>
                  <span class="ml-2 font-bold text-sky-700">{{ Number(order.quantity_liters).toLocaleString() }} Ltr</span>
                  <span class="ml-2 text-slate-600">• ₹{{ Number(order.total_amount).toLocaleString() }}</span>
                </div>
                <span class="rounded-full bg-sky-100 px-2.5 py-0.5 font-bold uppercase text-sky-800">{{ order.status.replace(/_/g, ' ') }}</span>
              </div>
              <p class="mt-1 text-slate-600">
                Customer: <strong>{{ order.customer_name }}</strong> ({{ order.mobile_number }}) • {{ order.delivery_address }}
              </p>

              <div v-if="order.status === 'order_placed'" class="mt-3 flex gap-2">
                <button type="button" @click="decideOrder(order.id, 'accept')" class="rounded-lg bg-emerald-600 px-3 py-1.5 font-bold text-white hover:bg-emerald-700 cursor-pointer">
                  Accept Order
                </button>
                <button type="button" @click="decideOrder(order.id, 'reject')" class="rounded-lg bg-rose-600 px-3 py-1.5 font-bold text-white hover:bg-rose-700 cursor-pointer">
                  Reject Order
                </button>
              </div>

              <div v-if="order.status === 'order_accepted'" class="mt-3 flex flex-wrap items-center gap-2">
                <select v-model="ensureAssignModel(order.id).driver_id" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                  <option value="">Select Driver</option>
                  <option v-for="drv in distributor.drivers" :key="drv.id" :value="drv.id">{{ drv.name }} ({{ drv.mobile_number }})</option>
                </select>
                <select v-model="ensureAssignModel(order.id).vehicle_id" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5">
                  <option value="">Select Tanker</option>
                  <option v-for="veh in distributor.vehicles" :key="veh.id" :value="veh.id">{{ veh.registration_number }} ({{ veh.tanker_capacity_liters }} Ltr)</option>
                </select>
                <button type="button" @click="assignDriverToOrder(order.id)" class="rounded-lg bg-sky-600 px-3 py-1.5 font-bold text-white hover:bg-sky-700 cursor-pointer">
                  Assign Driver
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Fleet & Drivers Tab -->
      <div v-if="activeTab === 'fleet'" class="space-y-6">
        <div class="grid gap-6 md:grid-cols-2">
          <form @submit.prevent="saveVehicle" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
              <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
                <Truck class="h-4 w-4 text-sky-600" />
                {{ editingVehicleId ? 'Edit Tanker Vehicle' : 'Add Tanker Vehicle' }}
              </h3>
              <button v-if="editingVehicleId" type="button" @click="resetVehicleForm" class="text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">
                Cancel Edit
              </button>
            </div>
            <input v-model="vehicleForm.registration_number" required placeholder="Registration Number (e.g. GJ01AB1234)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
            <input v-model="vehicleForm.vehicle_type" required placeholder="Vehicle Type (e.g. Diesel Tanker)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <input v-model.number="vehicleForm.tanker_capacity_liters" type="number" min="100" required placeholder="Tanker Capacity (Ltr)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <input v-model="vehicleForm.pesc_approval_number" placeholder="PESO Approval Number (Optional)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <label v-if="editingVehicleId" class="flex items-center gap-2 text-xs font-semibold text-slate-700">
              <input v-model="vehicleForm.is_active" type="checkbox" class="rounded border-slate-300" />
              Vehicle Active for Dispatch
            </label>
            <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-700 cursor-pointer">
              <Plus class="h-3.5 w-3.5" /> {{ editingVehicleId ? 'Update Vehicle' : 'Add Vehicle' }}
            </button>
          </form>

          <form @submit.prevent="saveDriver" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
              <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
                <UserPlus class="h-4 w-4 text-sky-600" />
                {{ editingDriverId ? 'Edit Delivery Driver' : 'Add Delivery Driver' }}
              </h3>
              <button v-if="editingDriverId" type="button" @click="resetDriverForm" class="text-xs font-bold text-slate-500 hover:text-slate-800 cursor-pointer">
                Cancel Edit
              </button>
            </div>
            <input v-model="driverForm.name" required placeholder="Driver Name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <input v-model="driverForm.mobile_number" required placeholder="Mobile Number" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <input v-model="driverForm.email" type="email" required placeholder="Driver Email (for Driver Panel login & notifications)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
            <input v-model="driverForm.license_number" required placeholder="Driving License Number" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
            <select v-model="driverForm.vehicle_id" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
              <option value="">Assign Default Vehicle (Optional)</option>
              <option v-for="v in distributor.vehicles" :key="v.id" :value="v.id">{{ v.registration_number }} ({{ v.tanker_capacity_liters }} Ltr)</option>
            </select>
            <label v-if="editingDriverId" class="flex items-center gap-2 text-xs font-semibold text-slate-700">
              <input v-model="driverForm.is_active" type="checkbox" class="rounded border-slate-300" />
              Driver Active
            </label>
            <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white hover:bg-slate-800 cursor-pointer">
              <Plus class="h-3.5 w-3.5" /> {{ editingDriverId ? 'Update Driver' : 'Add Driver' }}
            </button>
          </form>
        </div>

        <!-- Registered Trucks & Drivers Lists -->
        <div class="grid gap-6 md:grid-cols-2">
          <!-- Tanker Vehicles List -->
          <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
              <h3 class="text-base font-extrabold text-slate-900">Tanker Vehicles ({{ distributor.vehicles?.length || 0 }})</h3>
            </div>
            <div v-if="!distributor.vehicles || distributor.vehicles.length === 0" class="mt-3 text-xs text-slate-500">
              No tanker vehicles added yet.
            </div>
            <div v-else class="mt-3 space-y-2.5">
              <div v-for="veh in distributor.vehicles" :key="veh.id" class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 text-xs">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <p class="font-extrabold text-slate-900">{{ veh.registration_number }}</p>
                    <p class="text-slate-600">
                      {{ veh.vehicle_type }} • {{ Number(veh.tanker_capacity_liters).toLocaleString() }} Ltr
                      <span v-if="veh.pesc_approval_number"> • PESO: {{ veh.pesc_approval_number }}</span>
                    </p>
                  </div>
                  <div class="flex items-center gap-1.5">
                    <span
                      class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                      :class="veh.is_active !== false ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                    >
                      {{ veh.is_active !== false ? 'Active' : 'Inactive' }}
                    </span>
                    <button type="button" @click="startEditVehicle(veh)" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">
                      <Pencil class="h-3 w-3" /> Edit
                    </button>
                    <button type="button" @click="deleteVehicle(veh)" class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">
                      <Trash2 class="h-3 w-3" /> Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Drivers List -->
          <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
              <h3 class="text-base font-extrabold text-slate-900">Registered Drivers ({{ distributor.drivers?.length || 0 }})</h3>
            </div>
            <div v-if="!distributor.drivers || distributor.drivers.length === 0" class="mt-3 text-xs text-slate-500">
              No drivers added yet.
            </div>
            <div v-else class="mt-3 space-y-2.5">
              <div v-for="drv in distributor.drivers" :key="drv.id" class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 text-xs">
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <p class="font-extrabold text-slate-900">{{ drv.name }}</p>
                    <p class="text-slate-600">{{ drv.mobile_number }} • {{ drv.email || 'No email' }}</p>
                    <p class="text-slate-500">
                      DL: {{ drv.license_number }}
                      <span v-if="drv.vehicle"> • Tanker: <strong>{{ drv.vehicle.registration_number }}</strong></span>
                    </p>
                  </div>
                  <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" @click="trackDriverLive(drv)" class="inline-flex items-center gap-1 rounded-lg bg-sky-600 px-2.5 py-1 font-bold text-white hover:bg-sky-700 cursor-pointer">
                      <Navigation class="h-3 w-3" /> Track
                    </button>
                    <button type="button" @click="startEditDriver(drv)" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 font-bold text-slate-700 hover:bg-slate-100 cursor-pointer">
                      <Pencil class="h-3 w-3" /> Edit
                    </button>
                    <button type="button" @click="deleteDriver(drv)" class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">
                      <Trash2 class="h-3 w-3" /> Delete
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Live Driver Tracking Tab -->
      <div v-if="activeTab === 'tracking'" class="space-y-4">
        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
                <Navigation class="h-4 w-4 text-sky-600" /> Live Driver Location Tracking
              </h3>
              <p class="text-xs text-slate-500">Select any driver to inspect their real-time GPS location, speed, and active delivery route.</p>
            </div>
            <button type="button" @click="loadLiveTracking" class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
              <RefreshCw class="h-3.5 w-3.5" :class="trackingLoading ? 'animate-spin' : ''" /> Refresh GPS
            </button>
          </div>

          <div v-if="trackingDrivers.length === 0" class="mt-4 text-xs text-slate-500">
            No drivers available to track yet. Add a driver in the Drivers &amp; Tanker Vehicles tab.
          </div>

          <div v-else class="mt-4 grid gap-5 lg:grid-cols-12">
            <div class="space-y-2.5 lg:col-span-5">
              <button
                v-for="drv in trackingDrivers"
                :key="drv.id"
                type="button"
                @click="selectedTrackedDriverId = drv.id"
                class="w-full rounded-2xl border p-3.5 text-left text-xs transition cursor-pointer"
                :class="selectedTrackedDriver?.id === drv.id ? 'border-sky-500 bg-sky-50 shadow-sm' : 'border-slate-200 bg-slate-50 hover:bg-white'"
              >
                <div class="flex items-center justify-between gap-2">
                  <span class="font-extrabold text-slate-900">{{ drv.name }}</span>
                  <span
                    class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                    :class="drv.active_order ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                  >
                    {{ drv.active_order ? drv.active_order.status.replace(/_/g, ' ') : 'Idle' }}
                  </span>
                </div>
                <p class="mt-1 text-slate-600">
                  {{ drv.mobile_number }}
                  <span v-if="drv.vehicle"> • {{ drv.vehicle.registration_number }}</span>
                </p>
                <p v-if="drv.latitude != null && drv.longitude != null" class="mt-1 flex items-center gap-1 font-semibold text-sky-700">
                  <MapPin class="h-3 w-3 shrink-0" />
                  {{ Number(drv.latitude).toFixed(5) }}, {{ Number(drv.longitude).toFixed(5) }}
                  <span v-if="drv.speed_kmh != null" class="text-slate-500">({{ drv.speed_kmh }} km/h)</span>
                </p>
                <p v-else class="mt-1 text-slate-400">No GPS ping recorded yet</p>
                <p v-if="drv.active_order" class="mt-1 text-[11px] text-slate-600">
                  Order <strong>{{ drv.active_order.order_number }}</strong> → {{ drv.active_order.delivery_address }}
                </p>
              </button>
            </div>

            <div class="lg:col-span-7">
              <div v-if="selectedTrackedDriver" class="space-y-3">
                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5 text-xs">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-extrabold text-slate-900">Tracking: {{ selectedTrackedDriver.name }}</span>
                    <span v-if="selectedTrackedDriver.gps_updated_at" class="text-slate-500">
                      Last ping: {{ new Date(selectedTrackedDriver.gps_updated_at).toLocaleString() }}
                    </span>
                  </div>
                  <p v-if="selectedTrackedDriver.active_order" class="mt-1 text-slate-600">
                    Active Delivery: <strong>{{ selectedTrackedDriver.active_order.order_number }}</strong> •
                    {{ selectedTrackedDriver.active_order.customer_name }} ({{ selectedTrackedDriver.active_order.quantity_liters }} Ltr)
                  </p>
                </div>

                <DieselLiveMap
                  v-if="selectedTrackedDriver.latitude != null || selectedTrackedDriver.active_order?.delivery_lat != null"
                  :driver-lat="selectedTrackedDriver.latitude"
                  :driver-lng="selectedTrackedDriver.longitude"
                  :delivery-lat="selectedTrackedDriver.active_order?.delivery_lat ?? null"
                  :delivery-lng="selectedTrackedDriver.active_order?.delivery_lng ?? null"
                  :delivery-address="selectedTrackedDriver.active_order?.delivery_address || ''"
                  :driver-name="selectedTrackedDriver.name"
                />
                <div v-else class="flex h-64 items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-slate-50 text-xs text-slate-500">
                  Waiting for {{ selectedTrackedDriver.name }} to share live GPS from the Diesel Driver Panel.
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Stock & Price Tab -->
      <form v-if="activeTab === 'stock'" @submit.prevent="updateStockAndPrice" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
          <Fuel class="h-4 w-4 text-sky-600" /> Stock &amp; Price Management
        </h3>
        <div class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="text-xs font-bold text-slate-600">Available Stock (Ltr)</label>
            <input v-model.number="stockForm.available_stock_liters" type="number" min="0" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label class="text-xs font-bold text-slate-600">Standard Selling Price (₹/Ltr)</label>
            <input v-model.number="stockForm.per_liter_price" type="number" step="0.1" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
          <div>
            <label class="text-xs font-bold text-slate-600">Bulk Selling Price (₹/Ltr)</label>
            <input v-model.number="stockForm.bulk_per_liter_price" type="number" step="0.1" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          </div>
        </div>
        <button type="submit" class="rounded-xl bg-sky-600 px-5 py-2.5 text-xs font-bold text-white cursor-pointer">
          Save Stock &amp; Pricing
        </button>
      </form>

      <!-- Delivery & Payment History Tab -->
      <div v-if="activeTab === 'history'" class="grid gap-6 md:grid-cols-2">
        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <h3 class="text-base font-extrabold text-slate-900">Delivery History</h3>
          <div v-if="historyOrders.length === 0" class="mt-3 text-xs text-slate-500">No completed or cancelled deliveries yet.</div>
          <div v-else class="mt-3 space-y-2.5">
            <div v-for="o in historyOrders" :key="o.id" class="rounded-xl border border-slate-200 p-3 text-xs">
              <div class="flex justify-between font-bold">
                <span>{{ o.order_number }} • {{ o.quantity_liters }} Ltr</span>
                <span class="uppercase">{{ o.status }}</span>
              </div>
              <p class="mt-1 text-slate-500">{{ o.customer_name }} • {{ o.delivery_address }}</p>
            </div>
          </div>
        </div>

        <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
          <h3 class="text-base font-extrabold text-slate-900">Payment History</h3>
          <div v-if="payments.length === 0" class="mt-3 text-xs text-slate-500">No payments recorded yet.</div>
          <div v-else class="mt-3 space-y-2.5">
            <div v-for="p in payments" :key="p.id" class="rounded-xl border border-slate-200 p-3 text-xs">
              <div class="flex justify-between font-bold">
                <span>{{ p.order?.order_number }} • ₹{{ Number(p.amount).toLocaleString() }}</span>
                <span class="uppercase">{{ p.status }}</span>
              </div>
              <p class="mt-1 text-slate-500 uppercase">{{ p.payment_method }}</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
