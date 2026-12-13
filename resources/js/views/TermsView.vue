<script setup>
import { ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  ArrowLeft,
  Car,
  CheckCircle2,
  CreditCard,
  FileText,
  Fuel,
  KeyRound,
  Lock,
  Mail,
  Printer,
  Scale,
  ShieldCheck,
} from 'lucide-vue-next'

const activeSection = ref('acceptance')

const sections = [
  { id: 'acceptance', num: '01', title: 'Acceptance of Terms' },
  { id: 'ridesharing', num: '02', title: 'Carpooling & Point-to-Point Rides' },
  { id: 'rentals', num: '03', title: 'Self-Drive Bike & Car Rentals' },
  { id: 'diesel', num: '04', title: 'Diesel Delivery & Bulk Supply' },
  { id: 'payments', num: '05', title: 'Payments, Cancellations & Refunds' },
  { id: 'privacy', num: '06', title: 'Privacy, GPS & Account Security' },
  { id: 'contact', num: '07', title: 'Governing Law & Contact' },
]

function scrollToSection(id) {
  activeSection.value = id
  const el = document.getElementById(id)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

function printPage() {
  window.print()
}
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6 sm:py-10">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <RouterLink to="/" class="inline-flex items-center gap-1.5 text-xs font-bold text-sky-600 hover:underline">
        <ArrowLeft class="h-3.5 w-3.5" />
        Back to Home
      </RouterLink>
      <button
        type="button"
        @click="printPage"
        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-700 shadow-xs transition hover:bg-slate-50 cursor-pointer print:hidden"
      >
        <Printer class="h-3.5 w-3.5 text-sky-600" />
        Print / Save PDF
      </button>
    </div>

    <!-- Executive Animated Hero Banner -->
    <div class="animate-banner-bg relative mt-4 overflow-hidden rounded-3xl bg-gradient-to-br from-slate-950 via-sky-900 to-blue-800 p-6 text-white shadow-xl sm:p-10">
      <div class="animate-float-slow pointer-events-none absolute -top-16 -right-16 h-56 w-56 rounded-full bg-sky-400/20 blur-3xl" />
      <div class="relative z-10 flex flex-wrap items-end justify-between gap-4">
        <div>
          <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-bold text-sky-100 backdrop-blur-sm">
            <Scale class="h-3.5 w-3.5 text-amber-300" />
            GOZOO Legal Agreement
          </span>
          <h1 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-4xl">
            Terms &amp; Conditions
          </h1>
          <p class="mt-2 max-w-2xl text-xs text-sky-100/90 sm:text-sm">
            Governing Carpooling &amp; Point-to-Point Ridesharing, Self-Drive Bike &amp; Car Rentals, and Authorized Diesel Delivery on <strong>gozoo.in</strong>.
          </p>
        </div>

        <div class="flex flex-wrap gap-2 text-[11px] font-bold">
          <span class="rounded-xl border border-white/15 bg-white/10 px-3 py-1.5">Effective: Dec 2026</span>
          <span class="rounded-xl border border-white/15 bg-white/10 px-3 py-1.5">Jurisdiction: India</span>
        </div>
      </div>
    </div>

    <!-- Main 2-Column Layout -->
    <div class="mt-8 grid gap-6 lg:grid-cols-12">
      <!-- Sticky Left Table of Contents -->
      <aside class="lg:col-span-4 print:hidden">
        <div class="sticky top-24 space-y-4">
          <div class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="flex items-center gap-2 text-xs font-extrabold uppercase tracking-wider text-slate-500">
              <FileText class="h-3.5 w-3.5 text-sky-600" />
              Table of Contents
            </p>
            <nav class="mt-3 space-y-1">
              <button
                v-for="sec in sections"
                :key="sec.id"
                type="button"
                @click="scrollToSection(sec.id)"
                class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left text-xs font-bold transition cursor-pointer"
                :class="
                  activeSection === sec.id
                    ? 'bg-sky-600 text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900'
                "
              >
                <span class="opacity-70">{{ sec.num }}</span>
                <span class="truncate">{{ sec.title }}</span>
              </button>
            </nav>
          </div>

          <div class="rounded-3xl border border-emerald-200 bg-emerald-50/70 p-5 text-xs text-emerald-950">
            <p class="flex items-center gap-1.5 font-extrabold">
              <ShieldCheck class="h-4 w-4 text-emerald-600" />
              Platform Safety Commitment
            </p>
            <p class="mt-1.5 leading-relaxed text-emerald-900/80">
              GOZOO enforces Admin KYC verification, compliance document expiry checks, OTP handovers, and server-side price &amp; seat locking across all services.
            </p>
          </div>
        </div>
      </aside>

      <!-- Right Terms Sections -->
      <div class="lg:col-span-8 space-y-5">
        <!-- 01 -->
        <section id="acceptance" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-100 text-xs font-extrabold text-sky-700">01</span>
            <h2 class="text-lg font-extrabold text-slate-900">Acceptance of Terms</h2>
          </div>
          <p class="mt-3 text-sm leading-relaxed text-slate-600">
            By accessing or using <strong>GOZOO (gozoo.in)</strong>, you agree to comply with these Terms &amp; Conditions, all service-specific rules below, and applicable Indian motor vehicle, petroleum, and digital payment laws. If you do not agree, please discontinue use of the platform.
          </p>
        </section>

        <!-- 02 -->
        <section id="ridesharing" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-100 text-sky-700">
              <Car class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">02. Carpooling &amp; Point-to-Point Ridesharing</h2>
          </div>
          <ul class="mt-3 space-y-2 text-sm text-slate-600">
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" /><span>Drivers must hold a valid Driving Licence, vehicle RC, and active insurance for every published ride.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" /><span>Passengers may only board from upcoming, non-departed stops. Once a driver departs from a stop, that boarding point closes automatically.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-sky-600" /><span>Point-to-point fares and segment seat availability are calculated strictly on the GOZOO backend.</span></li>
          </ul>
        </section>

        <!-- 03 -->
        <section id="rentals" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700">
              <KeyRound class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">03. Self-Drive Bike &amp; Car Rentals</h2>
          </div>
          <ul class="mt-3 space-y-2 text-sm text-slate-600">
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" /><span>Third-party vehicle owners must pass Admin KYC verification, and every vehicle requires verified RC, insurance, and self-drive permit documents.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" /><span>Customers must hold a valid Driving Licence, accept the rental agreement at checkout, and complete OTP verification at pickup and return.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-indigo-600" /><span>Refundable security deposits are settled after return inspection, less any verified damage or late-return charges.</span></li>
          </ul>
        </section>

        <!-- 04 -->
        <section id="diesel" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-100 text-amber-700">
              <Fuel class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">04. Diesel Delivery &amp; Bulk Diesel Supply</h2>
          </div>
          <ul class="mt-3 space-y-2 text-sm text-slate-600">
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" /><span>Diesel orders are fulfilled exclusively by Admin-verified distributors holding valid GST and petroleum storage, transport, and dispensing licences.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" /><span>Bulk Diesel Supply requires a minimum order of <strong>1,000 Litres</strong>.</span></li>
            <li class="flex items-start gap-2"><CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" /><span>Customers may cancel a diesel order only within <strong>10 minutes</strong> of placement while it remains in <em>Order Placed</em> status.</span></li>
          </ul>
        </section>

        <!-- 05 -->
        <section id="payments" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
              <CreditCard class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">05. Payments, Cancellations &amp; Refunds</h2>
          </div>
          <p class="mt-3 text-sm leading-relaxed text-slate-600">
            Online payments are processed through authorized gateways (including Razorpay with signature and webhook verification). Cash on Pickup / Delivery is available only when enabled by Admin. Refund amounts depend on cancellation timing and inspection outcomes displayed at booking.
          </p>
        </section>

        <!-- 06 -->
        <section id="privacy" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-slate-100 text-slate-700">
              <Lock class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">06. Privacy, GPS Tracking &amp; Account Security</h2>
          </div>
          <p class="mt-3 text-sm leading-relaxed text-slate-600">
            Live GPS coordinates shared during active rides or diesel deliveries are used strictly for route tracking, geofence stop verification, and safety, and are visible only to authorized participants and Admins. You are responsible for safeguarding your Google account and handover OTPs.
          </p>
        </section>

        <!-- 07 -->
        <section id="contact" class="scroll-mt-24 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
          <div class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-sky-100 text-sky-700">
              <Mail class="h-4 w-4" />
            </span>
            <h2 class="text-lg font-extrabold text-slate-900">07. Governing Law &amp; Contact</h2>
          </div>
          <p class="mt-3 text-sm leading-relaxed text-slate-600">
            These Terms are governed by the laws of India. For legal inquiries, compliance verification, or booking disputes, contact the GOZOO support team at <strong>gozoo.in</strong>.
          </p>
        </section>
      </div>
    </div>
  </div>
</template>
