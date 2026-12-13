<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import { AlertCircle, Car, CheckCircle2, Fuel, KeyRound, ShieldCheck } from 'lucide-vue-next'
import api from '../services/api'

const route = useRoute()

const googleConfigured = ref(true)
const checkingStatus = ref(true)

const errorBanner = computed(() => {
  const err = route.query.error
  if (!err) return ''
  if (err === 'google_not_configured') {
    return 'Google OAuth credentials are not configured yet. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env.'
  }
  if (err === 'google_access_denied') {
    return 'Google sign-in was cancelled. Please try again.'
  }
  if (err === 'invalid_oauth_state') {
    return 'Your Google sign-in session expired or did not match. Please try signing in again.'
  }
  if (err === 'google_token_exchange_failed') {
    return 'Google sign-in failed while exchanging the authorization code. Verify your Authorized Redirect URI in Google Cloud Console and server SSL/cURL support.'
  }
  if (err === 'google_token_missing' || err === 'google_userinfo_failed' || err === 'google_email_missing') {
    return 'Could not retrieve your Google profile details. Please try again.'
  }
  if (err === 'account_inactive') {
    return 'Your account is currently inactive.'
  }
  return 'Google sign-in could not be completed. Please try again.'
})

const googleRedirectUrl = computed(() => {
  const redirectTarget = typeof route.query.redirect === 'string' ? route.query.redirect : '/dashboard'
  const base = (import.meta.env.VITE_API_URL || '/api').replace(/\/$/, '')
  return `${base}/auth/google/redirect?redirect=${encodeURIComponent(redirectTarget)}`
})

onMounted(async () => {
  try {
    const { data } = await api.get('/auth/google/status')
    googleConfigured.value = Boolean(data.configured)
  } catch {
    googleConfigured.value = false
  } finally {
    checkingStatus.value = false
  }
})
</script>

<template>
  <div class="mx-auto flex min-h-[calc(100vh-73px)] max-w-5xl items-center px-4 py-10 sm:px-6">
    <div class="grid w-full overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl lg:grid-cols-12">
      <!-- Brand & Feature Showcase Panel -->
      <div class="flex flex-col justify-between bg-gradient-to-br from-slate-900 via-sky-900 to-blue-800 p-8 text-white lg:col-span-6 sm:p-10">
        <div>
          <div class="inline-flex items-center gap-2.5 rounded-2xl border border-white/15 bg-white/10 px-3.5 py-2 backdrop-blur-sm">
            <Car class="h-5 w-5 text-sky-300" />
            <span class="text-sm font-extrabold tracking-wide">GOZOO Mobility</span>
          </div>

          <h1 class="mt-6 text-2xl font-extrabold tracking-tight sm:text-3xl">
            One account for rides, rentals &amp; fuel delivery.
          </h1>
          <p class="mt-2.5 text-sm leading-relaxed text-sky-100/90">
            Sign in securely with Google to book intercity rides, rent verified bikes &amp; cars, or order authorized diesel delivery.
          </p>

          <div class="mt-7 space-y-3.5 text-xs">
            <div class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 p-3.5">
              <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-emerald-300" />
              <div>
                <p class="font-bold text-white">Carpooling &amp; Intercity Rides</p>
                <p class="mt-0.5 text-sky-100/80">Book seats instantly or add your vehicle to publish rides as a driver.</p>
              </div>
            </div>
            <div class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 p-3.5">
              <KeyRound class="mt-0.5 h-4 w-4 shrink-0 text-sky-300" />
              <div>
                <p class="font-bold text-white">Self-Drive Bike &amp; Car Rentals</p>
                <p class="mt-0.5 text-sky-100/80">KYC-verified owners, OTP handover/return, and Razorpay or Cash on Pickup.</p>
              </div>
            </div>
            <div class="flex items-start gap-3 rounded-2xl border border-white/10 bg-white/5 p-3.5">
              <Fuel class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
              <div>
                <p class="font-bold text-white">Diesel Delivery &amp; Bulk Supply</p>
                <p class="mt-0.5 text-sky-100/80">Order standard or bulk diesel with live T → D Google Maps tracking.</p>
              </div>
            </div>
          </div>
        </div>

        <p class="mt-8 text-[11px] text-sky-200/70">
          Protected by Google OAuth 2.0 &amp; Sanctum token security.
        </p>
      </div>

      <!-- Sign-In Card -->
      <div class="flex flex-col justify-center p-8 lg:col-span-6 sm:p-10">
        <div class="mx-auto w-full max-w-sm">
          <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-sky-600 text-white shadow-sm">
            <ShieldCheck class="h-6 w-6" />
          </div>

          <h2 class="mt-4 text-2xl font-extrabold text-slate-900">Welcome to GOZOO</h2>
          <p class="mt-1.5 text-sm text-slate-600">
            Continue with your Google account to access your dashboard and bookings.
          </p>

          <div
            v-if="errorBanner"
            class="mt-5 flex items-start gap-2.5 rounded-2xl border border-rose-200 bg-rose-50 p-3.5 text-xs font-medium text-rose-700"
          >
            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
            <span>{{ errorBanner }}</span>
          </div>

          <div
            v-if="!checkingStatus && !googleConfigured && !errorBanner"
            class="mt-5 flex items-start gap-2.5 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-800"
          >
            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
            <span>
              Add <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code> to enable live Google OAuth sign-in.
            </span>
          </div>

          <div class="mt-6">
            <a
              :href="googleRedirectUrl"
              class="flex w-full items-center justify-center gap-3 rounded-2xl border border-slate-300 bg-white px-5 py-3.5 text-sm font-bold text-slate-800 shadow-sm transition hover:border-sky-500 hover:bg-sky-50/40"
            >
              <svg class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
                <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
                <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
              </svg>
              <span>Continue with Google</span>
            </a>
          </div>

          <div class="mt-6 rounded-2xl border border-slate-100 bg-slate-50 p-4 text-xs text-slate-600">
            <p class="font-bold text-slate-800">Role-ready account</p>
            <p class="mt-1 leading-relaxed">
              New Google accounts start as a <strong>Passenger</strong>. You can add vehicles anytime to publish rides, list rentals, or supply diesel.
            </p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
