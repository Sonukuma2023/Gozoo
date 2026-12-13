<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import {
  AlertCircle,
  ArrowLeft,
  ArrowRight,
  Calendar,
  Car,
  Check,
  CheckCircle2,
  Clock,
  ExternalLink,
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
import {
  formatVehicleType,
  isCargoVehicleType,
  normalizeVehicleType,
  vehicleTypeBadgeClasses,
} from '../constants/vehicles'
import {
  DRIVER_CANCEL_REASONS,
  DRIVER_PASSENGER_CANCEL_REASONS,
  PASSENGER_CANCEL_REASONS,
} from '../constants/cancellations'

const route = useRoute()
const auth = useAuthStore()
const notificationsStore = useNotificationsStore()

const ride = ref(null)
const bookings = ref([])
const myBooking = ref(null)
const sameDateBooking = ref(null)
const bookingConflictMessage = ref('')
const loading = ref(true)
const errorMessage = ref('')

const hasActiveBookingForRide = computed(() =>
  Boolean(myBooking.value && ['pending', 'accepted'].includes(myBooking.value.status))
)

const bookingForm = reactive({
  pickup_stop_id: null,
  drop_stop_id: null,
  seats_requested: 1,
  pickup_note: '',
})
const priceQuote = ref(null)
const submitting = ref(false)
const cancellingBooking = ref(false)
const confirmCancelBooking = ref(false)
const cancelReason = ref(PASSENGER_CANCEL_REASONS[0])
const cancelNote = ref('')
const showDriverCancelForm = ref(false)
const driverCancelReason = ref(DRIVER_CANCEL_REASONS[0])
const driverCancelNote = ref('')
const requestingRideCancel = ref(false)
const confirmingBookingCancelId = ref(null)
const driverPassengerCancelReason = ref(DRIVER_PASSENGER_CANCEL_REASONS[0])
const driverPassengerCancelNote = ref('')
const bookingSuccess = ref('')
const bookingError = ref('')

const isRideDriver = computed(() => Boolean(auth.user && ride.value && auth.user.id === ride.value.driver_id))
const drivingDriverName = computed(
  () => ride.value?.driving_driver_name || ride.value?.driver?.name || 'Driver'
)
const drivingDriverPhone = computed(
  () => ride.value?.driving_driver_phone || ride.value?.driver?.phone || ''
)
const isCargoRide = computed(() => isCargoVehicleType(ride.value?.vehicle?.vehicle_type))

const totalFare = computed(() => {
  if (priceQuote.value?.total_amount != null) {
    return priceQuote.value.total_amount
  }
  if (!ride.value) return 0
  return ride.value.price_per_seat * (Number(bookingForm.seats_requested) || 1)
})

const availablePickupStops = computed(() => {
  const stops = ride.value?.stops || []
  if (stops.length < 2) return []
  return stops.slice(0, -1).filter((s) => ['upcoming', 'arrived'].includes(s.status))
})

const availableDropStops = computed(() => {
  const stops = ride.value?.stops || []
  const pickup = stops.find((s) => s.id === Number(bookingForm.pickup_stop_id))
  const minSeq = pickup ? pickup.stop_sequence : 1
  return stops.filter((s) => s.stop_sequence > minSeq && s.status !== 'skipped')
})

const maxBookableSeats = computed(() => {
  if (priceQuote.value?.available_seats != null) {
    return Math.max(0, priceQuote.value.available_seats)
  }
  return ride.value?.available_seats ?? 0
})

const googleMapsDirectionsUrl = computed(() => {
  if (!ride.value) return '#'
  const origin = ride.value.pickup_point
    ? `${ride.value.pickup_point}, ${ride.value.origin_city}`
    : ride.value.origin_city
  const destination = ride.value.dropoff_point
    ? `${ride.value.dropoff_point}, ${ride.value.destination_city}`
    : ride.value.destination_city
  return `https://www.google.com/maps/dir/?api=1&origin=${encodeURIComponent(origin)}&destination=${encodeURIComponent(destination)}`
})

async function fetchRide() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get(`/rides/${route.params.id}`)
    ride.value = data.ride
    bookings.value = data.bookings || []
    myBooking.value = data.my_booking || null
    sameDateBooking.value = data.same_date_booking || null
    bookingConflictMessage.value = data.booking_conflict_message || ''

    const stops = ride.value?.stops || []
    if (stops.length >= 2) {
      const firstOpen = stops.slice(0, -1).find((s) => ['upcoming', 'arrived'].includes(s.status)) || stops[0]
      bookingForm.pickup_stop_id = firstOpen.id
      bookingForm.drop_stop_id = stops[stops.length - 1].id
      await fetchPriceQuote()
    }
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load ride details.'
  } finally {
    loading.value = false
  }
}

async function fetchPriceQuote() {
  if (!ride.value || !bookingForm.pickup_stop_id || !bookingForm.drop_stop_id) return
  try {
    const { data } = await api.post('/rides/calculate-price', {
      ride_id: ride.value.id,
      pickup_stop_id: bookingForm.pickup_stop_id,
      drop_stop_id: bookingForm.drop_stop_id,
      passengers: Number(bookingForm.seats_requested) || 1,
    })
    priceQuote.value = data
  } catch {
    priceQuote.value = null
  }
}

watch(
  () => [bookingForm.pickup_stop_id, bookingForm.drop_stop_id, bookingForm.seats_requested],
  () => {
    if (bookingForm.pickup_stop_id && bookingForm.drop_stop_id) {
      const stops = ride.value?.stops || []
      const pick = stops.find((s) => s.id === Number(bookingForm.pickup_stop_id))
      const drop = stops.find((s) => s.id === Number(bookingForm.drop_stop_id))
      if (pick && (!drop || drop.stop_sequence <= pick.stop_sequence)) {
        const nextValid = stops.find((s) => s.stop_sequence > pick.stop_sequence)
        if (nextValid) bookingForm.drop_stop_id = nextValid.id
      }
      fetchPriceQuote()
    }
  }
)

async function submitBooking() {
  if (!ride.value) return
  submitting.value = true
  bookingSuccess.value = ''
  bookingError.value = ''

  try {
    const { data } = await api.post(`/rides/${ride.value.id}/book`, {
      pickup_stop_id: bookingForm.pickup_stop_id || undefined,
      drop_stop_id: bookingForm.drop_stop_id || undefined,
      seats_requested: Number(bookingForm.seats_requested),
      pickup_note: bookingForm.pickup_note.trim() || null,
    })
    bookingSuccess.value = data.message || 'Booking request sent!'
    bookingForm.pickup_note = ''
    await fetchRide()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Unable to book this ride.'
  } finally {
    submitting.value = false
  }
}

async function handleStatusChange(bookingId, status) {
  bookingError.value = ''
  try {
    await api.patch(`/bookings/${bookingId}/status`, { status })
    await fetchRide()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not update booking request.'
  }
}

async function handleCancelMyBooking(bookingId) {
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
    await fetchRide()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not cancel booking.'
  } finally {
    cancellingBooking.value = false
  }
}

async function handleRequestRideCancel() {
  if (!ride.value) return
  bookingSuccess.value = ''
  bookingError.value = ''

  if (!driverCancelReason.value) {
    bookingError.value = 'Please select a cancellation reason.'
    return
  }
  if (driverCancelReason.value === 'Other' && !driverCancelNote.value.trim()) {
    bookingError.value = 'Please write your cancellation reason when selecting Other.'
    return
  }

  requestingRideCancel.value = true
  try {
    const { data } = await api.post(`/rides/${ride.value.id}/cancel`, {
      reason: driverCancelReason.value,
      note: driverCancelNote.value.trim() || null,
    })
    showDriverCancelForm.value = false
    driverCancelNote.value = ''
    bookingSuccess.value = data.message || 'Ride cancelled directly.'
    await fetchRide()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not cancel ride.'
  } finally {
    requestingRideCancel.value = false
  }
}

async function handleDriverRequestBookingCancel(bookingId) {
  bookingSuccess.value = ''
  bookingError.value = ''

  if (!driverPassengerCancelReason.value) {
    bookingError.value = 'Please select a cancellation reason.'
    return
  }
  if (driverPassengerCancelReason.value === 'Other' && !driverPassengerCancelNote.value.trim()) {
    bookingError.value = 'Please write your cancellation reason when selecting Other.'
    return
  }

  requestingRideCancel.value = true
  try {
    const { data } = await api.post(`/bookings/${bookingId}/driver-cancel-request`, {
      reason: driverPassengerCancelReason.value,
      note: driverPassengerCancelNote.value.trim() || null,
    })
    confirmingBookingCancelId.value = null
    driverPassengerCancelNote.value = ''
    bookingSuccess.value = data.message || 'Passenger cancellation request sent to Admin for approval.'
    await fetchRide()
    await notificationsStore.fetchNotifications()
  } catch (err) {
    bookingError.value = err.response?.data?.message || 'Could not submit passenger cancellation request.'
  } finally {
    requestingRideCancel.value = false
  }
}

function statusPillClasses(status) {
  if (status === 'accepted') return 'bg-emerald-100 text-emerald-800'
  if (status === 'rejected' || status === 'cancelled') return 'bg-rose-100 text-rose-800'
  return 'bg-amber-100 text-amber-800'
}

onMounted(fetchRide)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <div class="mb-5 flex items-center justify-between">
      <RouterLink
        to="/"
        class="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-sky-700"
      >
        <ArrowLeft class="h-4 w-4" />
        Back to Search Rides
      </RouterLink>
    </div>

    <div v-if="loading" class="space-y-4">
      <div class="h-48 animate-pulse rounded-2xl bg-slate-200" />
      <div class="h-56 animate-pulse rounded-2xl bg-slate-200" />
    </div>

    <div
      v-else-if="errorMessage"
      class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-700"
    >
      {{ errorMessage }}
    </div>

    <template v-else-if="ride">
      <div
        v-if="ride.status === 'cancelled'"
        class="mb-5 flex items-center gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-800"
      >
        <AlertCircle class="h-5 w-5 shrink-0 text-rose-600" />
        <span>This ride has been cancelled by the driver.</span>
      </div>

      <div class="grid gap-6 lg:grid-cols-12">
        <!-- Left Column: Ride Info, Driver, Vehicle, & Booking Requests (if driver) -->
        <div class="lg:col-span-7 space-y-6">
          <!-- Route Summary Card -->
          <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                <span class="inline-flex items-center gap-1 rounded-md bg-sky-50 px-2.5 py-1 text-sky-700">
                  <Calendar class="h-3.5 w-3.5" />
                  {{ ride.journey_date }}
                </span>
                <span v-if="ride.duration_label" class="inline-flex items-center gap-1 text-slate-600">
                  <Clock class="h-3.5 w-3.5" />
                  {{ ride.duration_label }}
                </span>
                <span v-if="ride.distance_km" class="text-slate-500">
                  · {{ ride.distance_km }} km
                </span>
              </div>

              <a
                :href="googleMapsDirectionsUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-xs font-bold text-sky-600 hover:text-sky-700"
              >
                View on Google Maps
                <ExternalLink class="h-3.5 w-3.5" />
              </a>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-4">
              <div>
                <p class="text-xl font-extrabold text-slate-900">{{ ride.departure_time }}</p>
                <p class="text-base font-bold text-slate-800">{{ ride.origin_city }}</p>
              </div>

              <div class="flex flex-wrap items-center gap-2 px-2 text-slate-400">
                <span class="h-2.5 w-2.5 rounded-full bg-sky-500" />
                <template
                  v-for="stop in (ride.pickup_points?.length ? ride.pickup_points : (ride.pickup_point ? ride.pickup_point.split(',').map(s => s.trim()).filter(Boolean) : []))"
                  :key="stop"
                >
                  <span class="h-0.5 w-4 bg-slate-300" />
                  <span class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                    {{ stop }}
                  </span>
                </template>
                <span class="h-0.5 w-10 bg-slate-300" />
                <ArrowRight class="h-5 w-5 text-emerald-600" />
              </div>

              <div>
                <p class="text-xl font-extrabold text-slate-900">{{ ride.arrival_time || '—' }}</p>
                <p class="text-base font-bold text-slate-800">{{ ride.destination_city }}</p>
                <p v-if="ride.dropoff_point" class="mt-0.5 inline-flex items-center gap-1 text-xs text-slate-500">
                  <MapPin class="h-3.5 w-3.5 text-emerald-600" />
                  {{ ride.dropoff_point }}
                </p>
              </div>
            </div>
          </section>

          <!-- Driver & Vehicle Details -->
          <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
            <h2 class="text-base font-bold text-slate-900">Driver &amp; Car Details</h2>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-4">
              <RouterLink
                :to="{ name: 'driver-detail', params: { id: ride.driver_id }, query: { ride_id: ride.id } }"
                class="flex items-center gap-3 group"
              >
                <img
                  v-if="ride.driver?.avatar_url"
                  :src="ride.driver.avatar_url"
                  alt=""
                  class="h-12 w-12 rounded-2xl object-cover"
                />
                <span
                  v-else
                  class="flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-100 text-lg font-extrabold text-sky-700"
                >
                  {{ ride.driver?.name?.charAt(0) || 'D' }}
                </span>
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="text-base font-bold text-slate-900 group-hover:text-sky-700">
                      {{ drivingDriverName }}
                    </span>
                    <span class="rounded-full bg-sky-50 px-2.5 py-0.5 text-[11px] font-bold text-sky-700">
                      Driving
                    </span>
                    <ShieldCheck
                      v-if="ride.driver?.driver_profile?.license_verified"
                      class="h-4 w-4 text-sky-600"
                    />
                  </div>
                  <p v-if="ride.driver?.name && drivingDriverName !== ride.driver.name" class="text-[11px] text-slate-500">
                    Listed by {{ ride.driver.name }}
                  </p>
                  <p v-if="drivingDriverPhone" class="mt-0.5 inline-flex items-center gap-1 text-xs text-slate-500">
                    <Phone class="h-3.5 w-3.5" />
                    {{ drivingDriverPhone }}
                  </p>
                </div>
              </RouterLink>

              <div class="flex items-center gap-3 text-xs">
                <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-3 py-1 font-bold text-amber-700">
                  <Star class="h-3.5 w-3.5 fill-amber-400 text-amber-400" />
                  {{ Number(ride.driver?.driver_profile?.rating_avg || 5).toFixed(1) }}
                </span>
                <span class="rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-600">
                  {{ ride.driver?.driver_profile?.total_trips || 0 }} trips
                </span>
              </div>
            </div>

            <p v-if="ride.driver?.bio" class="mt-3 text-xs text-slate-600">
              {{ ride.driver.bio }}
            </p>

            <div
              v-if="ride.vehicle"
              class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-sm space-y-2"
            >
              <div class="flex flex-wrap items-center gap-2.5">
                <img
                  v-if="ride.vehicle.vehicle_image_url"
                  :src="ride.vehicle.vehicle_image_url"
                  alt=""
                  class="h-12 w-16 rounded-lg border border-slate-200 object-cover"
                />
                <span
                  class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-bold"
                  :class="vehicleTypeBadgeClasses(ride.vehicle.vehicle_type)"
                >
                  <VehicleIcon :type="ride.vehicle.vehicle_type" size-class="h-3.5 w-3.5" />
                  {{ formatVehicleType(ride.vehicle.vehicle_type) }}
                </span>
                <span class="font-bold text-slate-900">
                  {{ ride.vehicle.color }} {{ ride.vehicle.make }} {{ ride.vehicle.model }}
                </span>
                <span v-if="ride.vehicle.year" class="text-slate-500">({{ ride.vehicle.year }})</span>
                <span class="rounded bg-white px-2 py-0.5 text-xs font-bold text-slate-700 border border-slate-200">
                  {{ ride.vehicle.plate_number }}
                </span>
              </div>

              <div class="flex flex-wrap gap-2 text-xs text-slate-600">
                <span v-if="ride.vehicle.fuel_type" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                  Fuel: <strong>{{ ride.vehicle.fuel_type }}</strong>
                </span>
                <template v-if="normalizeVehicleType(ride.vehicle.vehicle_type) === 'bike'">
                  <span v-if="ride.vehicle.bike_type" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Type: <strong>{{ ride.vehicle.bike_type }}</strong>
                  </span>
                  <span v-if="ride.vehicle.engine_capacity" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Engine: <strong>{{ ride.vehicle.engine_capacity }} CC</strong>
                  </span>
                </template>
                <template v-else-if="isCargoRide">
                  <span v-if="ride.vehicle.body_type" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Body: <strong>{{ ride.vehicle.body_type }}</strong>
                  </span>
                  <span v-if="ride.vehicle.load_capacity" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Load Capacity: <strong>{{ ride.vehicle.load_capacity }} KG</strong>
                  </span>
                  <span v-if="ride.vehicle.number_of_wheels" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Wheels: <strong>{{ ride.vehicle.number_of_wheels }}</strong>
                  </span>
                  <span v-if="ride.vehicle.axle_count" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    Axles: <strong>{{ ride.vehicle.axle_count }}</strong>
                  </span>
                  <span v-if="ride.vehicle.gross_vehicle_weight" class="rounded-md bg-white px-2 py-0.5 border border-slate-200">
                    GVW: <strong>{{ ride.vehicle.gross_vehicle_weight }} KG</strong>
                  </span>
                </template>
              </div>
            </div>
          </section>

          <!-- Driver Booking Requests Management (only visible to this ride's Driver) -->
          <section
            v-if="isRideDriver"
            class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
          >
            <h2 class="text-base font-bold text-slate-900">
              Booking Requests for This Ride ({{ bookings.length }})
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
              You published this ride, so you act as the Driver for it. Accept or reject passenger requests below.
            </p>

            <div v-if="bookings.length === 0" class="mt-4 text-xs text-slate-400">
              No booking requests yet.
            </div>

            <div v-else class="mt-4 space-y-3">
              <div
                v-for="booking in bookings"
                :key="booking.id"
                class="rounded-xl border border-slate-200 bg-slate-50 p-4"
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
                    <p class="text-xs text-slate-500">
                      {{ booking.passenger_email }}
                      <template v-if="booking.passenger_phone"> · {{ booking.passenger_phone }}</template>
                    </p>
                    <p v-if="booking.pickup_note" class="mt-1 text-xs italic text-slate-600">
                      "{{ booking.pickup_note }}"
                    </p>
                    <p
                      v-if="booking.status === 'cancelled'"
                      class="mt-1 text-[11px] font-semibold text-rose-700"
                    >
                      {{ booking.cancelled_by === 'passenger' ? 'Cancelled by passenger' : 'Cancelled by driver' }}
                    </p>
                  </div>

                  <div class="text-right">
                    <p class="text-sm font-extrabold text-slate-900">₹{{ Number(booking.total_price).toFixed(0) }}</p>
                    <p class="text-xs text-slate-500">{{ booking.seats_requested }} seat(s)</p>
                  </div>
                </div>

                <div v-if="booking.status === 'pending'" class="mt-3 flex justify-end gap-2">
                  <button
                    type="button"
                    @click="handleStatusChange(booking.id, 'rejected')"
                    class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                  >
                    <X class="h-3.5 w-3.5" /> Reject
                  </button>
                  <button
                    type="button"
                    @click="handleStatusChange(booking.id, 'accepted')"
                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer"
                  >
                    <Check class="h-3.5 w-3.5" /> Accept
                  </button>
                </div>

                <div v-if="booking.status === 'accepted'" class="mt-4 space-y-3">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <span
                      v-if="booking.cancellation_status === 'pending_admin'"
                      class="rounded-lg bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800"
                    >
                      Passenger Cancel Pending Admin Approval
                    </span>
                    <button
                      v-else-if="confirmingBookingCancelId !== booking.id"
                      type="button"
                      @click="confirmingBookingCancelId = booking.id; driverPassengerCancelReason = DRIVER_PASSENGER_CANCEL_REASONS[0]; driverPassengerCancelNote = ''"
                      class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                    >
                      Request Cancellation (Admin Approval)
                    </button>
                  </div>

                  <form
                    v-if="confirmingBookingCancelId === booking.id"
                    @submit.prevent="handleDriverRequestBookingCancel(booking.id)"
                    class="rounded-xl border border-rose-200 bg-white p-3 space-y-2 text-xs"
                  >
                    <p class="font-bold text-rose-800">
                      Request Cancellation for {{ booking.passenger_name }} (Requires Admin Approval)
                    </p>
                    <select
                      v-model="driverPassengerCancelReason"
                      class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                    >
                      <option v-for="r in DRIVER_PASSENGER_CANCEL_REASONS" :key="r" :value="r">{{ r }}</option>
                    </select>
                    <textarea
                      v-model="driverPassengerCancelNote"
                      rows="2"
                      :required="driverPassengerCancelReason === 'Other'"
                      :placeholder="driverPassengerCancelReason === 'Other' ? 'Write reason *' : 'Additional details (optional)'"
                      class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                    />
                    <div class="flex justify-end gap-2">
                      <button
                        type="button"
                        @click="confirmingBookingCancelId = null"
                        class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-600 cursor-pointer"
                      >
                        Keep Passenger
                      </button>
                      <button
                        type="submit"
                        :disabled="requestingRideCancel"
                        class="rounded-lg bg-rose-600 px-3 py-1 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                      >
                        {{ requestingRideCancel ? 'Sending...' : 'Send to Admin' }}
                      </button>
                    </div>
                  </form>

                  <BookingChat
                    :booking-id="booking.id"
                    :partner-name="booking.passenger_name"
                    title="Real-Time Chat with Passenger"
                  />
                </div>
              </div>
            </div>
          </section>
        </div>

        <!-- Right Column: Book Ride Card -->
        <div class="lg:col-span-5">
          <div class="sticky top-24 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
              <div>
                <p class="text-3xl font-extrabold text-slate-900">
                  ₹{{ Number(ride.price_per_seat).toFixed(0) }}
                </p>
                <p class="text-xs text-slate-500">{{ isCargoRide ? 'cargo / crew rate' : 'price per seat' }}</p>
              </div>
              <span
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold"
                :class="
                  ride.available_seats > 0
                    ? 'bg-emerald-50 text-emerald-700'
                    : 'bg-rose-50 text-rose-700'
                "
              >
                <Users class="h-3.5 w-3.5" />
                {{
                  isCargoRide
                    ? `${ride.available_seats} crew space(s) left`
                    : `${ride.available_seats} seats left`
                }}
              </span>
            </div>

            <!-- Case 1: Current user is the Driver of this ride -->
            <template v-if="isRideDriver">
              <div
                v-if="bookingSuccess"
                class="mt-4 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-800"
              >
                <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <span>{{ bookingSuccess }}</span>
              </div>

              <div
                v-if="bookingError"
                class="mt-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs text-rose-700"
              >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ bookingError }}</span>
              </div>

              <div class="mt-5 rounded-xl bg-sky-50 p-4 text-sm text-sky-900">
                <p class="font-bold">You are the Driver for this ride</p>
                <p class="mt-1 text-xs text-sky-700">
                  Manage incoming passenger requests on the left or open your full Dashboard.
                </p>
              </div>

              <div
                v-if="ride.status === 'scheduled' && ride.cancellation_status === 'pending_admin'"
                class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900"
              >
                <p class="font-bold">Cancellation Request Pending Admin Approval</p>
                <p class="mt-1">
                  Reason: {{ ride.cancellation_reason }}
                  <template v-if="ride.cancellation_note"> — {{ ride.cancellation_note }}</template>
                </p>
                <p class="mt-1 text-[11px] text-amber-800">
                  Your ride remains active until an Admin approves this request.
                </p>
              </div>

              <div
                v-else-if="ride.status === 'scheduled' && ride.cancellation_status === 'rejected'"
                class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs text-rose-800"
              >
                <p class="font-bold">Previous Cancellation Request Rejected</p>
                <p v-if="ride.admin_cancellation_note" class="mt-1">
                  Admin Note: {{ ride.admin_cancellation_note }}
                </p>
              </div>

              <RouterLink
                to="/dashboard?tab=rides"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 py-3 text-sm font-bold text-white hover:bg-sky-700"
              >
                <Car class="h-4 w-4" />
                Manage Published Rides
              </RouterLink>

              <template v-if="ride.status === 'scheduled'">
                <form
                  v-if="showDriverCancelForm"
                  @submit.prevent="handleRequestRideCancel"
                  class="mt-4 rounded-xl border border-rose-200 bg-rose-50/40 p-3.5 space-y-2.5 text-xs"
                >
                  <p class="font-bold text-rose-800">
                    Cancel Ride Directly (Passengers will be notified)
                  </p>
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-700">Reason *</label>
                    <select
                      v-model="driverCancelReason"
                      class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs outline-none focus:border-rose-500"
                    >
                      <option v-for="r in DRIVER_CANCEL_REASONS" :key="r" :value="r">{{ r }}</option>
                    </select>
                  </div>
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-700">
                      Details {{ driverCancelReason === 'Other' ? '*' : '(optional)' }}
                    </label>
                    <textarea
                      v-model="driverCancelNote"
                      rows="2"
                      :required="driverCancelReason === 'Other'"
                      placeholder="Explain why you need to cancel..."
                      class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                    />
                  </div>
                  <div class="flex justify-end gap-2">
                    <button
                      type="button"
                      :disabled="requestingRideCancel"
                      @click="showDriverCancelForm = false"
                      class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                      Keep Ride
                    </button>
                    <button
                      type="submit"
                      :disabled="requestingRideCancel"
                      class="rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                    >
                      {{ requestingRideCancel ? 'Cancelling...' : 'Confirm Cancel Ride' }}
                    </button>
                  </div>
                </form>

                <button
                  v-else
                  type="button"
                  @click="showDriverCancelForm = true"
                  class="mt-3 flex w-full items-center justify-center rounded-xl border border-rose-200 bg-white py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                >
                  Cancel Ride
                </button>
              </template>
            </template>

            <!-- Case 2: Guest (not logged in) -->
            <template v-else-if="!auth.isAuthenticated">
              <p class="mt-5 text-sm text-slate-600">
                Sign in with your Google account to select seats and send a booking request to {{ ride.driver?.name }}.
              </p>
              <RouterLink
                :to="{ name: 'login', query: { redirect: route.fullPath } }"
                class="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 py-3 text-sm font-bold text-white shadow-sm hover:bg-sky-700"
              >
                Continue with Google to Book
              </RouterLink>
            </template>

            <!-- Case 3: Logged-in Passenger -->
            <template v-else>
              <div
                v-if="bookingSuccess"
                class="mt-4 flex items-start gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-sm text-emerald-800"
              >
                <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                <span>{{ bookingSuccess }}</span>
              </div>

              <div
                v-if="bookingError"
                class="mt-4 flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-rose-700"
              >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ bookingError }}</span>
              </div>

              <!-- Already booked this ride -> Form removed! -->
              <template v-if="hasActiveBookingForRide">
                <div class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs">
                  <div class="flex items-center justify-between">
                    <span class="font-bold text-slate-900">Your Booking Request</span>
                    <span
                      class="rounded-full px-2.5 py-0.5 font-bold capitalize"
                      :class="statusPillClasses(myBooking.status)"
                    >
                      {{ myBooking.status }}
                    </span>
                  </div>
                  <p class="mt-1.5 text-slate-600">
                    {{ myBooking.seats_requested }} seat(s) · ₹{{ Number(myBooking.total_price).toFixed(0) }}
                  </p>
                  <p v-if="myBooking.status === 'pending'" class="mt-2 text-amber-700 font-medium">
                    Request sent! Waiting for {{ drivingDriverName }} to accept. Chat will open once accepted.
                  </p>
                  <p v-else-if="myBooking.status === 'accepted'" class="mt-2 text-emerald-700 font-medium">
                    Your booking is accepted! You can now chat live with {{ drivingDriverName }} below.
                  </p>

                  <div class="mt-3 border-t border-slate-200 pt-3">
                    <form
                      v-if="confirmCancelBooking"
                      @submit.prevent="handleCancelMyBooking(myBooking.id)"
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

                <!-- Live Chat displayed once driver accepts -->
                <div v-if="myBooking.status === 'accepted'" class="mt-5">
                  <BookingChat
                    :booking-id="myBooking.id"
                    :partner-name="ride.driver?.name || 'Driver'"
                    title="Real-Time Chat with Driver"
                  />
                </div>
              </template>

              <!-- Active / overlapping ride conflict -> Form removed! -->
              <div
                v-else-if="sameDateBooking"
                class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900"
              >
                <p class="font-bold">Active Ride Conflict on {{ ride.journey_date }}</p>
                <p class="mt-1 text-amber-800">
                  {{
                    bookingConflictMessage ||
                    `You have an active ${sameDateBooking.status} booking for ${sameDateBooking.ride?.origin_city} → ${sameDateBooking.ride?.destination_city} on this date.`
                  }}
                </p>
                <RouterLink
                  :to="`/rides/${sameDateBooking.ride_id}`"
                  class="mt-3 inline-flex items-center gap-1 font-bold text-sky-700 hover:underline"
                >
                  View your existing booking →
                </RouterLink>
              </div>

              <!-- First-time booking form (only shown if no active/same-date booking) -->
              <template v-else>
                <div
                  v-if="myBooking && myBooking.status === 'rejected'"
                  class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700"
                >
                  Your previous request was rejected by the driver.
                </div>
                <div
                  v-else-if="myBooking && myBooking.status === 'cancelled'"
                  class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700"
                >
                  {{
                    myBooking.cancelled_by === 'driver'
                      ? 'Your previous booking was cancelled by the driver.'
                      : 'You cancelled your previous booking for this ride.'
                  }}
                </div>

                <!-- Stop-wise Route & Timings -->
                <div v-if="ride.stops?.length" class="mt-4 rounded-xl border border-sky-100 bg-sky-50/60 p-3 text-xs">
                  <p class="font-bold text-slate-800">Stop-wise Route &amp; Timings</p>
                  <div class="mt-2 space-y-1.5">
                    <div
                      v-for="stop in ride.stops"
                      :key="stop.id"
                      class="flex items-center justify-between rounded-lg bg-white px-2.5 py-1.5 border border-slate-100"
                      :class="stop.status === 'departed' ? 'opacity-50 line-through' : ''"
                    >
                      <span class="font-semibold text-slate-800">{{ stop.stop_sequence }}. {{ stop.name }}</span>
                      <span class="font-bold text-sky-700">
                        Est {{ stop.estimated_arrival_time }}
                        <span class="ml-1 text-[10px] uppercase text-slate-500">({{ stop.status }})</span>
                      </span>
                    </div>
                  </div>
                </div>

                <form @submit.prevent="submitBooking" class="mt-5 space-y-4">
                  <div v-if="ride.stops?.length >= 2" class="grid grid-cols-2 gap-2.5">
                    <div>
                      <label class="block text-xs font-semibold text-slate-700">Pickup Stop</label>
                      <select
                        v-model.number="bookingForm.pickup_stop_id"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold outline-none focus:border-sky-500"
                      >
                        <option v-for="s in availablePickupStops" :key="s.id" :value="s.id">
                          {{ s.name }} ({{ s.estimated_arrival_time }})
                        </option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-semibold text-slate-700">Drop Stop</label>
                      <select
                        v-model.number="bookingForm.drop_stop_id"
                        class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-2.5 py-2 text-xs font-semibold outline-none focus:border-sky-500"
                      >
                        <option v-for="s in availableDropStops" :key="s.id" :value="s.id">
                          {{ s.name }} ({{ s.estimated_arrival_time }})
                        </option>
                      </select>
                    </div>
                  </div>

                  <div>
                    <label class="block text-xs font-semibold text-slate-700">
                      {{ isCargoRide ? 'Select Crew / Cargo Units' : 'Select Seats' }}
                    </label>
                    <select
                      v-model.number="bookingForm.seats_requested"
                      class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20"
                    >
                      <option
                        v-for="n in Math.max(1, maxBookableSeats)"
                        :key="n"
                        :value="n"
                      >
                        {{ n }} {{ isCargoRide ? (n === 1 ? 'slot' : 'slots') : (n === 1 ? 'seat' : 'seats') }}
                      </option>
                    </select>
                  </div>

                  <div>
                    <label class="block text-xs font-semibold text-slate-700">
                      {{ isCargoRide ? 'Cargo / Pickup Details (optional)' : 'Pickup Note (optional)' }}
                    </label>
                    <textarea
                      v-model="bookingForm.pickup_note"
                      rows="2"
                      :placeholder="isCargoRide ? 'Describe cargo weight, items, or loading point...' : 'Where you will meet the driver...'"
                      class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/20"
                    />
                  </div>

                  <div class="flex items-center justify-between border-t border-slate-100 pt-3">
                    <div>
                      <span class="text-sm font-semibold text-slate-600">Total Price</span>
                      <p v-if="priceQuote" class="text-[11px] text-slate-500">
                        {{ priceQuote.segment_distance }} km • {{ priceQuote.available_seats }} seat(s) left
                      </p>
                    </div>
                    <span class="text-xl font-extrabold text-slate-900">
                      ₹{{ Number(totalFare).toFixed(0) }}
                    </span>
                  </div>

                  <button
                    type="submit"
                    :disabled="submitting || maxBookableSeats < 1 || !['scheduled', 'ongoing', 'delayed'].includes(ride.status)"
                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-60 cursor-pointer"
                  >
                    <Send class="h-4 w-4" />
                    {{
                      ride.status !== 'scheduled'
                        ? 'Ride Unavailable'
                        : ride.available_seats < 1
                          ? 'Ride Full'
                          : submitting
                            ? 'Sending Request...'
                            : 'Book Ride'
                    }}
                  </button>
                </form>
              </template>
            </template>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
