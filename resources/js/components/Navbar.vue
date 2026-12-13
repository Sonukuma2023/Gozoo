<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  AlertTriangle,
  Bell,
  Car,
  CheckCheck,
  CheckCircle2,
  LayoutDashboard,
  LogOut,
  Menu,
  PlusCircle,
  Search,
  Users,
  X,
} from 'lucide-vue-next'
import { useAuthStore } from '../stores/auth'
import { useNotificationsStore } from '../stores/notifications'
import GozooLogo from './GozooLogo.vue'

const auth = useAuthStore()
const notificationsStore = useNotificationsStore()
const route = useRoute()
const router = useRouter()

const showNotifications = ref(false)
const mobileMenuOpen = ref(false)
const dropdownRef = ref(null)

watch(
  () => auth.isAuthenticated,
  (isAuth) => {
    if (isAuth) {
      notificationsStore.startPolling(10000)
    } else {
      notificationsStore.clear()
      showNotifications.value = false
    }
  },
  { immediate: true }
)

function handleDocumentClick(event) {
  if (dropdownRef.value && !dropdownRef.value.contains(event.target)) {
    showNotifications.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick)
})

onUnmounted(() => {
  document.removeEventListener('click', handleDocumentClick)
  notificationsStore.stopPolling()
})

function isCancellationNotification(type) {
  return [
    'ride_cancelled_by_driver',
    'ride_cancelled_self',
    'ride_cancel_requested',
    'ride_cancel_request_submitted',
    'ride_cancel_rejected',
    'booking_cancelled_by_passenger',
    'booking_cancelled_by_driver',
    'booking_cancel_requested',
    'booking_cancel_request_submitted',
    'booking_cancel_rejected',
    'booking_cancelled_self',
  ].includes(type)
}

function formatNotifTime(iso) {
  if (!iso) return ''
  try {
    return new Date(iso).toLocaleString([], {
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  } catch {
    return ''
  }
}

async function openNotification(item) {
  if (!item.read_at) {
    await notificationsStore.markRead(item.id)
  }
  showNotifications.value = false

  if (item.type === 'ride_cancel_requested' || item.type === 'booking_cancel_requested') {
    router.push('/admin/dashboard')
    return
  }

  if (
    item.type === 'booking_cancelled_by_passenger' ||
    item.type === 'booking_cancel_request_submitted' ||
    item.type === 'booking_cancel_rejected' ||
    item.type === 'booking_requested' ||
    item.type === 'ride_cancelled_self' ||
    item.type === 'ride_cancel_request_submitted' ||
    item.type === 'ride_cancel_rejected'
  ) {
    router.push('/dashboard?tab=rides')
    return
  }

  if (
    item.type === 'ride_cancelled_by_driver' ||
    item.type === 'booking_cancelled_by_driver' ||
    item.type === 'booking_cancelled_self' ||
    item.type === 'booking_accepted' ||
    item.type === 'booking_rejected'
  ) {
    router.push('/dashboard?tab=bookings')
    return
  }

  if (item.ride_id) {
    router.push(`/rides/${item.ride_id}`)
  }
}

async function handleLogout() {
  notificationsStore.clear()
  await auth.logout()
  router.push('/')
}
</script>

<template>
  <header class="sticky top-0 z-30 border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
      <RouterLink to="/" class="no-underline">
        <GozooLogo />
      </RouterLink>

      <nav class="flex items-center gap-1.5 sm:gap-2">
        <RouterLink
          to="/"
          class="hidden md:inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition"
          :class="
            route.path === '/'
              ? 'bg-sky-50 text-sky-700'
              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
          "
        >
          <Search class="h-4 w-4" />
          <span>Search</span>
        </RouterLink>

        <RouterLink
          to="/drivers"
          class="hidden md:inline-flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition"
          :class="
            route.path.startsWith('/drivers')
              ? 'bg-sky-50 text-sky-700'
              : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
          "
        >
          <Users class="h-4 w-4" />
          <span>Drivers</span>
        </RouterLink>

        <template v-if="auth.isAuthenticated">
          <!-- Notifications Bell -->
          <div ref="dropdownRef" class="relative">
            <button
              type="button"
              @click="showNotifications = !showNotifications"
              title="Notifications"
              aria-label="Notifications"
              class="relative inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 transition hover:bg-slate-50 hover:text-sky-700 cursor-pointer"
            >
              <Bell class="h-4 w-4" />
              <span
                v-if="notificationsStore.unreadCount > 0"
                class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white shadow-xs"
              >
                {{ notificationsStore.unreadCount > 9 ? '9+' : notificationsStore.unreadCount }}
              </span>
            </button>

            <div
              v-if="showNotifications"
              class="fixed left-3 right-3 top-16 z-50 rounded-2xl border border-slate-200 bg-white shadow-xl overflow-hidden sm:absolute sm:left-auto sm:right-0 sm:top-auto sm:mt-2 sm:w-96"
            >
              <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-3">
                <div>
                  <h3 class="text-sm font-bold text-slate-900">Notifications</h3>
                  <p class="text-[11px] text-slate-500">
                    {{ notificationsStore.unreadCount }} unread update(s)
                  </p>
                </div>
                <button
                  v-if="notificationsStore.unreadCount > 0"
                  type="button"
                  @click="notificationsStore.markAllRead()"
                  class="inline-flex items-center gap-1 rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-sky-700 border border-slate-200 hover:bg-sky-50 cursor-pointer"
                >
                  <CheckCheck class="h-3.5 w-3.5" />
                  Mark all read
                </button>
              </div>

              <div class="max-h-[70vh] overflow-y-auto divide-y divide-slate-100 sm:max-h-80">
                <div
                  v-if="notificationsStore.notifications.length === 0"
                  class="px-4 py-8 text-center text-xs text-slate-400"
                >
                  No notifications yet. Ride &amp; cancellation alerts appear here.
                </div>

                <button
                  v-for="item in notificationsStore.notifications"
                  :key="item.id"
                  type="button"
                  @click="openNotification(item)"
                  class="flex w-full items-start gap-3 px-4 py-3 text-left transition hover:bg-slate-50 cursor-pointer"
                  :class="!item.read_at ? 'bg-sky-50/60' : 'bg-white'"
                >
                  <span
                    class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl"
                    :class="
                      isCancellationNotification(item.type)
                        ? 'bg-rose-100 text-rose-600'
                        : 'bg-emerald-100 text-emerald-600'
                    "
                  >
                    <AlertTriangle v-if="isCancellationNotification(item.type)" class="h-4 w-4" />
                    <CheckCircle2 v-else class="h-4 w-4" />
                  </span>
                  <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                      <p class="truncate text-xs font-bold text-slate-900">
                        {{ item.title }}
                      </p>
                      <span
                        v-if="!item.read_at"
                        class="h-2 w-2 shrink-0 rounded-full bg-rose-500"
                      />
                    </div>
                    <p class="mt-0.5 break-words text-xs text-slate-600 leading-snug">
                      {{ item.message }}
                    </p>
                    <p class="mt-1 text-[10px] text-slate-400">
                      {{ formatNotifTime(item.created_at) }}
                    </p>
                  </div>
                </button>
              </div>
            </div>
          </div>

          <RouterLink
            to="/dashboard?tab=rides"
            class="hidden md:inline-flex items-center gap-1.5 rounded-xl border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-bold text-sky-700 transition hover:bg-sky-100"
          >
            <PlusCircle class="h-3.5 w-3.5" />
            <span>Publish a Ride</span>
          </RouterLink>

          <RouterLink
            :to="auth.dashboardPath"
            class="inline-flex items-center gap-2 rounded-xl px-2.5 py-1.5 text-sm font-semibold transition"
            :class="
              route.path.startsWith('/dashboard')
                ? 'bg-slate-100 text-slate-900'
                : 'text-slate-700 hover:bg-slate-100'
            "
          >
            <img
              v-if="auth.user?.avatar_url"
              :src="auth.user.avatar_url"
              alt=""
              class="h-7 w-7 rounded-full object-cover"
            />
            <LayoutDashboard v-else class="h-4 w-4 text-sky-600" />
            <span class="hidden md:inline">{{ auth.user?.name }}</span>
          </RouterLink>

          <button
            type="button"
            @click="handleLogout"
            class="hidden md:inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 hover:text-rose-600 cursor-pointer"
          >
            <LogOut class="h-3.5 w-3.5" />
            <span>Logout</span>
          </button>
        </template>

        <template v-else>
          <RouterLink
            to="/login"
            class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs sm:text-sm font-bold text-slate-800 shadow-xs transition hover:border-sky-400 hover:bg-slate-50"
          >
            <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
              <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z" />
              <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z" />
              <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z" />
              <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z" />
            </svg>
            <span class="hidden sm:inline">Continue with Google</span>
            <span class="sm:hidden">Sign In</span>
          </RouterLink>
        </template>

        <button
          type="button"
          @click="mobileMenuOpen = !mobileMenuOpen"
          class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 md:hidden cursor-pointer"
          aria-label="Toggle Menu"
        >
          <X v-if="mobileMenuOpen" class="h-4 w-4" />
          <Menu v-else class="h-4 w-4" />
        </button>
      </nav>
    </div>

    <!-- Mobile Responsive Drawer -->
    <div v-if="mobileMenuOpen" class="border-t border-slate-100 bg-white px-4 py-3 md:hidden">
      <div class="flex flex-col gap-1.5 text-sm font-semibold">
        <RouterLink to="/" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-slate-700 hover:bg-sky-50 hover:text-sky-700">Find a Ride</RouterLink>
        <RouterLink to="/drivers" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-slate-700 hover:bg-sky-50 hover:text-sky-700">Drivers</RouterLink>
        <RouterLink to="/diesel-delivery" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-amber-700 hover:bg-amber-50">Diesel Delivery</RouterLink>
        <RouterLink to="/rentals" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-sky-700 hover:bg-sky-50">Bike &amp; Car Rental</RouterLink>
        <template v-if="auth.isAuthenticated">
          <RouterLink to="/dashboard?tab=rides" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-slate-700 hover:bg-sky-50">Publish a Ride</RouterLink>
          <RouterLink :to="auth.dashboardPath" @click="mobileMenuOpen = false" class="rounded-xl px-3 py-2 text-slate-700 hover:bg-sky-50">Dashboard</RouterLink>
          <button type="button" @click="mobileMenuOpen = false; handleLogout()" class="rounded-xl px-3 py-2 text-left text-rose-600 hover:bg-rose-50 cursor-pointer">Logout</button>
        </template>
      </div>
    </div>
  </header>
</template>
