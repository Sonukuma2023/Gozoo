<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  AlertCircle,
  CheckCircle2,
  MapPin,
  ShieldCheck,
  Star,
} from 'lucide-vue-next'
import api from '../../services/api'
import { useAuthStore } from '../../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const loading = ref(true)
const vehicle = ref(null)
const settings = ref(null)
const errorMessage = ref('')
const activeImage = ref(0)

const today = new Date().toISOString().split('T')[0]
const tomorrow = new Date(Date.now() + 86400000).toISOString().split('T')[0]

const form = reactive({
  pickup_date: today,
  pickup_time: '09:00',
  return_date: tomorrow,
  return_time: '09:00',
  payment_method: 'online',
  customer_dl_number: '',
  agreement_accepted: false,
})

const availability = ref(null)
const checkingAvailability = ref(false)
const submitting = ref(false)
const bookingError = ref('')
const bookingSuccess = ref('')

const pickupAtStr = computed(() => `${form.pickup_date} ${form.pickup_time}:00`)
const returnAtStr = computed(() => `${form.return_date} ${form.return_time}:00`)

async function loadVehicle() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get(`/rentals/vehicles/${route.params.id}`)
    vehicle.value = data.vehicle
    settings.value = data.settings
    if (data.settings?.supported_payment_methods?.length) {
      form.payment_method = data.settings.supported_payment_methods[0]
    }
    await checkAvailability()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load vehicle details.'
  } finally {
    loading.value = false
  }
}

async function checkAvailability() {
  if (!vehicle.value) return
  checkingAvailability.value = true
  try {
    const { data } = await api.get(`/rentals/vehicles/${vehicle.value.id}/availability`, {
      params: { pickup_at: pickupAtStr.value, return_at: returnAtStr.value },
    })
    availability.value = data
  } catch (err) {
    availability.value = { available: false, message: err.response?.data?.message || 'Unavailable for selected dates.' }
  } finally {
    checkingAvailability.value = false
  }
}

watch(() => [form.pickup_date, form.pickup_time, form.return_date, form.return_time], checkAvailability)

async function submitBooking() {
  bookingError.value = ''
  bookingSuccess.value = ''
  if (!form.agreement_accepted) {
    bookingError.value = 'You must accept the Self-Drive Rental Agreement before booking.'
    return
  }

  submitting.value = true
  try {
    const { data } = await api.post('/rentals/bookings', {
      vehicle_id: vehicle.value.id,
      pickup_at: pickupAtStr.value,
      return_at: returnAtStr.value,
      payment_method: form.payment_method,
      customer_dl_number: form.customer_dl_number.trim() || null,
      agreement_accepted: form.agreement_accepted,
    })
    bookingSuccess.value = `${data.message} Booking #${data.booking.booking_number}`
    setTimeout(() => router.push('/rentals/my-bookings'), 1200)
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Unable to create booking.'
  } finally {
    submitting.value = false
  }
}

onMounted(loadVehicle)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <RouterLink to="/rentals" class="text-xs font-bold text-sky-600 hover:underline">← Back to Rentals</RouterLink>

    <div v-if="loading" class="mt-6 text-sm text-slate-500">Loading vehicle details...</div>
    <div v-else-if="errorMessage" class="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-700">
      {{ errorMessage }}
    </div>

    <div v-else-if="vehicle" class="mt-4 grid gap-6 lg:grid-cols-12">
      <!-- Left: Gallery, Specs, Policies, Reviews -->
      <div class="lg:col-span-7 space-y-6">
        <div class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
          <div class="h-72 bg-slate-100">
            <img
              v-if="vehicle.images?.length"
              :src="vehicle.images[activeImage]?.image_path"
              class="h-full w-full object-cover"
            />
            <div v-else class="flex h-full items-center justify-center text-sm text-slate-400">
              No image uploaded
            </div>
          </div>
          <div v-if="vehicle.images?.length > 1" class="flex gap-2 p-3">
            <button
              v-for="(img, idx) in vehicle.images"
              :key="img.id"
              type="button"
              @click="activeImage = idx"
              class="h-14 w-20 overflow-hidden rounded-xl border-2 cursor-pointer"
              :class="activeImage === idx ? 'border-sky-600' : 'border-transparent'"
            >
              <img :src="img.image_path" class="h-full w-full object-cover" />
            </button>
          </div>
        </div>

        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <span class="rounded-full bg-sky-100 px-3 py-0.5 text-[11px] font-bold uppercase text-sky-700">
                {{ vehicle.vehicle_type }} • Self-Drive
              </span>
              <h1 class="mt-2 text-2xl font-extrabold text-slate-900">
                {{ vehicle.brand }} {{ vehicle.model }} ({{ vehicle.year }})
              </h1>
              <p class="mt-1 flex items-center gap-1.5 text-xs text-slate-600">
                <MapPin class="h-3.5 w-3.5 text-sky-600" />
                {{ vehicle.pickup_address }}, {{ vehicle.city }}
              </p>
            </div>
            <div class="text-right">
              <p class="text-2xl font-extrabold text-sky-700">₹{{ Number(vehicle.daily_price).toLocaleString() }}</p>
              <p class="text-xs text-slate-500">per day • Deposit ₹{{ Number(vehicle.security_deposit).toLocaleString() }}</p>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3 rounded-2xl bg-slate-50 p-4 text-xs sm:grid-cols-4">
            <div><span class="text-slate-500">Fuel:</span> <strong>{{ vehicle.fuel_type }}</strong></div>
            <div><span class="text-slate-500">Transmission:</span> <strong>{{ vehicle.transmission }}</strong></div>
            <div><span class="text-slate-500">Color:</span> <strong>{{ vehicle.color }}</strong></div>
            <div v-if="vehicle.vehicle_type === 'car'"><span class="text-slate-500">Seats:</span> <strong>{{ vehicle.seats }} ({{ vehicle.ac ? 'AC' : 'Non-AC' }})</strong></div>
            <div v-else-if="vehicle.engine_cc"><span class="text-slate-500">Engine:</span> <strong>{{ vehicle.engine_cc }} CC</strong></div>
          </div>

          <p v-if="vehicle.description" class="text-sm text-slate-700">{{ vehicle.description }}</p>

          <!-- Owner Verification Badge (No phone or private docs exposed) -->
          <div class="flex items-center justify-between rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 text-xs">
            <div class="flex items-center gap-2">
              <ShieldCheck class="h-5 w-5 text-emerald-600" />
              <div>
                <p class="font-extrabold text-slate-900">Owner: {{ vehicle.owner?.full_name }}</p>
                <p class="text-slate-600">{{ vehicle.owner?.city }}, {{ vehicle.owner?.state }} • KYC &amp; Compliance Verified</p>
              </div>
            </div>
            <span class="inline-flex items-center gap-1 font-bold text-amber-700">
              <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-500" /> {{ Number(vehicle.rating_avg || 0).toFixed(1) }} ({{ vehicle.total_reviews }})
            </span>
          </div>

          <!-- Policies -->
          <div v-if="settings" class="space-y-1.5 border-t border-slate-100 pt-4 text-xs text-slate-600">
            <p><strong>Cancellation Policy:</strong> {{ settings.cancellation_policy }}</p>
            <p><strong>Refund Policy:</strong> {{ settings.refund_policy }}</p>
            <p><strong>Late Return Fee:</strong> ₹{{ vehicle.late_fee_per_hour }}/hr</p>
          </div>
        </div>
      </div>

      <!-- Right: Booking Checkout -->
      <div class="lg:col-span-5">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 class="text-lg font-extrabold text-slate-900">Book This {{ vehicle.vehicle_type === 'bike' ? 'Bike' : 'Car' }}</h2>

          <div v-if="!auth.isAuthenticated" class="mt-4 rounded-2xl border border-sky-200 bg-sky-50 p-4 text-xs text-sky-900">
            <p class="font-bold">Sign in to book</p>
            <RouterLink :to="`/login?redirect=/rentals/vehicles/${vehicle.id}`" class="mt-2 inline-block rounded-xl bg-sky-600 px-4 py-2 font-bold text-white">
              Sign In
            </RouterLink>
          </div>

          <form v-else @submit.prevent="submitBooking" class="mt-4 space-y-3.5">
            <div v-if="bookingSuccess" class="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs font-bold text-emerald-800">
              <CheckCircle2 class="h-4 w-4" /> {{ bookingSuccess }}
            </div>
            <div v-if="bookingError" class="flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs font-bold text-rose-700">
              <AlertCircle class="h-4 w-4" /> {{ bookingError }}
            </div>

            <div class="grid grid-cols-2 gap-2.5 text-xs">
              <div>
                <label class="font-bold text-slate-600">Pickup Date</label>
                <input v-model="form.pickup_date" type="date" :min="today" required class="mt-1 w-full rounded-xl border border-slate-300 px-2.5 py-2" />
              </div>
              <div>
                <label class="font-bold text-slate-600">Pickup Time</label>
                <input v-model="form.pickup_time" type="time" required class="mt-1 w-full rounded-xl border border-slate-300 px-2.5 py-2" />
              </div>
              <div>
                <label class="font-bold text-slate-600">Return Date</label>
                <input v-model="form.return_date" type="date" :min="form.pickup_date" required class="mt-1 w-full rounded-xl border border-slate-300 px-2.5 py-2" />
              </div>
              <div>
                <label class="font-bold text-slate-600">Return Time</label>
                <input v-model="form.return_time" type="time" required class="mt-1 w-full rounded-xl border border-slate-300 px-2.5 py-2" />
              </div>
            </div>

            <div v-if="availability" class="rounded-xl p-3 text-xs" :class="availability.available ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-700'">
              {{ availability.message }}
            </div>

            <div v-if="availability?.pricing" class="space-y-1.5 rounded-2xl border border-sky-200 bg-sky-50/70 p-4 text-xs">
              <div class="flex justify-between"><span>Rental ({{ availability.pricing.rental_duration }})</span><strong>₹{{ availability.pricing.rental_amount.toLocaleString() }}</strong></div>
              <div class="flex justify-between"><span>Platform Fee</span><strong>₹{{ availability.pricing.platform_fee.toLocaleString() }}</strong></div>
              <div class="flex justify-between"><span>Refundable Security Deposit</span><strong>₹{{ availability.pricing.security_deposit.toLocaleString() }}</strong></div>
              <div class="flex justify-between border-t border-sky-200 pt-2 text-sm font-extrabold text-sky-800">
                <span>Total Payable</span><span>₹{{ availability.pricing.total_amount.toLocaleString() }}</span>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600">Driving Licence Number</label>
              <input v-model="form.customer_dl_number" required placeholder="e.g. GJ01-20200012345" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase" />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600">Payment Method</label>
              <select v-model="form.payment_method" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                <option v-for="m in settings?.supported_payment_methods || ['online', 'cash_on_pickup']" :key="m" :value="m">
                  {{ m === 'online' ? 'Online Payment (Razorpay)' : 'Cash on Pickup' }}
                </option>
              </select>
            </div>

            <label class="flex items-start gap-2 text-xs text-slate-600">
              <input v-model="form.agreement_accepted" type="checkbox" class="mt-0.5" />
              <span>I accept the GOZOO Self-Drive Rental Agreement, damage &amp; late-return terms, and hold a valid Driving Licence.</span>
            </label>

            <button
              type="submit"
              :disabled="submitting || !availability?.available"
              class="w-full rounded-xl bg-sky-600 py-3 text-sm font-extrabold text-white hover:bg-sky-700 disabled:opacity-50 cursor-pointer"
            >
              {{ submitting ? 'Submitting Request...' : 'Request Self-Drive Booking' }}
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>
