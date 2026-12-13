<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import {
  AlertCircle,
  ArrowLeft,
  ArrowRight,
  Calendar,
  Check,
  CheckCircle2,
  Clock,
  Lock,
  Mail,
  MapPin,
  Phone,
  Send,
  ShieldCheck,
  Star,
  Users,
  X,
} from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useNotificationsStore } from '../stores/notifications'
import BookingChat from '../components/BookingChat.vue'
import VehicleIcon from '../components/VehicleIcon.vue'
import { formatVehicleType, vehicleTypeBadgeClasses } from '../constants/vehicles'
import { PASSENGER_CANCEL_REASONS } from '../constants/cancellations'

const route = useRoute()
const auth = useAuthStore()
const notificationsStore = useNotificationsStore()
const driverId = computed(() => route.params.id)

const driver = ref(null)
const myBookings = ref([])
const activeBookings = ref([])
const loading = ref(true)
const errorMessage = ref('')
const selectedRideId = ref(route.query.ride_id ? Number(route.query.ride_id) : null)

const isOwnerDriver = computed(() => Boolean(auth.user && driver.value && auth.user.id === driver.value.id))

const bookingForm = reactive({
  seats_requested: 1,
  pickup_note: '',
})
const bookingSubmitting = ref(false)
const cancellingBooking = ref(false)
const confirmCancelBooking = ref(false)
const cancelReason = ref(PASSENGER_CANCEL_REASONS[0])
const cancelNote = ref('')
const bookingSuccess = ref('')
const bookingError = ref('')

const selectedRide = computed(() => {
  if (!driver.value?.rides?.length) return null
  return (
    driver.value.rides.find((r) => r.id === selectedRideId.value) ||
    driver.value.rides[0]
  )
})

const selectedRideActiveBooking = computed(() => {
  if (!selectedRide.value) return null
  return (
    myBookings.value.find(
      (b) => b.ride_id === selectedRide.value.id && ['pending', 'accepted'].includes(b.status)
    ) || null
  )
})

function parseRideWindow(rideObj) {
  if (!rideObj?.journey_date || !rideObj?.departure_time) return null
  const [y, m, d] = String(rideObj.journey_date).split('-').map(Number)
  const [depH, depM] = String(rideObj.departure_time).split(':').map(Number)
  if ([y, m, d, depH, depM].some((n) => Number.isNaN(n))) return null

  const start = new Date(y, m - 1, d, depH, depM, 0, 0)
  let end = null

  if (rideObj.arrival_time && /^\d{1,2}:\d{2}$/.test(String(rideObj.arrival_time).trim())) {
    const [arrH, arrM] = String(rideObj.arrival_time).trim().split(':').map(Number)
    end = new Date(y, m - 1, d, arrH, arrM, 0, 0)
    if (end.getTime() <= start.getTime()) {
      end.setDate(end.getDate() + 1)
    }
  } else {
    let mins = 60
    const label = String(rideObj.duration_label || '')
    const hMatch = label.match(/(\d+)\s*h/i)
    const mMatch = label.match(/(\d+)\s*m/i)
    const parsed = (hMatch ? Number(hMatch[1]) * 60 : 0) + (mMatch ? Number(mMatch[1]) : 0)
    if (parsed > 0) mins = parsed
    end = new Date(start.getTime() + mins * 60 * 1000)
  }

  return { start, end }
}

function formatHm(date) {
  return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

const selectedRideSameDateConflict = computed(() => {
  if (!selectedRide.value || selectedRideActiveBooking.value) return null
  const targetWindow = parseRideWindow(selectedRide.value)
  if (!targetWindow) return null

  const nowMs = Date.now()
  const graceMs = 10 * 60 * 1000

  for (const booking of activeBookings.value) {
    const existingRide = booking.ride
    if (!existingRide || existingRide.id === selectedRide.value.id) continue
    if (existingRide.journey_date !== selectedRide.value.journey_date) continue
    if (existingRide.status !== 'scheduled') continue

    const existingWindow = parseRideWindow(existingRide)
    if (!existingWindow) continue

    const allowFromMs = existingWindow.end.getTime() - graceMs
    if (nowMs >= existingWindow.end.getTime()) continue

    if (nowMs >= existingWindow.start.getTime() && nowMs < allowFromMs) {
      return {
        booking,
        message: `Your current ride (${existingRide.origin_city} → ${existingRide.destination_city}) ends at ${formatHm(existingWindow.end)}. You can book your next ride starting at ${formatHm(new Date(allowFromMs))} (10 minutes before completion).`,
      }
    }

    const beforeStartMs = existingWindow.start.getTime() - graceMs
    if (targetWindow.start.getTime() < allowFromMs && targetWindow.end.getTime() > beforeStartMs) {
      return {
        booking,
        message: `This ride overlaps with your ${booking.status} ride (${existingRide.origin_city} → ${existingRide.destination_city}, ${existingRide.departure_time}–${formatHm(existingWindow.end)}). Next ride can start from ${formatHm(new Date(allowFromMs))}.`,
      }
    }
  }

  return null
})

const estimatedTotal = computed(() => {
  if (!selectedRide.value) return 0
  return selectedRide.value.price_per_seat * (Number(bookingForm.seats_requested) || 1)
})

async function fetchDriver() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get(`/drivers/${driverId.value}`)
    driver.value = data.driver
    myBookings.value = data.my_bookings || []
    activeBookings.value = data.active_bookings || []
    if (!selectedRideId.value && data.driver?.rides?.length) {
      selectedRideId.value = data.driver.rides[0].id
    }
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load driver details.'
  } finally {
    loading.value = false
  }
}

async function submitBookingRequest() {
  if (!selectedRide.value) return

  bookingSubmitting.value = true
  bookingSuccess.value = ''
  bookingError.value = ''

  try {
    const { data } = await api.post('/bookings', {
      ride_id: selectedRide.value.id,
      seats_requested: Number(bookingForm.seats_requested),
      pickup_note: bookingForm.pickup_note.trim() || null,
    })

    bookingSuccess.value = data.message || 'Booking request sent to driver!'
    bookingForm.seats_requested = 1
    bookingForm.pickup_note = ''

    await fetchDriver()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Unable to send booking request.'
  } finally {
    bookingSubmitting.value = false
  }
}

async function handleBookingStatus(bookingId, status) {
  try {
    await api.patch(`/bookings/${bookingId}/status`, { status })
    await fetchDriver()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not update booking request.'
  }
}

async function handleCancelBooking(bookingId) {
  bookingSuccess.value = ''
  bookingError.value = ''

  if (!cancelReason.value) {
    bookingError.value = 'Please select a cancellation reason.'
    return
  }
  if (cancelReason.value === 'Other' && !cancelNote.value.trim()) {
    bookingError.value = 'Please write your reason when selecting Other.'
    return
  }

  cancellingBooking.value = true
  try {
    const { data } = await api.post(`/bookings/${bookingId}/cancel`, {
      reason: cancelReason.value,
      note: cancelNote.value.trim() || null,
    })
    confirmCancelBooking.value = false
    cancelNote.value = ''
    bookingSuccess.value = data.message || 'Booking cancelled directly. Driver has been notified.'
    await fetchDriver()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not cancel booking.'
  } finally {
    cancellingBooking.value = false
  }
}

function statusPillClasses(status) {
  if (status === 'accepted') return 'bg-emerald-100 text-emerald-800'
  if (status === 'rejected' || status === 'cancelled') return 'bg-rose-100 text-rose-800'
  return 'bg-amber-100 text-amber-800'
}

onMounted(fetchDriver)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <RouterLink
        to="/"
        class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-sky-700"
      >
        <ArrowLeft class="h-4 w-4" />
        Back to Ride Search
      </RouterLink>

      <RouterLink
        to="/drivers"
        class="text-sm font-semibold text-sky-600 hover:text-sky-700"
      >
        View All Drivers
      </RouterLink>
    </div>

    <div v-if="loading" class="space-y-4">
      <div class="h-44 animate-pulse rounded-2xl bg-slate-200" />
      <div class="h-64 animate-pulse rounded-2xl bg-slate-200" />
    </div>

    <div
      v-else-if="errorMessage"
      class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-700"
    >
      {{ errorMessage }}
    </div>

    <template v-else-if="driver">
      <!-- Driver Profile Header Card -->
      <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
        <div class="flex flex-col justify-between gap-6 md:flex-row md:items-center">
          <div class="flex items-start gap-4">
            <img
              v-if="driver.avatar_url"
              :src="driver.avatar_url"
              alt=""
              class="h-16 w-16 shrink-0 rounded-2xl object-cover"
            />
            <span
              v-else
              class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-sky-600 text-2xl font-extrabold text-white"
            >
              {{ driver.name?.charAt(0) || 'D' }}
            </span>
            <div>
              <div class="flex flex-wrap items-center gap-2.5">
                <h1 class="text-2xl font-extrabold text-slate-900">{{ driver.name }}</h1>
                <span
                  v-if="driver.driver_profile?.license_verified"
                  class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-0.5 text-xs font-bold text-sky-800"
                >
                  <ShieldCheck class="h-3.5 w-3.5" />
                  Verified Driver
                </span>
              </div>

              <p v-if="driver.bio" class="mt-1.5 text-sm text-slate-600">{{ driver.bio }}</p>

              <div class="mt-3 flex flex-wrap items-center gap-4 text-xs font-medium text-slate-600">
                <span v-if="driver.phone" class="inline-flex items-center gap-1.5">
                  <Phone class="h-3.5 w-3.5 text-sky-600" />
                  {{ driver.phone }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                  <Mail class="h-3.5 w-3.5 text-sky-600" />
                  {{ driver.email }}
                </span>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-4 border-t border-slate-100 pt-4 md:border-t-0 md:pt-0">
            <div class="rounded-xl bg-amber-50 px-4 py-2.5 text-center">
              <p class="flex items-center justify-center gap-1 text-lg font-extrabold text-amber-700">
                <Star class="h-4 w-4 fill-amber-400 text-amber-400" />
                {{ Number(driver.driver_profile?.rating_avg || 5).toFixed(1) }}
              </p>
              <p class="text-[11px] font-semibold text-amber-700/80">Rating</p>
            </div>
            <div class="rounded-xl bg-slate-100 px-4 py-2.5 text-center">
              <p class="text-lg font-extrabold text-slate-900">
                {{ driver.driver_profile?.total_trips || 0 }}
              </p>
              <p class="text-[11px] font-semibold text-slate-500">Trips</p>
            </div>
          </div>
        </div>

        <!-- Vehicles -->
        <div v-if="driver.vehicles?.length" class="mt-5 border-t border-slate-100 pt-4">
          <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Vehicle Details</p>
          <div class="mt-2 flex flex-wrap gap-3">
            <div
              v-for="vehicle in driver.vehicles"
              :key="vehicle.id"
              class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-800"
            >
              <span
                class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-bold"
                :class="vehicleTypeBadgeClasses(vehicle.vehicle_type)"
              >
                <VehicleIcon :type="vehicle.vehicle_type" size-class="h-3.5 w-3.5" />
                {{ formatVehicleType(vehicle.vehicle_type) }}
              </span>
              <span class="font-semibold">{{ vehicle.color }} {{ vehicle.make }} {{ vehicle.model }}</span>
              <span class="rounded bg-white px-2 py-0.5 text-xs font-bold text-slate-700 border border-slate-200">
                {{ vehicle.plate_number }}
              </span>
              <span class="text-xs text-slate-500">· {{ vehicle.seats }} seats</span>
            </div>
          </div>
        </div>
      </section>

      <!-- Main Grid -->
      <div class="mt-6 grid gap-6 lg:grid-cols-12">
        <div class="lg:col-span-7 space-y-4">
          <h2 class="text-lg font-bold text-slate-900">Available Rides by {{ driver.name }}</h2>

          <div
            v-if="!driver.rides?.length"
            class="rounded-2xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500"
          >
            This driver has no upcoming scheduled rides right now.
          </div>

          <button
            v-for="ride in driver.rides"
            :key="ride.id"
            type="button"
            @click="selectedRideId = ride.id"
            class="w-full rounded-2xl border-2 bg-white p-4 text-left transition cursor-pointer"
            :class="
              selectedRide?.id === ride.id
                ? 'border-sky-500 ring-2 ring-sky-500/15'
                : 'border-slate-200 hover:border-slate-300'
            "
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-2 py-0.5 text-sky-700">
                  <Calendar class="h-3.5 w-3.5" />
                  {{ ride.journey_date }}
                </span>
                <span v-if="ride.duration_label" class="inline-flex items-center gap-1">
                  <Clock class="h-3.5 w-3.5" />
                  {{ ride.duration_label }}
                </span>
                <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-bold text-sky-700">
                  Driving: {{ ride.driving_driver_name || driver.name }}
                </span>
              </div>

              <span class="text-lg font-extrabold text-slate-900">
                ₹{{ Number(ride.price_per_seat).toFixed(0) }}
                <span class="text-xs font-normal text-slate-500">/ seat</span>
              </span>
            </div>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
              <div class="flex items-center gap-3">
                <div>
                  <p class="text-sm font-bold text-slate-900">{{ ride.departure_time }}</p>
                  <p class="text-sm font-semibold text-slate-800">{{ ride.origin_city }}</p>
                </div>
                <ArrowRight class="h-4 w-4 text-emerald-600" />
                <div>
                  <p class="text-sm font-bold text-slate-900">{{ ride.arrival_time || '—' }}</p>
                  <p class="text-sm font-semibold text-slate-800">{{ ride.destination_city }}</p>
                </div>
              </div>

              <span
                class="inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-semibold"
                :class="
                  ride.available_seats > 0
                    ? 'bg-emerald-50 text-emerald-700'
                    : 'bg-rose-50 text-rose-700'
                "
              >
                <Users class="h-3.5 w-3.5" />
                {{ ride.available_seats }} seats left
              </span>
            </div>
          </button>

          <!-- Driver Booking Requests Inbox (only visible to owning Driver) -->
          <div
            v-if="isOwnerDriver"
            class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
          >
            <h3 class="text-base font-bold text-slate-900">
              Booking Requests Received ({{ driver.driver_bookings?.length || 0 }})
            </h3>

            <div v-if="!driver.driver_bookings?.length" class="mt-4 text-xs text-slate-400">
              No booking requests sent yet.
            </div>

            <div v-else class="mt-4 space-y-3">
              <div
                v-for="booking in driver.driver_bookings"
                :key="booking.id"
                class="rounded-xl border border-slate-200 bg-slate-50 p-3.5"
              >
                <div class="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <div class="flex items-center gap-2">
                      <span class="text-sm font-bold text-slate-900">{{ booking.passenger_name }}</span>
                      <span
                        class="rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize"
                        :class="statusPillClasses(booking.status)"
                      >
                        {{ booking.status }}
                      </span>
                    </div>
                    <p v-if="booking.ride" class="mt-1 text-xs font-medium text-slate-700">
                      <MapPin class="inline h-3.5 w-3.5 text-sky-600" />
                      {{ booking.ride.origin_city }} → {{ booking.ride.destination_city }}
                      ({{ booking.ride.journey_date }})
                    </p>
                  </div>

                  <div class="text-right">
                    <p class="text-sm font-extrabold text-slate-900">
                      ₹{{ Number(booking.total_price).toFixed(0) }}
                    </p>
                    <p class="text-xs text-slate-500">{{ booking.seats_requested }} seat(s)</p>
                  </div>
                </div>

                <div v-if="booking.status === 'pending'" class="mt-3 flex justify-end gap-2">
                  <button
                    type="button"
                    @click="handleBookingStatus(booking.id, 'rejected')"
                    class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                  >
                    <X class="h-3.5 w-3.5" /> Reject
                  </button>
                  <button
                    type="button"
                    @click="handleBookingStatus(booking.id, 'accepted')"
                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer"
                  >
                    <Check class="h-3.5 w-3.5" /> Accept
                  </button>
                </div>

                <div v-if="booking.status === 'accepted'" class="mt-4">
                  <BookingChat
                    :booking-id="booking.id"
                    :partner-name="booking.passenger_name"
                    title="Real-Time Chat with Passenger"
                  />
                </div>
              </div>
            </div>
          </div>

          <!-- Passenger's Own Requests to this Driver -->
          <div
            v-if="auth.isAuthenticated && !isOwnerDriver && myBookings.length > 0"
            class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs"
          >
            <h3 class="text-base font-bold text-slate-900">
              Your Booking Requests to {{ driver.name }}
            </h3>
            <div class="mt-3 space-y-2.5">
              <div
                v-for="booking in myBookings"
                :key="booking.id"
                class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs"
              >
                <div>
                  <p class="font-bold text-slate-900">
                    {{ booking.ride?.origin_city }} → {{ booking.ride?.destination_city }}
                  </p>
                  <p class="text-slate-500">
                    {{ booking.ride?.journey_date }} · {{ booking.seats_requested }} seat(s) · ₹{{ Number(booking.total_price).toFixed(0) }}
                  </p>
                </div>
                <span
                  class="rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize"
                  :class="statusPillClasses(booking.status)"
                >
                  {{ booking.status }}
                </span>
              </div>
            </div>
          </div>
        </div>

        <!-- Right: Booking Card -->
        <div class="lg:col-span-5">
          <div class="sticky top-24 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <template v-if="isOwnerDriver">
              <h2 class="text-lg font-bold text-slate-900">Your Driver Profile</h2>
              <p class="mt-1.5 text-sm text-slate-600">
                Manage your published rides, add new routes, and respond to passenger requests from your Dashboard.
              </p>
              <RouterLink
                to="/dashboard?tab=rides"
                class="mt-4 flex w-full items-center justify-center rounded-xl bg-sky-600 py-2.5 text-sm font-bold text-white hover:bg-sky-700"
              >
                Manage Rides in Dashboard
              </RouterLink>
            </template>

            <template v-else-if="!auth.isAuthenticated">
              <div class="flex items-center gap-2.5 text-slate-900">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-100 text-sky-700">
                  <Lock class="h-4 w-4" />
                </span>
                <div>
                  <h2 class="text-base font-bold">Continue with Google to Book</h2>
                  <p class="text-xs text-slate-500">Sign in to select seats and send a booking request</p>
                </div>
              </div>

              <RouterLink
                :to="{ name: 'login', query: { redirect: route.fullPath } }"
                class="mt-5 flex w-full items-center justify-center rounded-xl bg-sky-600 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-sky-700"
              >
                Continue with Google
              </RouterLink>
            </template>

            <template v-else>
              <h2 class="text-lg font-bold text-slate-900">Book Seat &amp; Send Request</h2>

              <div
                v-if="bookingSuccess"
                class="mt-4 flex items-start gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-800"
              >
                <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <span>{{ bookingSuccess }}</span>
              </div>

              <div
                v-if="bookingError"
                class="mt-4 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-700"
              >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ bookingError }}</span>
              </div>

              <div v-if="!selectedRide" class="mt-5 rounded-xl bg-slate-50 p-4 text-sm text-slate-500">
                This driver currently has no open rides to book.
              </div>

              <!-- Already booked selected ride -> Form removed! -->
              <template v-else-if="selectedRideActiveBooking">
                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs">
                  <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-900">Your Booking Request</span>
                    <span
                      class="rounded-full px-2.5 py-0.5 font-bold capitalize"
                      :class="statusPillClasses(selectedRideActiveBooking.status)"
                    >
                      {{ selectedRideActiveBooking.status }}
                    </span>
                  </div>
                  <p class="mt-1.5 text-slate-600">
                    {{ selectedRide.origin_city }} → {{ selectedRide.destination_city }} ({{ selectedRide.journey_date }}) ·
                    {{ selectedRideActiveBooking.seats_requested }} seat(s) · ₹{{ Number(selectedRideActiveBooking.total_price).toFixed(0) }}
                  </p>
                  <p v-if="selectedRideActiveBooking.status === 'pending'" class="mt-2 font-medium text-amber-700">
                    Request sent! Waiting for {{ driver.name }} to accept. Chat will appear once accepted.
                  </p>
                  <p v-else-if="selectedRideActiveBooking.status === 'accepted'" class="mt-2 font-medium text-emerald-700">
                    Accepted! Use the live chat below to message {{ driver.name }}.
                  </p>

                  <div class="mt-3 border-t border-slate-200 pt-3">
                    <form
                      v-if="confirmCancelBooking"
                      @submit.prevent="handleCancelBooking(selectedRideActiveBooking.id)"
                      class="space-y-2 rounded-lg border border-rose-200 bg-white p-2.5"
                    >
                      <p class="text-[11px] font-bold text-rose-800">
                        Direct Cancellation (No Admin Approval Needed)
                      </p>
                      <select
                        v-model="cancelReason"
                        class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                      >
                        <option v-for="r in PASSENGER_CANCEL_REASONS" :key="r" :value="r">{{ r }}</option>
                      </select>
                      <input
                        v-model="cancelNote"
                        type="text"
                        :required="cancelReason === 'Other'"
                        :placeholder="cancelReason === 'Other' ? 'Write cancellation reason *' : 'Additional note (optional)'"
                        class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                      />
                      <div class="flex justify-end gap-2">
                        <button
                          type="button"
                          :disabled="cancellingBooking"
                          @click="confirmCancelBooking = false"
                          class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                        >
                          Keep
                        </button>
                        <button
                          type="submit"
                          :disabled="cancellingBooking"
                          class="rounded-lg bg-rose-600 px-3 py-1 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                        >
                          {{ cancellingBooking ? 'Cancelling...' : 'Confirm Direct Cancel' }}
                        </button>
                      </div>
                    </form>
                    <div v-else class="flex justify-end">
                      <button
                        type="button"
                        @click="confirmCancelBooking = true"
                        :disabled="cancellingBooking"
                        class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 disabled:opacity-60 cursor-pointer"
                      >
                        Cancel Booking
                      </button>
                    </div>
                  </div>
                </div>

                <div v-if="selectedRideActiveBooking.status === 'accepted'" class="mt-5">
                  <BookingChat
                    :booking-id="selectedRideActiveBooking.id"
                    :partner-name="driver.name"
                    title="Real-Time Chat with Driver"
                  />
                </div>
              </template>

              <!-- Active / overlapping ride conflict -> Form removed! -->
              <div
                v-else-if="selectedRideSameDateConflict"
                class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900"
              >
                <p class="font-bold">Active Ride Conflict on {{ selectedRide.journey_date }}</p>
                <p class="mt-1 text-amber-800">
                  {{ selectedRideSameDateConflict.message }}
                </p>
                <RouterLink
                  to="/dashboard?tab=bookings"
                  class="mt-3 inline-flex items-center gap-1 font-bold text-sky-700 hover:underline"
                >
                  View your bookings →
                </RouterLink>
              </div>

              <form v-else @submit.prevent="submitBookingRequest" class="mt-5 space-y-4">
                <div class="rounded-xl border border-sky-100 bg-sky-50/70 p-3.5 text-xs">
                  <p class="font-bold text-sky-900">
                    {{ selectedRide.origin_city }} → {{ selectedRide.destination_city }}
                  </p>
                  <p class="mt-0.5 text-sky-700">
                    {{ selectedRide.journey_date }} at {{ selectedRide.departure_time }} ·
                    {{ selectedRide.available_seats }} seat(s) available
                  </p>
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-700">Seats *</label>
                  <select
                    v-model.number="bookingForm.seats_requested"
                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
                  >
                    <option
                      v-for="n in Math.max(1, selectedRide.available_seats)"
                      :key="n"
                      :value="n"
                    >
                      {{ n }} {{ n === 1 ? 'seat' : 'seats' }}
                    </option>
                  </select>
                </div>

                <div>
                  <label class="block text-xs font-semibold text-slate-700">Pickup Note (optional)</label>
                  <textarea
                    v-model="bookingForm.pickup_note"
                    rows="2"
                    placeholder="Where you will meet the driver..."
                    class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
                  />
                </div>

                <div class="flex items-center justify-between border-t border-slate-100 pt-3">
                  <span class="text-sm font-semibold text-slate-600">Total Fare</span>
                  <span class="text-xl font-extrabold text-slate-900">
                    ₹{{ Number(estimatedTotal).toFixed(0) }}
                  </span>
                </div>

                <button
                  type="submit"
                  :disabled="bookingSubmitting || selectedRide.available_seats < 1"
                  class="flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60 cursor-pointer"
                >
                  <Send class="h-4 w-4" />
                  {{
                    selectedRide.available_seats < 1
                      ? 'Ride Full'
                      : bookingSubmitting
                        ? 'Sending Request...'
                        : 'Send Booking Request'
                  }}
                </button>
              </form>
            </template>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
