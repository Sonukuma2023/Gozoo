<script setup>
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle,
  Calendar,
  Car,
  Check,
  CheckCircle2,
  Clock,
  Fuel,
  ShieldCheck,
  Users,
  X,
} from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useNotificationsStore } from '../stores/notifications'

const auth = useAuthStore()
const notificationsStore = useNotificationsStore()

const dashboard = ref(null)
const loading = ref(true)
const error = ref('')
const successMessage = ref('')
const processingId = ref(null)
const adminNotes = reactive({})
const bookingAdminNotes = reactive({})
const directCancelRideId = ref(null)
const directCancelReason = ref('Cancelled directly by Admin')
const adminTab = ref('all')

const dieselAdmin = ref(null)
const dieselSettingsForm = reactive({
  standard_price_per_liter: 92.5,
  bulk_price_per_liter: 89.0,
  delivery_charge_standard: 150,
  delivery_charge_bulk: 500,
  tax_percent: 5,
  commission_percent: 2.5,
  allow_upi: true,
  allow_online: true,
  allow_cash: true,
})
const distributorNotes = reactive({})
const dieselAssignSelection = reactive({})

const rentalAdmin = ref(null)
const rentalSettingsForm = reactive({
  commission_percent: 10,
  customer_platform_fee: 100,
  default_security_deposit_bike: 1000,
  default_security_deposit_car: 3000,
  min_rental_hours: 4,
  max_rental_days: 30,
  booking_hold_minutes: 30,
  pickup_buffer_minutes: 60,
  default_late_fee_per_hour: 150,
  allow_online_payment: true,
  allow_cash_on_pickup: true,
})

const pendingSectionRef = ref(null)
const pendingBookingsSectionRef = ref(null)
const activeRidesSectionRef = ref(null)
const historySectionRef = ref(null)

function scrollToSection(sectionRef) {
  sectionRef?.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function loadAdminDashboard() {
  loading.value = true
  error.value = ''
  try {
    const [{ data }, dieselRes, rentalRes] = await Promise.all([
      api.get('/admin/dashboard'),
      api.get('/admin/diesel').catch(() => ({ data: null })),
      api.get('/admin/rentals/dashboard').catch(() => ({ data: null })),
    ])
    dashboard.value = data
    if (dieselRes?.data) {
      dieselAdmin.value = dieselRes.data
      if (dieselRes.data.settings) {
        Object.assign(dieselSettingsForm, dieselRes.data.settings)
      }
    }
    if (rentalRes?.data) {
      rentalAdmin.value = rentalRes.data
      if (rentalRes.data.settings) {
        Object.assign(rentalSettingsForm, rentalRes.data.settings)
      }
    }
  } catch (err) {
    error.value = err.response?.data?.message || 'Failed to load admin dashboard.'
  } finally {
    loading.value = false
  }
}

async function saveDieselSettings() {
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.put('/admin/diesel/settings', dieselSettingsForm)
    successMessage.value = data.message || 'Diesel settings updated.'
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to update diesel settings.'
  }
}

async function verifyDistributor(distributorId, status) {
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/diesel/distributors/${distributorId}/verify`, {
      status,
      admin_verification_note: (distributorNotes[distributorId] || '').trim() || null,
    })
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to verify distributor.'
  }
}

async function adminUpdateDieselPayment(paymentId, status) {
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.patch(`/admin/diesel/payments/${paymentId}`, { status })
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to update payment status.'
  }
}

async function saveRentalSettings() {
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.put('/admin/rentals/settings', rentalSettingsForm)
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to update rental settings.'
  }
}

async function verifyRentalOwner(ownerId, kycStatus) {
  try {
    const { data } = await api.post(`/admin/rentals/owners/${ownerId}/verify`, { kyc_status: kycStatus })
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to verify owner.'
  }
}

async function moderateRentalVehicle(vehicleId, approve) {
  try {
    const url = approve ? `/admin/rentals/vehicles/${vehicleId}/approve` : `/admin/rentals/vehicles/${vehicleId}/reject`
    const { data } = await api.post(url)
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to update vehicle status.'
  }
}

async function processRentalPayout(payoutId, status) {
  try {
    const { data } = await api.post(`/admin/rentals/payouts/${payoutId}/process`, {
      status,
      payout_reference: status === 'paid' ? `GZ-PAY-${Date.now()}` : null,
    })
    successMessage.value = data.message
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to process payout.'
  }
}

async function handleApproveCancellation(rideId) {
  processingId.value = rideId
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/ride-cancellations/${rideId}/approve`, {
      admin_note: (adminNotes[rideId] || '').trim() || null,
    })
    successMessage.value = data.message || 'Ride cancellation approved.'
    delete adminNotes[rideId]
    await Promise.all([loadAdminDashboard(), notificationsStore.fetchNotifications()])
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to approve cancellation.'
  } finally {
    processingId.value = null
  }
}

async function handleRejectCancellation(rideId) {
  processingId.value = rideId
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/ride-cancellations/${rideId}/reject`, {
      admin_note: (adminNotes[rideId] || '').trim() || null,
    })
    successMessage.value = data.message || 'Ride cancellation request rejected.'
    delete adminNotes[rideId]
    await Promise.all([loadAdminDashboard(), notificationsStore.fetchNotifications()])
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to reject cancellation.'
  } finally {
    processingId.value = null
  }
}

async function handleApproveBookingCancellation(bookingId) {
  processingId.value = `booking-${bookingId}`
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/booking-cancellations/${bookingId}/approve`, {
      admin_note: (bookingAdminNotes[bookingId] || '').trim() || null,
    })
    successMessage.value = data.message || 'Passenger cancellation approved.'
    delete bookingAdminNotes[bookingId]
    await Promise.all([loadAdminDashboard(), notificationsStore.fetchNotifications()])
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to approve passenger cancellation.'
  } finally {
    processingId.value = null
  }
}

async function handleRejectBookingCancellation(bookingId) {
  processingId.value = `booking-${bookingId}`
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/booking-cancellations/${bookingId}/reject`, {
      admin_note: (bookingAdminNotes[bookingId] || '').trim() || null,
    })
    successMessage.value = data.message || 'Passenger cancellation rejected.'
    delete bookingAdminNotes[bookingId]
    await Promise.all([loadAdminDashboard(), notificationsStore.fetchNotifications()])
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to reject passenger cancellation.'
  } finally {
    processingId.value = null
  }
}

async function handleDirectCancelRide(rideId) {
  processingId.value = rideId
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/admin/rides/${rideId}/cancel`, {
      reason: directCancelReason.value.trim() || 'Cancelled directly by Admin',
    })
    directCancelRideId.value = null
    directCancelReason.value = 'Cancelled directly by Admin'
    successMessage.value = data.message || 'Ride cancelled directly by Admin.'
    await Promise.all([loadAdminDashboard(), notificationsStore.fetchNotifications()])
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to cancel ride.'
  } finally {
    processingId.value = null
  }
}

onMounted(loadAdminDashboard)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <div class="animate-banner-bg relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-sky-900 to-blue-800 p-6 text-white shadow-lg sm:p-8">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold uppercase tracking-wide">
            <ShieldCheck class="h-3.5 w-3.5 text-sky-300" />
            GOZOO Admin Control Center
          </span>
          <h1 class="mt-2.5 text-2xl font-extrabold sm:text-3xl">
            Platform Overview — {{ auth.user?.name }}
          </h1>
          <p class="mt-1 text-sm text-sky-100/90">
            Manage carpooling rides &amp; cancellations, diesel distributors &amp; orders, and self-drive bike &amp; car rentals.
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <button
            v-for="tab in [
              { id: 'all', label: 'All Modules' },
              { id: 'rides', label: 'Rides & Cancellations' },
              { id: 'diesel', label: 'Diesel Delivery' },
              { id: 'rentals', label: 'Rental Marketplace' },
            ]"
            :key="tab.id"
            type="button"
            @click="adminTab = tab.id"
            class="rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer"
            :class="adminTab === tab.id ? 'bg-white text-slate-900 shadow-sm' : 'border border-white/20 bg-white/10 text-white hover:bg-white/20'"
          >
            {{ tab.label }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="loading" class="mt-8 grid gap-4 sm:grid-cols-3">
      <div v-for="n in 6" :key="n" class="h-28 animate-pulse rounded-2xl bg-slate-200" />
    </div>

    <template v-else-if="dashboard">
      <div
        v-if="successMessage"
        class="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-800"
      >
        <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
        <span>{{ successMessage }}</span>
      </div>

      <div
        v-if="error"
        class="mt-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"
      >
        {{ error }}
      </div>

      <!-- Clickable Stat Cards -->
      <div v-show="adminTab === 'all' || adminTab === 'rides'" class="space-y-8">
      <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
          <div class="flex items-center justify-between text-slate-500">
            <span class="text-xs font-semibold uppercase">Total Users</span>
            <Users class="h-4 w-4 text-violet-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-slate-900">{{ dashboard.stats.total_users }}</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
          <div class="flex items-center justify-between text-slate-500">
            <span class="text-xs font-semibold uppercase">Drivers / Passengers</span>
            <Car class="h-4 w-4 text-sky-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-slate-900">
            {{ dashboard.stats.drivers }} <span class="text-sm font-medium text-slate-400">/</span> {{ dashboard.stats.passengers }}
          </p>
        </div>

        <button
          type="button"
          @click="scrollToSection(pendingSectionRef)"
          class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 text-left shadow-xs transition hover:border-amber-400 hover:shadow-md cursor-pointer"
        >
          <div class="flex items-center justify-between text-amber-800">
            <span class="text-xs font-semibold uppercase">Pending Ride Cancel Approvals</span>
            <AlertTriangle class="h-4 w-4 text-amber-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-amber-900">
            {{ dashboard.stats.pending_ride_cancellations }}
          </p>
          <span class="text-[11px] font-bold text-amber-700">Review requests →</span>
        </button>

        <button
          type="button"
          @click="scrollToSection(pendingBookingsSectionRef)"
          class="rounded-2xl border border-amber-200 bg-amber-50/70 p-5 text-left shadow-xs transition hover:border-amber-400 hover:shadow-md cursor-pointer"
        >
          <div class="flex items-center justify-between text-amber-800">
            <span class="text-xs font-semibold uppercase">Pending Passenger Cancellations</span>
            <AlertTriangle class="h-4 w-4 text-amber-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-amber-900">
            {{ dashboard.stats.pending_booking_cancellations || 0 }}
          </p>
          <span class="text-[11px] font-bold text-amber-700">Review requests →</span>
        </button>

        <button
          type="button"
          @click="scrollToSection(activeRidesSectionRef)"
          class="rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-xs transition hover:border-sky-400 hover:shadow-md cursor-pointer"
        >
          <div class="flex items-center justify-between text-slate-500">
            <span class="text-xs font-semibold uppercase">Active Scheduled Rides</span>
            <Clock class="h-4 w-4 text-sky-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-slate-900">{{ dashboard.stats.scheduled_rides }}</p>
          <span class="text-[11px] font-bold text-sky-600">Manage / direct cancel →</span>
        </button>

        <button
          type="button"
          @click="scrollToSection(historySectionRef)"
          class="rounded-2xl border border-slate-200 bg-white p-5 text-left shadow-xs transition hover:border-rose-300 hover:shadow-md cursor-pointer"
        >
          <div class="flex items-center justify-between text-slate-500">
            <span class="text-xs font-semibold uppercase">Passenger Direct Cancellations</span>
            <X class="h-4 w-4 text-rose-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-rose-700">
            {{ dashboard.stats.passenger_cancellations }}
          </p>
          <span class="text-[11px] font-bold text-rose-600">View log →</span>
        </button>
      </div>

      <!-- Pending Individual Passenger Cancellation Requests -->
      <section
        ref="pendingBookingsSectionRef"
        class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
      >
        <div>
          <h2 class="text-lg font-bold text-slate-900">
            Pending Individual Passenger Cancellation Requests ({{ (dashboard.pending_booking_cancellations || []).length }})
          </h2>
          <p class="text-xs text-slate-500">
            Drivers cannot directly cancel an accepted passenger. Approve to cancel the passenger and restore seats, or reject to keep the passenger booked.
          </p>
        </div>

        <div
          v-if="!(dashboard.pending_booking_cancellations || []).length"
          class="mt-4 rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500"
        >
          No pending individual passenger cancellation requests.
        </div>

        <div v-else class="mt-4 space-y-4">
          <div
            v-for="booking in dashboard.pending_booking_cancellations"
            :key="booking.id"
            class="rounded-xl border border-amber-200 bg-amber-50/40 p-4"
          >
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-sm font-bold text-slate-900">
                    Passenger: {{ booking.passenger_name }} ({{ booking.seats_requested }} seat(s))
                  </span>
                  <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                    Pending Approval
                  </span>
                </div>
                <p v-if="booking.ride" class="mt-1 text-xs text-slate-600">
                  <Calendar class="inline h-3.5 w-3.5 text-sky-600" />
                  {{ booking.ride.origin_city }} → {{ booking.ride.destination_city }} ({{ booking.ride.journey_date }} at {{ booking.ride.departure_time }}) ·
                  Driver: <strong>{{ booking.ride.driving_driver_name || booking.driver?.name }}</strong>
                </p>
                <p class="mt-1.5 rounded-lg border border-amber-200 bg-white px-3 py-2 text-xs text-slate-800">
                  <strong>Reason:</strong> {{ booking.cancellation_reason }}
                  <template v-if="booking.cancellation_note"> — {{ booking.cancellation_note }}</template>
                </p>
              </div>
            </div>

            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
              <input
                v-model="bookingAdminNotes[booking.id]"
                type="text"
                placeholder="Optional admin note to driver..."
                class="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs outline-none focus:border-sky-500"
              />
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  :disabled="processingId === `booking-${booking.id}`"
                  @click="handleRejectBookingCancellation(booking.id)"
                  class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 disabled:opacity-60 cursor-pointer"
                >
                  <X class="h-3.5 w-3.5" /> Reject
                </button>
                <button
                  type="button"
                  :disabled="processingId === `booking-${booking.id}`"
                  @click="handleApproveBookingCancellation(booking.id)"
                  class="inline-flex items-center gap-1 rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                >
                  <Check class="h-3.5 w-3.5" /> Approve &amp; Cancel Passenger
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Pending Driver Ride Cancellation Requests -->
      <section
        ref="pendingSectionRef"
        class="mt-8 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
      >
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-lg font-bold text-slate-900">
              Pending Driver Ride Cancellation Requests ({{ dashboard.pending_ride_cancellations.length }})
            </h2>
            <p class="text-xs text-slate-500">
              Approve to cancel the ride and notify passengers, or reject to keep the ride active.
            </p>
          </div>
        </div>

        <div
          v-if="!dashboard.pending_ride_cancellations.length"
          class="mt-4 rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500"
        >
          No pending ride cancellation requests from drivers.
        </div>

        <div v-else class="mt-4 space-y-4">
          <div
            v-for="ride in dashboard.pending_ride_cancellations"
            :key="ride.id"
            class="rounded-xl border border-amber-200 bg-amber-50/40 p-4"
          >
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <RouterLink :to="`/rides/${ride.id}`" class="text-sm font-bold text-slate-900 hover:text-sky-700">
                    {{ ride.origin_city }} → {{ ride.destination_city }}
                  </RouterLink>
                  <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-bold text-amber-800">
                    Pending Approval
                  </span>
                  <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[10px] font-bold text-slate-700">
                    {{ ride.active_bookings_count || 0 }} active booking(s)
                  </span>
                </div>
                <p class="mt-1 text-xs text-slate-600">
                  <Calendar class="inline h-3.5 w-3.5 text-sky-600" />
                  {{ ride.journey_date }} at {{ ride.departure_time }} ·
                  Driver: <strong>{{ ride.driving_driver_name || ride.driver?.name }}</strong>
                  ({{ ride.driver?.email }})
                </p>
                <p class="mt-1.5 rounded-lg border border-amber-200 bg-white px-3 py-2 text-xs text-slate-800">
                  <strong>Reason:</strong> {{ ride.cancellation_reason }}
                  <template v-if="ride.cancellation_note"> — {{ ride.cancellation_note }}</template>
                </p>
              </div>
            </div>

            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
              <input
                v-model="adminNotes[ride.id]"
                type="text"
                placeholder="Optional admin note to driver..."
                class="flex-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs outline-none focus:border-sky-500"
              />
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  :disabled="processingId === ride.id"
                  @click="handleRejectCancellation(ride.id)"
                  class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-100 disabled:opacity-60 cursor-pointer"
                >
                  <X class="h-3.5 w-3.5" /> Reject
                </button>
                <button
                  type="button"
                  :disabled="processingId === ride.id"
                  @click="handleApproveCancellation(ride.id)"
                  class="inline-flex items-center gap-1 rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                >
                  <Check class="h-3.5 w-3.5" /> Approve &amp; Cancel Ride
                </button>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Active Scheduled Rides (Admin Direct Cancel) -->
      <section
        ref="activeRidesSectionRef"
        class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
      >
        <h2 class="text-lg font-bold text-slate-900">
          Active Scheduled Rides ({{ dashboard.scheduled_rides.length }})
        </h2>
        <p class="text-xs text-slate-500">
          Admin can directly cancel any active ride if needed.
        </p>

        <div
          v-if="!dashboard.scheduled_rides.length"
          class="mt-4 text-xs text-slate-400"
        >
          No active scheduled rides right now.
        </div>

        <div v-else class="mt-4 space-y-3">
          <div
            v-for="ride in dashboard.scheduled_rides"
            :key="ride.id"
            class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <RouterLink :to="`/rides/${ride.id}`" class="text-sm font-bold text-slate-900 hover:text-sky-700">
                  {{ ride.origin_city }} → {{ ride.destination_city }}
                </RouterLink>
                <p class="mt-0.5 text-slate-600">
                  {{ ride.journey_date }} at {{ ride.departure_time }} ·
                  Driver: {{ ride.driving_driver_name || ride.driver?.name }} ·
                  {{ ride.active_bookings_count || 0 }} active booking(s)
                </p>
              </div>

              <button
                v-if="directCancelRideId !== ride.id"
                type="button"
                @click="directCancelRideId = ride.id"
                class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
              >
                Direct Cancel Ride
              </button>
            </div>

            <form
              v-if="directCancelRideId === ride.id"
              @submit.prevent="handleDirectCancelRide(ride.id)"
              class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center"
            >
              <input
                v-model="directCancelReason"
                type="text"
                required
                placeholder="Reason for direct cancellation..."
                class="flex-1 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs outline-none focus:border-rose-500"
              />
              <div class="flex gap-2">
                <button
                  type="button"
                  @click="directCancelRideId = null"
                  class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-semibold text-slate-600 cursor-pointer"
                >
                  Keep
                </button>
                <button
                  type="submit"
                  :disabled="processingId === ride.id"
                  class="rounded-lg bg-rose-600 px-3 py-1.5 font-bold text-white hover:bg-rose-700 cursor-pointer"
                >
                  Confirm Direct Cancel
                </button>
              </div>
            </form>
          </div>
        </div>
      </section>

      <!-- Recent Cancellations Log -->
      <section
        ref="historySectionRef"
        class="mt-6 grid gap-6 lg:grid-cols-2"
      >
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
          <h3 class="text-base font-bold text-slate-900">
            Recent Driver Ride Cancellation Reviews
          </h3>
          <div v-if="!dashboard.recent_ride_cancellations.length" class="mt-4 text-xs text-slate-400">
            No reviewed ride cancellations yet.
          </div>
          <div v-else class="mt-3 space-y-2.5">
            <div
              v-for="ride in dashboard.recent_ride_cancellations"
              :key="ride.id"
              class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-slate-900">{{ ride.origin_city }} → {{ ride.destination_city }}</span>
                <span
                  class="rounded-full px-2 py-0.5 text-[10px] font-bold capitalize"
                  :class="ride.cancellation_status === 'approved' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'"
                >
                  {{ ride.cancellation_status }}
                </span>
              </div>
              <p class="mt-0.5 text-slate-600">
                Driver: {{ ride.driving_driver_name || ride.driver?.name }} · Reason: {{ ride.cancellation_reason }}
              </p>
            </div>
          </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
          <h3 class="text-base font-bold text-slate-900">
            Recent Passenger Direct Cancellations
          </h3>
          <div v-if="!dashboard.recent_passenger_cancellations.length" class="mt-4 text-xs text-slate-400">
            No passenger booking cancellations yet.
          </div>
          <div v-else class="mt-3 space-y-2.5">
            <div
              v-for="booking in dashboard.recent_passenger_cancellations"
              :key="booking.id"
              class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-slate-900">{{ booking.passenger_name }}</span>
                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">
                  Direct Cancel
                </span>
              </div>
              <p v-if="booking.ride" class="mt-0.5 text-slate-600">
                {{ booking.ride.origin_city }} → {{ booking.ride.destination_city }} ({{ booking.ride.journey_date }})
              </p>
              <p class="mt-0.5 text-slate-700">
                <strong>Reason:</strong> {{ booking.cancellation_reason || '—' }}
                <template v-if="booking.cancellation_note"> ({{ booking.cancellation_note }})</template>
              </p>
            </div>
          </div>
        </div>
      </section>
      </div>

      <!-- Diesel Delivery & Bulk Supply Management -->
      <section v-if="dieselAdmin" v-show="adminTab === 'all' || adminTab === 'diesel'" class="mt-8 space-y-6 rounded-3xl border border-sky-200 bg-white p-6 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
          <div class="flex items-center gap-2.5">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-sky-600 text-white">
              <Fuel class="h-5 w-5" />
            </div>
            <div>
              <h2 class="text-lg font-extrabold text-slate-900">Diesel Delivery &amp; Bulk Supply Management</h2>
              <p class="text-xs text-slate-500">Approve distributors, verify petroleum licences, manage pricing, commission, payments &amp; track deliveries</p>
            </div>
          </div>
          <div class="flex flex-wrap gap-2 text-xs font-bold">
            <span class="rounded-full bg-sky-100 px-3 py-1 text-sky-800">{{ dieselAdmin.summary.total_orders }} Orders</span>
            <span class="rounded-full bg-amber-100 px-3 py-1 text-amber-800">{{ dieselAdmin.summary.pending_distributors }} Pending Distributors</span>
            <span class="rounded-full bg-emerald-100 px-3 py-1 text-emerald-800">Commission: ₹{{ Number(dieselAdmin.summary.total_commission).toLocaleString() }}</span>
          </div>
        </div>

        <!-- Diesel Prices, Charges & Payment Methods -->
        <form @submit.prevent="saveDieselSettings" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
          <h3 class="text-sm font-extrabold text-slate-900">Pricing, Delivery Charges, Tax, Commission &amp; Payment Methods</h3>
          <div class="grid gap-3 sm:grid-cols-6 text-xs">
            <div>
              <label class="font-bold text-slate-600">Standard (₹/Ltr)</label>
              <input v-model.number="dieselSettingsForm.standard_price_per_liter" type="number" step="0.1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
            <div>
              <label class="font-bold text-slate-600">Bulk (₹/Ltr)</label>
              <input v-model.number="dieselSettingsForm.bulk_price_per_liter" type="number" step="0.1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
            <div>
              <label class="font-bold text-slate-600">Std Delivery (₹)</label>
              <input v-model.number="dieselSettingsForm.delivery_charge_standard" type="number" step="1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
            <div>
              <label class="font-bold text-slate-600">Bulk Delivery (₹)</label>
              <input v-model.number="dieselSettingsForm.delivery_charge_bulk" type="number" step="1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
            <div>
              <label class="font-bold text-slate-600">Tax (%)</label>
              <input v-model.number="dieselSettingsForm.tax_percent" type="number" step="0.1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
            <div>
              <label class="font-bold text-slate-600">Commission (%)</label>
              <input v-model.number="dieselSettingsForm.commission_percent" type="number" step="0.1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" />
            </div>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-3 pt-1 text-xs">
            <div class="flex flex-wrap gap-4 font-semibold text-slate-700">
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" v-model="dieselSettingsForm.allow_upi" /> Enable UPI</label>
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" v-model="dieselSettingsForm.allow_online" /> Enable Online Payment</label>
              <label class="inline-flex items-center gap-1.5"><input type="checkbox" v-model="dieselSettingsForm.allow_cash" /> Enable Cash</label>
            </div>
            <button type="submit" class="rounded-xl bg-sky-600 px-4 py-2 font-bold text-white hover:bg-sky-700 cursor-pointer">
              Save Diesel Settings
            </button>
          </div>
        </form>

        <!-- Distributor Verification & Licences -->
        <div>
          <h3 class="text-sm font-extrabold text-slate-900">Distributor Registrations &amp; Licence Verification</h3>
          <div v-if="!dieselAdmin.distributors.length" class="mt-2 text-xs text-slate-400">No distributors registered yet.</div>
          <div v-else class="mt-3 space-y-3">
            <div v-for="dist in dieselAdmin.distributors" :key="dist.id" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="font-extrabold text-slate-900">{{ dist.company_name }}</span>
                  <span class="ml-2 text-slate-600">Owner: {{ dist.owner_name }} ({{ dist.mobile_number }})</span>
                </div>
                <span class="rounded-full px-2.5 py-0.5 font-bold uppercase" :class="dist.verification_status === 'approved' ? 'bg-emerald-100 text-emerald-700' : dist.verification_status === 'rejected' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800'">
                  {{ dist.verification_status }}
                </span>
              </div>
              <p class="mt-1 text-slate-600">
                GST: <strong>{{ dist.gst_number }}</strong> • Licence: <strong>{{ dist.petroleum_licence_number }}</strong> • Stock: {{ dist.available_stock_liters }} Ltr • {{ dist.business_address }}
              </p>
              <div class="mt-2.5 flex flex-wrap items-center gap-2">
                <input v-model="distributorNotes[dist.id]" placeholder="Admin verification note (optional)" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1" />
                <button v-if="dist.verification_status !== 'approved'" type="button" @click="verifyDistributor(dist.id, 'approved')" class="rounded-lg bg-emerald-600 px-3 py-1 font-bold text-white hover:bg-emerald-700 cursor-pointer">
                  Approve Distributor
                </button>
                <button v-if="dist.verification_status !== 'rejected'" type="button" @click="verifyDistributor(dist.id, 'rejected')" class="rounded-lg bg-rose-600 px-3 py-1 font-bold text-white hover:bg-rose-700 cursor-pointer">
                  Reject
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Diesel Orders & Payments -->
        <div class="grid gap-6 lg:grid-cols-2">
          <div>
            <h3 class="text-sm font-extrabold text-slate-900">All Diesel Orders &amp; Active Tracking</h3>
            <div v-if="!dieselAdmin.orders.length" class="mt-2 text-xs text-slate-400">No diesel orders yet.</div>
            <div v-else class="mt-2 space-y-2.5">
              <div v-for="o in dieselAdmin.orders" :key="o.id" class="rounded-xl border border-slate-200 p-3 text-xs">
                <div class="flex justify-between font-bold">
                  <span>{{ o.order_number }} • {{ o.quantity_liters }} Ltr ({{ o.service_type }})</span>
                  <span class="uppercase text-sky-700">{{ o.status.replace(/_/g, ' ') }}</span>
                </div>
                <p class="mt-1 text-slate-600">{{ o.customer_name }} ({{ o.mobile_number }}) • ₹{{ Number(o.total_amount).toLocaleString() }}</p>
                <p class="text-slate-500">{{ o.delivery_address }}</p>
                <p v-if="o.current_driver_lat" class="mt-1 font-semibold text-emerald-700">
                  Live GPS: {{ o.current_driver_lat }}, {{ o.current_driver_lng }} (ETA ~{{ o.eta_minutes || '—' }}m)
                </p>
              </div>
            </div>
          </div>

          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Diesel Payments</h3>
            <div v-if="!dieselAdmin.payments.length" class="mt-2 text-xs text-slate-400">No diesel payments yet.</div>
            <div v-else class="mt-2 space-y-2.5">
              <div v-for="p in dieselAdmin.payments" :key="p.id" class="rounded-xl border border-slate-200 p-3 text-xs">
                <div class="flex items-center justify-between font-bold">
                  <span>{{ p.order?.order_number }} • ₹{{ Number(p.amount).toLocaleString() }} ({{ p.payment_method.toUpperCase() }})</span>
                  <span class="uppercase">{{ p.status }}</span>
                </div>
                <div class="mt-2 flex flex-wrap gap-1.5">
                  <button v-for="st in ['pending', 'paid', 'failed', 'refunded']" :key="st" type="button" @click="adminUpdateDieselPayment(p.id, st)" class="rounded border border-slate-200 px-2 py-0.5 text-[10px] font-bold uppercase hover:bg-slate-100 cursor-pointer">
                    {{ st }}
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Self-Drive Bike & Car Rental Management -->
      <section v-if="rentalAdmin" v-show="adminTab === 'all' || adminTab === 'rentals'" class="mt-8 space-y-6 rounded-3xl border border-indigo-200 bg-white p-6 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
          <div>
            <h2 class="text-lg font-extrabold text-slate-900">Self-Drive Bike &amp; Car Rental Management</h2>
            <p class="text-xs text-slate-500">Verify owner KYC, approve vehicles &amp; compliance docs, manage payouts, and configure commission</p>
          </div>
          <div class="flex flex-wrap gap-2 text-xs font-bold">
            <span class="rounded-full bg-indigo-100 px-3 py-1 text-indigo-800">{{ rentalAdmin.summary.total_bikes }} Bikes • {{ rentalAdmin.summary.total_cars }} Cars</span>
            <span class="rounded-full bg-amber-100 px-3 py-1 text-amber-800">{{ rentalAdmin.summary.pending_approvals }} Pending Approvals</span>
            <span class="rounded-full bg-emerald-100 px-3 py-1 text-emerald-800">Commission: ₹{{ Number(rentalAdmin.summary.gozoo_commission).toLocaleString() }}</span>
          </div>
        </div>

        <form @submit.prevent="saveRentalSettings" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 text-xs">
          <h3 class="text-sm font-extrabold text-slate-900">Rental Marketplace Settings</h3>
          <div class="grid gap-3 sm:grid-cols-5">
            <div><label class="font-bold">Commission (%)</label><input v-model.number="rentalSettingsForm.commission_percent" type="number" step="0.1" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" /></div>
            <div><label class="font-bold">Platform Fee (₹)</label><input v-model.number="rentalSettingsForm.customer_platform_fee" type="number" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" /></div>
            <div><label class="font-bold">Hold (mins)</label><input v-model.number="rentalSettingsForm.booking_hold_minutes" type="number" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" /></div>
            <div><label class="font-bold">Buffer (mins)</label><input v-model.number="rentalSettingsForm.pickup_buffer_minutes" type="number" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5" /></div>
            <div class="flex items-end"><button type="submit" class="w-full rounded-lg bg-indigo-600 py-2 font-bold text-white cursor-pointer">Save Rental Settings</button></div>
          </div>
        </form>

        <div class="grid gap-6 lg:grid-cols-2 text-xs">
          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Owner KYC Verification</h3>
            <div v-if="!rentalAdmin.owners.length" class="mt-2 text-slate-400">No rental owners yet.</div>
            <div v-else class="mt-2 space-y-2">
              <div v-for="ow in rentalAdmin.owners" :key="ow.id" class="rounded-xl border border-slate-200 p-3">
                <div class="flex justify-between font-bold"><span>{{ ow.full_name }} ({{ ow.city }})</span><span class="uppercase">{{ ow.kyc_status }}</span></div>
                <div class="mt-2 flex gap-2">
                  <button v-if="ow.kyc_status !== 'verified'" type="button" @click="verifyRentalOwner(ow.id, 'verified')" class="rounded bg-emerald-600 px-2.5 py-1 font-bold text-white cursor-pointer">Verify KYC</button>
                  <button v-if="ow.kyc_status !== 'rejected'" type="button" @click="verifyRentalOwner(ow.id, 'rejected')" class="rounded bg-rose-600 px-2.5 py-1 font-bold text-white cursor-pointer">Reject</button>
                </div>
              </div>
            </div>
          </div>

          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Vehicle Approvals</h3>
            <div v-if="!rentalAdmin.vehicles.length" class="mt-2 text-slate-400">No rental vehicles yet.</div>
            <div v-else class="mt-2 space-y-2">
              <div v-for="rv in rentalAdmin.vehicles" :key="rv.id" class="rounded-xl border border-slate-200 p-3">
                <div class="flex justify-between font-bold"><span>{{ rv.brand }} {{ rv.model }} ({{ rv.registration_number }})</span><span class="uppercase">{{ rv.approval_status }}</span></div>
                <div class="mt-2 flex gap-2">
                  <button v-if="rv.approval_status !== 'approved'" type="button" @click="moderateRentalVehicle(rv.id, true)" class="rounded bg-emerald-600 px-2.5 py-1 font-bold text-white cursor-pointer">Approve</button>
                  <button v-if="rv.approval_status !== 'rejected'" type="button" @click="moderateRentalVehicle(rv.id, false)" class="rounded bg-rose-600 px-2.5 py-1 font-bold text-white cursor-pointer">Reject</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div v-if="rentalAdmin.payouts.length" class="text-xs">
          <h3 class="text-sm font-extrabold text-slate-900">Owner Payout Requests</h3>
          <div class="mt-2 space-y-2">
            <div v-for="po in rentalAdmin.payouts" :key="po.id" class="flex items-center justify-between rounded-xl border border-slate-200 p-3">
              <span>{{ po.owner?.full_name }} • ₹{{ po.amount }} ({{ po.status }})</span>
              <button v-if="po.status === 'requested'" type="button" @click="processRentalPayout(po.id, 'paid')" class="rounded bg-sky-600 px-3 py-1 font-bold text-white cursor-pointer">Mark Paid</button>
            </div>
          </div>
        </div>
      </section>
    </template>
  </div>
</template>
