<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertCircle,
  CheckCircle2,
  Fuel,
  Plus,
  ShieldCheck,
  Truck,
  UserPlus,
} from 'lucide-vue-next'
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
})

const driverForm = reactive({
  name: '',
  mobile_number: '',
  email: '',
  license_number: '',
  vehicle_id: '',
  profile_photo_url: '',
})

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

async function addVehicle() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post('/diesel-distributor/vehicles', vehicleForm)
    successMessage.value = data.message
    vehicleForm.registration_number = ''
    vehicleForm.pesc_approval_number = ''
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to add vehicle.'
  }
}

async function addDriver() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post('/diesel-distributor/drivers', {
      ...driverForm,
      vehicle_id: driverForm.vehicle_id ? Number(driverForm.vehicle_id) : null,
    })
    successMessage.value = data.message
    driverForm.name = ''
    driverForm.mobile_number = ''
    driverForm.email = ''
    driverForm.license_number = ''
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to add driver.'
  }
}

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
      <div v-if="activeTab === 'fleet'" class="grid gap-6 md:grid-cols-2">
        <form @submit.prevent="addVehicle" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
            <Truck class="h-4 w-4 text-sky-600" /> Add Tanker Vehicle
          </h3>
          <input v-model="vehicleForm.registration_number" required placeholder="Registration Number (e.g. GJ01AB1234)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
          <input v-model="vehicleForm.vehicle_type" required placeholder="Vehicle Type (e.g. Diesel Tanker)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model.number="vehicleForm.tanker_capacity_liters" type="number" min="100" required placeholder="Tanker Capacity (Ltr)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model="vehicleForm.pesc_approval_number" placeholder="PESO Approval Number (Optional)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white cursor-pointer">
            <Plus class="h-3.5 w-3.5" /> Add Vehicle
          </button>
        </form>

        <form @submit.prevent="addDriver" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
          <h3 class="flex items-center gap-2 text-base font-extrabold text-slate-900">
            <UserPlus class="h-4 w-4 text-sky-600" /> Add Delivery Driver
          </h3>
          <input v-model="driverForm.name" required placeholder="Driver Name" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model="driverForm.mobile_number" required placeholder="Mobile Number" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model="driverForm.email" type="email" placeholder="Driver Account Email (for Driver Panel login)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model="driverForm.license_number" required placeholder="Driving License Number" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
          <select v-model="driverForm.vehicle_id" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
            <option value="">Assign Default Vehicle (Optional)</option>
            <option v-for="v in distributor.vehicles" :key="v.id" :value="v.id">{{ v.registration_number }} ({{ v.tanker_capacity_liters }} Ltr)</option>
          </select>
          <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-slate-900 px-4 py-2 text-xs font-bold text-white cursor-pointer">
            <Plus class="h-3.5 w-3.5" /> Add Driver
          </button>
        </form>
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
