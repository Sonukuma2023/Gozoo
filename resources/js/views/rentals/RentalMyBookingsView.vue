<script setup>
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { AlertCircle, CheckCircle2, CreditCard, KeyRound, Star } from 'lucide-vue-next'
import api from '../../services/api'

const loading = ref(true)
const bookings = ref([])
const errorMessage = ref('')
const successMessage = ref('')
const otpDisplay = reactive({})
const reviewForm = reactive({})

async function loadBookings() {
  loading.value = true
  try {
    const { data } = await api.get('/rentals/my-bookings')
    bookings.value = data.bookings || []
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load your rental bookings.'
  } finally {
    loading.value = false
  }
}

async function payWithRazorpay(booking) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post('/rentals/payments/create-order', { booking_id: booking.id })
    if (!window.Razorpay) {
      errorMessage.value = `Razorpay order ${data.razorpay_order.id} created. Load checkout.razorpay.com/v1/checkout.js to complete payment.`
      return
    }
    const rzp = new window.Razorpay({
      key: data.key_id,
      amount: data.razorpay_order.amount,
      currency: data.razorpay_order.currency,
      name: 'GOZOO Rentals',
      description: `Booking ${booking.booking_number}`,
      order_id: data.razorpay_order.id,
      handler: async (response) => {
        await api.post('/rentals/payments/verify', response)
        successMessage.value = 'Payment verified successfully!'
        await loadBookings()
      },
    })
    rzp.open()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to initiate payment.'
  }
}

async function generateOtp(bookingId, type) {
  try {
    const url = type === 'pickup'
      ? `/rentals/owner/bookings/${bookingId}/pickup-otp`
      : `/rentals/owner/bookings/${bookingId}/return-otp`
    const { data } = await api.post(url)
    otpDisplay[`${bookingId}_${type}`] = data.otp
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to generate OTP.'
  }
}

async function cancelBooking(bookingId) {
  try {
    await api.post(`/rentals/bookings/${bookingId}/cancel`, { reason: 'Cancelled by customer' })
    successMessage.value = 'Booking cancelled.'
    await loadBookings()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to cancel booking.'
  }
}

async function submitReview(bookingId) {
  const f = reviewForm[bookingId] || { rating: 5, comment: '' }
  try {
    await api.post(`/rentals/bookings/${bookingId}/review`, f)
    successMessage.value = 'Thank you for your review!'
    await loadBookings()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to submit review.'
  }
}

onMounted(loadBookings)
</script>

<template>
  <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
    <div class="flex items-center justify-between">
      <h1 class="text-2xl font-extrabold text-slate-900">My Rental Bookings</h1>
      <RouterLink to="/rentals" class="rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white hover:bg-sky-700">
        Browse Vehicles
      </RouterLink>
    </div>

    <div v-if="errorMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
      <AlertCircle class="h-4 w-4" /> {{ errorMessage }}
    </div>
    <div v-if="successMessage" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-800">
      <CheckCircle2 class="h-4 w-4" /> {{ successMessage }}
    </div>

    <div v-if="loading" class="mt-6 text-sm text-slate-500">Loading rental bookings...</div>
    <div v-else-if="bookings.length === 0" class="mt-6 rounded-3xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">
      You have no rental bookings yet.
    </div>

    <div v-else class="mt-6 space-y-4">
      <div v-for="b in bookings" :key="b.id" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p class="text-xs font-bold text-slate-500">{{ b.booking_number }}</p>
            <h2 class="text-base font-extrabold text-slate-900">
              {{ b.vehicle?.brand }} {{ b.vehicle?.model }} • ₹{{ Number(b.total_amount).toLocaleString() }}
            </h2>
          </div>
          <div class="flex gap-2 text-[11px] font-bold uppercase">
            <span class="rounded-full bg-sky-100 px-2.5 py-1 text-sky-800">{{ b.booking_status.replace(/_/g, ' ') }}</span>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-slate-700">{{ b.payment_status.replace(/_/g, ' ') }}</span>
          </div>
        </div>

        <p class="text-xs text-slate-600">
          Pickup: <strong>{{ b.pickup_at }}</strong> → Return: <strong>{{ b.return_at }}</strong> • {{ b.pickup_address_snapshot }}
        </p>

        <div class="flex flex-wrap gap-2">
          <button
            v-if="b.payment_method === 'online' && b.payment_status !== 'paid' && ['accepted_payment_pending', 'pending_owner'].includes(b.booking_status)"
            type="button"
            @click="payWithRazorpay(b)"
            class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-1.5 text-xs font-bold text-white cursor-pointer"
          >
            <CreditCard class="h-3.5 w-3.5" /> Pay Now (Razorpay)
          </button>

          <button
            v-if="b.booking_status === 'confirmed' && b.payment_status === 'paid'"
            type="button"
            @click="generateOtp(b.id, 'pickup')"
            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white cursor-pointer"
          >
            <KeyRound class="h-3.5 w-3.5" /> Get Pickup OTP
          </button>

          <button
            v-if="b.booking_status === 'active_rental'"
            type="button"
            @click="generateOtp(b.id, 'return')"
            class="inline-flex items-center gap-1.5 rounded-xl bg-indigo-600 px-4 py-1.5 text-xs font-bold text-white cursor-pointer"
          >
            <KeyRound class="h-3.5 w-3.5" /> Get Return OTP
          </button>

          <button
            v-if="['pending_owner', 'accepted_payment_pending', 'confirmed'].includes(b.booking_status)"
            type="button"
            @click="cancelBooking(b.id)"
            class="rounded-xl border border-rose-200 px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
          >
            Cancel Booking
          </button>
        </div>

        <div v-if="otpDisplay[`${b.id}_pickup`] || otpDisplay[`${b.id}_return`]" class="rounded-xl bg-amber-50 p-3 text-xs font-extrabold text-amber-900">
          Share this OTP with the Owner during handover/return:
          <span class="ml-2 text-base tracking-widest">{{ otpDisplay[`${b.id}_pickup`] || otpDisplay[`${b.id}_return`] }}</span>
        </div>

        <div v-if="b.booking_status === 'completed' && !b.review" class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 text-xs">
          <select v-model="(reviewForm[b.id] = reviewForm[b.id] || { rating: 5, comment: '' }).rating" class="rounded-lg border border-slate-300 px-2 py-1">
            <option v-for="n in [5,4,3,2,1]" :key="n" :value="n">{{ n }} Stars</option>
          </select>
          <input v-model="reviewForm[b.id].comment" placeholder="Write a review..." class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1" />
          <button type="button" @click="submitReview(b.id)" class="inline-flex items-center gap-1 rounded-lg bg-amber-500 px-3 py-1 font-bold text-slate-950 cursor-pointer">
            <Star class="h-3.5 w-3.5" /> Submit Review
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
