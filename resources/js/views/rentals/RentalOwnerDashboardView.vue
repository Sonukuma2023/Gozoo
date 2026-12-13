<script setup>
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { AlertCircle, CheckCircle2, Plus, ShieldCheck } from 'lucide-vue-next'
import api from '../../services/api'
import LocationAutocomplete from '../../components/LocationAutocomplete.vue'

const loading = ref(true)
const dashboard = ref(null)
const errorMessage = ref('')
const successMessage = ref('')
const activeTab = ref('vehicles')

const kycForm = reactive({
  full_name: '',
  phone: '',
  address: '',
  city: '',
  state: '',
  bank_account_holder: '',
  bank_name: '',
  bank_account_number: '',
  bank_ifsc: '',
  upi_id: '',
  aadhaar_number: '',
  pan_number: '',
})

const vehicleForm = reactive({
  vehicle_type: 'car',
  brand: '',
  model: '',
  year: 2024,
  registration_number: '',
  fuel_type: 'Petrol',
  transmission: 'Manual',
  color: 'White',
  seats: 5,
  ac: true,
  engine_cc: 150,
  mileage: '',
  daily_price: 1500,
  hourly_price: 200,
  security_deposit: 2000,
  minimum_rental_hours: 4,
  maximum_rental_days: 30,
  late_fee_per_hour: 150,
  city: '',
  pickup_address: '',
  latitude: null,
  longitude: null,
  description: '',
  image_url: '',
  rc_number: '',
  rc_expiry: '',
  insurance_number: '',
  insurance_expiry: '',
  permit_number: '',
  permit_expiry: '',
})

const otpInputs = reactive({})
const payoutAmount = ref('')

function handleVehicleCitySelected(place) {
  if (!place) return
  vehicleForm.city = place.city || place.name || vehicleForm.city
  if (!vehicleForm.pickup_address && place.formattedAddress) {
    vehicleForm.pickup_address = place.formattedAddress
  }
  if (place.lat != null && vehicleForm.latitude == null) vehicleForm.latitude = place.lat
  if (place.lng != null && vehicleForm.longitude == null) vehicleForm.longitude = place.lng
}

function handleVehicleAddressSelected(place) {
  if (!place) return
  vehicleForm.pickup_address = place.formattedAddress || place.name || vehicleForm.pickup_address
  if (place.city) vehicleForm.city = place.city
  vehicleForm.latitude = place.lat ?? vehicleForm.latitude
  vehicleForm.longitude = place.lng ?? vehicleForm.longitude
}

async function loadOwnerDashboard() {
  loading.value = true
  try {
    const { data } = await api.get('/rentals/owner/dashboard')
    dashboard.value = data
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load owner dashboard.'
  } finally {
    loading.value = false
  }
}

async function submitKyc() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const docs = []
    if (kycForm.aadhaar_number) docs.push({ document_type: 'aadhaar', document_number: kycForm.aadhaar_number })
    if (kycForm.pan_number) docs.push({ document_type: 'pan', document_number: kycForm.pan_number })
    const { data } = await api.post('/rentals/owner/kyc', { ...kycForm, documents: docs })
    successMessage.value = data.message
    await loadOwnerDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'KYC submission failed.'
  }
}

async function addVehicle() {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const payload = {
      ...vehicleForm,
      image_urls: vehicleForm.image_url ? [vehicleForm.image_url] : [],
      documents: [
        { document_type: 'rc', document_number: vehicleForm.rc_number, expiry_date: vehicleForm.rc_expiry || null },
        { document_type: 'insurance', document_number: vehicleForm.insurance_number, expiry_date: vehicleForm.insurance_expiry || null },
        { document_type: 'self_drive_permit', document_number: vehicleForm.permit_number, expiry_date: vehicleForm.permit_expiry || null },
      ],
    }
    const { data } = await api.post('/rentals/owner/vehicles', payload)
    successMessage.value = data.message
    await loadOwnerDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to add vehicle.'
  }
}

async function bookingAction(id, action, body = {}) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/rentals/owner/bookings/${id}/${action}`, body)
    successMessage.value = data.message
    await loadOwnerDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Action failed.'
  }
}

async function requestPayout() {
  try {
    const { data } = await api.post('/rentals/owner/payouts', { amount: Number(payoutAmount.value) })
    successMessage.value = data.message
    payoutAmount.value = ''
    await loadOwnerDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Payout request failed.'
  }
}

onMounted(loadOwnerDashboard)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-gradient-to-r from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-lg">
      <div>
        <h1 class="text-2xl font-extrabold">Rental Vehicle Owner Dashboard</h1>
        <p class="mt-1 text-xs text-sky-100">Register KYC, list Bikes &amp; Cars, verify Pickup/Return OTPs, and manage earnings.</p>
      </div>
      <RouterLink to="/rentals" class="rounded-xl bg-white/15 px-4 py-2 text-xs font-bold text-white">← Rentals Home</RouterLink>
    </div>

    <div v-if="errorMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
      <AlertCircle class="h-4 w-4" /> {{ errorMessage }}
    </div>
    <div v-if="successMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
      <CheckCircle2 class="h-4 w-4" /> {{ successMessage }}
    </div>

    <div v-if="loading" class="mt-6 text-sm text-slate-500">Loading owner dashboard...</div>

    <!-- Owner KYC Form -->
    <form v-else-if="!dashboard?.owner" @submit.prevent="submitKyc" class="mt-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
      <h2 class="text-lg font-extrabold text-slate-900">Owner KYC &amp; Payout Registration</h2>
      <div class="grid gap-3 sm:grid-cols-2">
        <input v-model="kycForm.full_name" required placeholder="Full Name" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.phone" required placeholder="Phone Number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.address" required placeholder="Address" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.city" required placeholder="City" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.state" required placeholder="State" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.aadhaar_number" required placeholder="Aadhaar Number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.pan_number" required placeholder="PAN Number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
        <input v-model="kycForm.upi_id" placeholder="UPI ID" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.bank_account_holder" placeholder="Bank Account Holder" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.bank_name" placeholder="Bank Name" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.bank_account_number" placeholder="Account Number" class="rounded-xl border border-slate-300 px-3 py-2 text-sm" />
        <input v-model="kycForm.bank_ifsc" placeholder="IFSC Code" class="rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
      </div>
      <button type="submit" class="rounded-xl bg-sky-600 px-6 py-2.5 text-sm font-bold text-white cursor-pointer">Submit KYC for Admin Verification</button>
    </form>

    <div v-else class="mt-6 space-y-6">
      <!-- Stats -->
      <div class="grid gap-3 sm:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <p class="text-xs text-slate-500">KYC Status</p>
          <p class="mt-1 flex items-center gap-1 text-base font-extrabold uppercase text-emerald-700">
            <ShieldCheck class="h-4 w-4" /> {{ dashboard.owner.kyc_status }}
          </p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <p class="text-xs text-slate-500">Vehicles (Approved / Total)</p>
          <p class="mt-1 text-base font-extrabold text-slate-900">{{ dashboard.stats.approved_vehicles }} / {{ dashboard.stats.total_vehicles }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <p class="text-xs text-slate-500">Active / Completed Rentals</p>
          <p class="mt-1 text-base font-extrabold text-slate-900">{{ dashboard.stats.active_rentals }} / {{ dashboard.stats.completed_rentals }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4">
          <p class="text-xs text-slate-500">Available Earnings</p>
          <p class="mt-1 text-base font-extrabold text-sky-700">₹{{ Number(dashboard.stats.pending_payouts).toLocaleString() }}</p>
        </div>
      </div>

      <!-- Tabs -->
      <div class="flex flex-wrap gap-2">
        <button v-for="t in ['vehicles', 'add_vehicle', 'bookings', 'payouts']" :key="t" type="button" @click="activeTab = t" class="rounded-xl px-4 py-2 text-xs font-bold uppercase cursor-pointer" :class="activeTab === t ? 'bg-sky-600 text-white' : 'bg-white border border-slate-200 text-slate-700'">
          {{ t.replace('_', ' ') }}
        </button>
      </div>

      <!-- Dynamic Bike/Car Registration -->
      <form v-if="activeTab === 'add_vehicle'" @submit.prevent="addVehicle" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <h2 class="text-base font-extrabold text-slate-900">Dynamic Vehicle Registration (Bike / Car)</h2>
        <div class="grid gap-3 sm:grid-cols-3 text-sm">
          <select v-model="vehicleForm.vehicle_type" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
            <option value="car">Car</option>
            <option value="bike">Bike</option>
          </select>
          <input v-model="vehicleForm.brand" required placeholder="Brand" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model="vehicleForm.model" required placeholder="Model" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model.number="vehicleForm.year" type="number" required placeholder="Year" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model="vehicleForm.registration_number" required placeholder="Reg Number" class="rounded-xl border border-slate-300 px-3 py-2 uppercase" />
          <input v-model="vehicleForm.color" required placeholder="Color" class="rounded-xl border border-slate-300 px-3 py-2" />
          <select v-model="vehicleForm.fuel_type" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
            <option value="Petrol">Petrol</option><option value="Diesel">Diesel</option><option value="Electric">Electric</option><option value="CNG">CNG</option>
          </select>
          <select v-model="vehicleForm.transmission" class="rounded-xl border border-slate-300 bg-white px-3 py-2">
            <option value="Manual">Manual</option><option value="Automatic">Automatic</option>
          </select>

          <!-- Conditional Bike vs Car fields -->
          <input v-if="vehicleForm.vehicle_type === 'bike'" v-model.number="vehicleForm.engine_cc" type="number" placeholder="Engine CC (e.g. 350)" class="rounded-xl border border-slate-300 px-3 py-2" />
          <template v-else>
            <input v-model.number="vehicleForm.seats" type="number" placeholder="Seating Capacity" class="rounded-xl border border-slate-300 px-3 py-2" />
            <label class="flex items-center gap-2 px-2 text-xs font-bold"><input type="checkbox" v-model="vehicleForm.ac" /> Air Conditioned (AC)</label>
          </template>

          <input v-model.number="vehicleForm.daily_price" type="number" required placeholder="Daily Price (₹)" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model.number="vehicleForm.hourly_price" type="number" placeholder="Hourly Price (Optional)" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model.number="vehicleForm.security_deposit" type="number" required placeholder="Security Deposit (₹)" class="rounded-xl border border-slate-300 px-3 py-2" />
          <div class="sm:col-span-1">
            <label class="mb-1 block text-xs font-bold text-slate-600">Pickup City (Google Maps)</label>
            <LocationAutocomplete
              v-model="vehicleForm.city"
              placeholder="Search pickup city"
              @place-selected="handleVehicleCitySelected"
            />
          </div>
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-bold text-slate-600">Pickup Address (Google Maps)</label>
            <LocationAutocomplete
              v-model="vehicleForm.pickup_address"
              placeholder="Search exact pickup address"
              @place-selected="handleVehicleAddressSelected"
            />
            <p v-if="vehicleForm.latitude != null && vehicleForm.longitude != null" class="mt-1 text-[11px] font-semibold text-emerald-700">
              GPS pinned: {{ Number(vehicleForm.latitude).toFixed(5) }}, {{ Number(vehicleForm.longitude).toFixed(5) }}
            </p>
          </div>
          <input v-model="vehicleForm.image_url" placeholder="Vehicle Image URL" class="rounded-xl border border-slate-300 px-3 py-2 sm:col-span-3" />
          <input v-model="vehicleForm.rc_number" required placeholder="RC Document Number" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model="vehicleForm.insurance_number" required placeholder="Insurance Policy Number" class="rounded-xl border border-slate-300 px-3 py-2" />
          <input v-model="vehicleForm.permit_number" required placeholder="Self-Drive Permit Number" class="rounded-xl border border-slate-300 px-3 py-2" />
        </div>
        <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-5 py-2.5 text-xs font-bold text-white cursor-pointer">
          <Plus class="h-4 w-4" /> Submit Vehicle for Admin Approval
        </button>
      </form>

      <!-- My Vehicles -->
      <div v-if="activeTab === 'vehicles'" class="grid gap-4 sm:grid-cols-2">
        <div v-for="v in dashboard.owner.vehicles" :key="v.id" class="rounded-2xl border border-slate-200 bg-white p-4 text-xs">
          <div class="flex justify-between font-extrabold text-slate-900">
            <span>{{ v.brand }} {{ v.model }} ({{ v.registration_number }})</span>
            <span class="uppercase text-sky-700">{{ v.approval_status }}</span>
          </div>
          <p class="mt-1 text-slate-600">₹{{ v.daily_price }}/day • Deposit ₹{{ v.security_deposit }} • {{ v.city }}</p>
        </div>
      </div>

      <!-- Bookings & OTP Handover/Return -->
      <div v-if="activeTab === 'bookings'" class="space-y-3">
        <div v-for="b in dashboard.bookings" :key="b.id" class="rounded-2xl border border-slate-200 bg-white p-4 text-xs space-y-2.5">
          <div class="flex justify-between font-extrabold">
            <span>{{ b.booking_number }} • {{ b.vehicle?.brand }} {{ b.vehicle?.model }} ({{ b.customer?.name }})</span>
            <span class="uppercase text-sky-700">{{ b.booking_status.replace(/_/g, ' ') }}</span>
          </div>
          <p class="text-slate-600">{{ b.pickup_at }} → {{ b.return_at }} • Payment: {{ b.payment_method }} ({{ b.payment_status }})</p>
          <div class="flex flex-wrap gap-2">
            <button v-if="b.booking_status === 'pending_owner'" type="button" @click="bookingAction(b.id, 'accept')" class="rounded-lg bg-emerald-600 px-3 py-1 font-bold text-white cursor-pointer">Accept</button>
            <button v-if="b.booking_status === 'pending_owner'" type="button" @click="bookingAction(b.id, 'reject')" class="rounded-lg bg-rose-600 px-3 py-1 font-bold text-white cursor-pointer">Reject</button>
            <button v-if="b.payment_method === 'cash_on_pickup' && b.payment_status !== 'paid'" type="button" @click="bookingAction(b.id, 'confirm-cash')" class="rounded-lg bg-amber-500 px-3 py-1 font-bold text-slate-950 cursor-pointer">Confirm Cash Received</button>
            <template v-if="b.booking_status === 'confirmed' && b.payment_status === 'paid'">
              <input v-model="(otpInputs[b.id] = otpInputs[b.id] || { otp: '', odo: 1000, fuel: 'Full' }).otp" placeholder="Pickup OTP" class="w-24 rounded-lg border border-slate-300 px-2 py-1" />
              <input v-model.number="otpInputs[b.id].odo" type="number" placeholder="Odometer" class="w-24 rounded-lg border border-slate-300 px-2 py-1" />
              <button type="button" @click="bookingAction(b.id, 'pickup', { otp: otpInputs[b.id].otp, odometer_reading: otpInputs[b.id].odo, fuel_level: otpInputs[b.id].fuel })" class="rounded-lg bg-sky-600 px-3 py-1 font-bold text-white cursor-pointer">Verify Pickup</button>
            </template>
            <template v-if="b.booking_status === 'active_rental'">
              <input v-model="(otpInputs[b.id] = otpInputs[b.id] || { otp: '', odo: 1100, fuel: 'Full' }).otp" placeholder="Return OTP" class="w-24 rounded-lg border border-slate-300 px-2 py-1" />
              <input v-model.number="otpInputs[b.id].odo" type="number" placeholder="Return Odo" class="w-24 rounded-lg border border-slate-300 px-2 py-1" />
              <button type="button" @click="bookingAction(b.id, 'return', { otp: otpInputs[b.id].otp, odometer_reading: otpInputs[b.id].odo, fuel_level: otpInputs[b.id].fuel })" class="rounded-lg bg-indigo-600 px-3 py-1 font-bold text-white cursor-pointer">Verify Return &amp; Settle</button>
            </template>
          </div>
        </div>
      </div>

      <!-- Payouts -->
      <div v-if="activeTab === 'payouts'" class="rounded-2xl border border-slate-200 bg-white p-5 text-xs space-y-3">
        <div class="flex gap-2">
          <input v-model="payoutAmount" type="number" placeholder="Payout amount (₹)" class="rounded-xl border border-slate-300 px-3 py-2" />
          <button type="button" @click="requestPayout" class="rounded-xl bg-sky-600 px-4 py-2 font-bold text-white cursor-pointer">Request Payout</button>
        </div>
        <div v-for="p in dashboard.owner.payouts" :key="p.id" class="flex justify-between rounded-xl border border-slate-100 p-2.5">
          <span>₹{{ p.amount }} • {{ p.status }}</span>
          <span>{{ p.payout_reference || 'Pending' }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
