<script setup>
import { RouterLink, RouterView } from 'vue-router'
import { Fuel, ShieldCheck } from 'lucide-vue-next'
import Navbar from './components/Navbar.vue'
import GozooLogo from './components/GozooLogo.vue'
</script>

<template>
  <div class="min-h-screen flex flex-col bg-slate-50 text-slate-900 antialiased">
    <Navbar />
    <main class="flex-1">
      <RouterView />
    </main>

    <footer class="border-t border-slate-200 bg-slate-900 text-slate-300">
      <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6">
        <div class="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <GozooLogo :dark="true" />
            <p class="mt-3 text-xs leading-relaxed text-slate-400">
              Unified platform for intercity carpooling, verified self-drive bike &amp; car rentals, and authorized diesel delivery.
            </p>
          </div>

          <div>
            <p class="text-xs font-extrabold uppercase tracking-wider text-white">Mobility</p>
            <ul class="mt-3 space-y-2 text-xs">
              <li><RouterLink to="/" class="hover:text-sky-400 transition">Find a Ride</RouterLink></li>
              <li><RouterLink to="/drivers" class="hover:text-sky-400 transition">Browse Drivers</RouterLink></li>
              <li><RouterLink to="/dashboard?tab=rides" class="hover:text-sky-400 transition">Publish a Ride</RouterLink></li>
            </ul>
          </div>

          <div>
            <p class="text-xs font-extrabold uppercase tracking-wider text-white">Rentals &amp; Fuel</p>
            <ul class="mt-3 space-y-2 text-xs">
              <li><RouterLink to="/rentals" class="hover:text-sky-400 transition">Bike &amp; Car Rentals</RouterLink></li>
              <li><RouterLink to="/rentals/owner" class="hover:text-sky-400 transition">List Your Vehicle</RouterLink></li>
              <li>
                <RouterLink to="/diesel-delivery" class="inline-flex items-center gap-1 hover:text-amber-400 transition">
                  <Fuel class="h-3.5 w-3.5" /> Diesel Delivery
                </RouterLink>
              </li>
            </ul>
          </div>

          <div>
            <p class="text-xs font-extrabold uppercase tracking-wider text-white">Trust &amp; Compliance</p>
            <p class="mt-3 flex items-start gap-2 text-xs text-slate-400">
              <ShieldCheck class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400" />
              <span>Admin-verified owners, KYC compliance checks, OTP handovers, and encrypted Razorpay &amp; Google OAuth flows.</span>
            </p>
          </div>
        </div>

        <div class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-slate-800 pt-6 text-[11px] text-slate-500">
          <p>© {{ new Date().getFullYear() }} GOZOO (gozoo.in). All rights reserved.</p>
          <div class="flex items-center gap-4">
            <RouterLink to="/terms" class="text-slate-300 hover:text-sky-400 transition">Terms &amp; Conditions</RouterLink>
            <span>Built for responsive desktop, tablet &amp; mobile experiences.</span>
          </div>
        </div>
      </div>
    </footer>
  </div>
</template>
