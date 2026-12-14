<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import {
  AlertTriangle,
  Building2,
  Calendar,
  Car,
  Check,
  CheckCircle2,
  Clock,
  CreditCard,
  Eye,
  FileText,
  Fuel,
  LayoutDashboard,
  Mail,
  MapPin,
  Menu,
  Pencil,
  Phone,
  RefreshCw,
  Search,
  ShieldCheck,
  Trash2,
  Truck,
  UserCheck,
  Users,
  X,
} from 'lucide-vue-next'
import AdminPagination from '../components/AdminPagination.vue'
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
const adminTab = ref('users')
const sidebarOpen = ref(false)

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
const distributorFilter = ref('all')
const distributorSearch = ref('')
const selectedDistributor = ref(null)

const userRoleFilter = ref('all')
const userSearch = ref('')
const editingUser = ref(null)
const editUserForm = reactive({
  name: '',
  email: '',
  phone: '',
  role: 'passenger',
  is_active: true,
  password: '',
})
const usersSectionRef = ref(null)

const pages = reactive({
  users: 1,
  pendingBookings: 1,
  pendingRides: 1,
  scheduledRides: 1,
  recentRides: 1,
  recentPassenger: 1,
  distributors: 1,
  dieselOrders: 1,
  dieselPayments: 1,
  rentalOwners: 1,
  rentalVehicles: 1,
  rentalPayouts: 1,
})

function paginate(items, pageKey, perPage = 5) {
  const list = Array.isArray(items) ? items : []
  const totalPages = Math.max(1, Math.ceil(list.length / perPage))
  if (pages[pageKey] > totalPages) {
    pages[pageKey] = totalPages
  }
  const start = (pages[pageKey] - 1) * perPage
  return list.slice(start, start + perPage)
}

const filteredDistributors = computed(() => {
  const list = dieselAdmin.value?.distributors || []
  const q = distributorSearch.value.trim().toLowerCase()
  return list.filter((dist) => {
    const matchesStatus =
      distributorFilter.value === 'all' || dist.verification_status === distributorFilter.value
    if (!matchesStatus) return false
    if (!q) return true
    return [
      dist.company_name,
      dist.owner_name,
      dist.mobile_number,
      dist.email,
      dist.gst_number,
      dist.petroleum_licence_number,
      dist.service_areas,
    ]
      .filter(Boolean)
      .some((val) => String(val).toLowerCase().includes(q))
  })
})

function openDistributorModal(dist) {
  selectedDistributor.value = dist
}

function closeDistributorModal() {
  selectedDistributor.value = null
}

const filteredUsers = computed(() => {
  const list = dashboard.value?.users || []
  const q = userSearch.value.trim().toLowerCase()
  return list.filter((u) => {
    if (userRoleFilter.value === 'driver') {
      if (!(u.role === 'driver' || (u.rides_count || 0) > 0)) return false
    } else if (userRoleFilter.value !== 'all' && u.role !== userRoleFilter.value) {
      return false
    }
    if (!q) return true
    return [u.name, u.email, u.phone, u.role]
      .filter(Boolean)
      .some((val) => String(val).toLowerCase().includes(q))
  })
})

function openUsersSection(role = 'all') {
  userRoleFilter.value = role
  pages.users = 1
  if (adminTab.value !== 'all' && adminTab.value !== 'users') {
    adminTab.value = 'users'
  }
  setTimeout(() => {
    scrollToSection(usersSectionRef)
  }, 50)
}

function openEditUserModal(u) {
  editingUser.value = u
  editUserForm.name = u.name || ''
  editUserForm.email = u.email || ''
  editUserForm.phone = u.phone || ''
  editUserForm.role = u.role || 'passenger'
  editUserForm.is_active = u.is_active !== false
  editUserForm.password = ''
}

function closeEditUserModal() {
  editingUser.value = null
}

async function saveUser() {
  if (!editingUser.value) return
  processingId.value = `user-${editingUser.value.id}`
  error.value = ''
  successMessage.value = ''
  try {
    const payload = {
      name: editUserForm.name,
      email: editUserForm.email,
      phone: editUserForm.phone || null,
      role: editUserForm.role,
      is_active: editUserForm.is_active,
    }
    if (editUserForm.password.trim()) {
      payload.password = editUserForm.password.trim()
    }
    const { data } = await api.put(`/admin/users/${editingUser.value.id}`, payload)
    successMessage.value = data.message || 'User updated.'
    closeEditUserModal()
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to update user.'
  } finally {
    processingId.value = null
  }
}

async function deleteUser(u) {
  if (!window.confirm(`Delete user "${u.name}" (${u.email})? This action cannot be undone.`)) return
  processingId.value = `user-${u.id}`
  error.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.delete(`/admin/users/${u.id}`)
    successMessage.value = data.message || 'User deleted.'
    await loadAdminDashboard()
  } catch (err) {
    error.value = err.response?.data?.message || 'Unable to delete user.'
  } finally {
    processingId.value = null
  }
}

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
    if (selectedDistributor.value?.id === distributorId) {
      const updated = (dieselAdmin.value?.distributors || []).find((d) => d.id === distributorId)
      selectedDistributor.value = updated || null
    }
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
    if (selectedDistributor.value?.id === distributorId) {
      const updated = (dieselAdmin.value?.distributors || []).find((d) => d.id === distributorId)
      selectedDistributor.value = updated || null
    }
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

const sidebarNavItems = computed(() => [
  {
    id: 'all',
    label: 'Overview & All Modules',
    icon: LayoutDashboard,
    badge: null,
  },
  {
    id: 'users',
    label: 'User Management',
    icon: UserCheck,
    badge: dashboard.value?.stats?.total_users ?? null,
    badgeClass: 'bg-violet-500/20 text-violet-200',
  },
  {
    id: 'rides',
    label: 'Rides & Cancellations',
    icon: Car,
    badge:
      (dashboard.value?.stats?.pending_ride_cancellations || 0) +
      (dashboard.value?.stats?.pending_booking_cancellations || 0) || null,
    badgeClass: 'bg-amber-500/20 text-amber-200',
  },
  {
    id: 'diesel',
    label: 'Diesel Delivery',
    icon: Fuel,
    badge: dieselAdmin.value?.summary?.pending_distributors || null,
    badgeClass: 'bg-sky-500/20 text-sky-200',
  },
  {
    id: 'rentals',
    label: 'Rental Marketplace',
    icon: ShieldCheck,
    badge: rentalAdmin.value?.summary?.pending_approvals || null,
    badgeClass: 'bg-indigo-500/20 text-indigo-200',
  },
])

const activeTabLabel = computed(
  () => sidebarNavItems.value.find((t) => t.id === adminTab.value)?.label || 'Overview'
)

function selectAdminTab(tabId) {
  adminTab.value = tabId
  sidebarOpen.value = false
}

onMounted(loadAdminDashboard)
</script>

<template>
  <div class="min-h-screen bg-slate-100/80 lg:flex">
    <!-- Mobile Sidebar Backdrop -->
    <div
      v-if="sidebarOpen"
      class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs lg:hidden"
      @click="sidebarOpen = false"
    />

    <!-- Left Sidebar Navigation -->
    <aside
      class="fixed inset-y-0 left-0 z-50 w-64 shrink-0 bg-slate-950 text-slate-100 shadow-2xl transition-transform duration-200 lg:static lg:z-20 lg:translate-x-0"
      :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
    >
      <div class="flex h-full flex-col lg:sticky lg:top-16 lg:h-[calc(100vh-4rem)]">
      <div class="flex items-center justify-between border-b border-white/10 px-5 py-5">
        <div class="flex items-center gap-2.5">
          <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-sky-500 to-indigo-600 text-white shadow-md">
            <ShieldCheck class="h-5 w-5" />
          </div>
          <div>
            <p class="text-sm font-extrabold tracking-tight text-white">GOZOO Admin</p>
            <p class="text-[10px] font-semibold uppercase tracking-widest text-sky-400">Control Center</p>
          </div>
        </div>
        <button
          type="button"
          @click="sidebarOpen = false"
          class="rounded-lg p-1.5 text-slate-400 hover:bg-white/10 hover:text-white lg:hidden cursor-pointer"
        >
          <X class="h-4 w-4" />
        </button>
      </div>

      <nav class="flex-1 space-y-1.5 overflow-y-auto px-3.5 py-5">
        <p class="px-3 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
          Dashboard Modules
        </p>
        <button
          v-for="item in sidebarNavItems"
          :key="item.id"
          type="button"
          @click="selectAdminTab(item.id)"
          class="flex w-full items-center justify-between rounded-xl px-3.5 py-2.5 text-xs font-bold transition cursor-pointer"
          :class="
            adminTab === item.id
              ? 'bg-gradient-to-r from-sky-600 to-blue-600 text-white shadow-md shadow-sky-950/40'
              : 'text-slate-300 hover:bg-white/5 hover:text-white'
          "
        >
          <span class="flex items-center gap-2.5">
            <component :is="item.icon" class="h-4 w-4 shrink-0" />
            <span>{{ item.label }}</span>
          </span>
          <span
            v-if="item.badge"
            class="rounded-full px-2 py-0.5 text-[10px] font-extrabold"
            :class="adminTab === item.id ? 'bg-white/20 text-white' : item.badgeClass"
          >
            {{ item.badge }}
          </span>
        </button>
      </nav>

      <!-- Admin Profile Footer -->
      <div class="border-t border-white/10 p-4">
        <div class="flex items-center gap-3 rounded-2xl bg-white/5 p-3">
          <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-500/20 text-xs font-extrabold text-sky-300 uppercase">
            {{ (auth.user?.name || 'AD').slice(0, 2) }}
          </div>
          <div class="min-w-0 flex-1">
            <p class="truncate text-xs font-bold text-white">{{ auth.user?.name }}</p>
            <p class="truncate text-[11px] text-slate-400">{{ auth.user?.email }}</p>
          </div>
        </div>
      </div>
      </div>
    </aside>

    <!-- Main Workspace -->
    <div class="flex min-w-0 flex-1 flex-col">
      <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
        <!-- Workspace Header -->
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-xs">
          <div class="flex items-center gap-3">
            <button
              type="button"
              @click="sidebarOpen = true"
              class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-slate-50 p-2 text-slate-700 hover:bg-slate-100 lg:hidden cursor-pointer"
              aria-label="Open sidebar"
            >
              <Menu class="h-4 w-4" />
            </button>
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wider text-sky-600">GOZOO Platform Administration</p>
              <h1 class="text-lg font-extrabold text-slate-900 sm:text-xl">{{ activeTabLabel }}</h1>
            </div>
          </div>

          <div class="flex items-center gap-2.5">
            <span
              v-if="dashboard && (dashboard.stats.pending_ride_cancellations + dashboard.stats.pending_booking_cancellations) > 0"
              class="hidden rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-800 sm:inline-flex"
            >
              {{ dashboard.stats.pending_ride_cancellations + dashboard.stats.pending_booking_cancellations }} Pending Approvals
            </span>
            <button
              type="button"
              @click="loadAdminDashboard"
              :disabled="loading"
              class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-50 cursor-pointer"
            >
              <RefreshCw class="h-3.5 w-3.5" :class="loading ? 'animate-spin' : ''" />
              Refresh
            </button>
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

      <!-- Clickable Stat Cards (Overview) -->
      <div v-show="adminTab === 'all'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <button
          type="button"
          @click="openUsersSection('all')"
          class="rounded-2xl border border-violet-200 bg-violet-50/50 p-5 text-left shadow-xs transition hover:border-violet-400 hover:shadow-md cursor-pointer"
        >
          <div class="flex items-center justify-between text-violet-800">
            <span class="text-xs font-semibold uppercase">Total Users</span>
            <Users class="h-4 w-4 text-violet-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-slate-900">{{ dashboard.stats.total_users }}</p>
          <span class="text-[11px] font-bold text-violet-700">Manage users (Edit / Delete) →</span>
        </button>

        <div class="rounded-2xl border border-sky-200 bg-sky-50/50 p-5 shadow-xs transition hover:border-sky-400 hover:shadow-md">
          <div class="flex items-center justify-between text-sky-800">
            <span class="text-xs font-semibold uppercase">Drivers / Passengers</span>
            <Car class="h-4 w-4 text-sky-600" />
          </div>
          <p class="mt-2 text-2xl font-bold text-slate-900">
            {{ dashboard.stats.drivers }} <span class="text-sm font-medium text-slate-400">/</span> {{ dashboard.stats.passengers }}
          </p>
          <div class="mt-1 flex flex-wrap gap-2 text-[11px] font-bold">
            <button type="button" @click="openUsersSection('driver')" class="text-sky-700 hover:underline cursor-pointer">
              View Drivers →
            </button>
            <span class="text-slate-300">|</span>
            <button type="button" @click="openUsersSection('passenger')" class="text-indigo-700 hover:underline cursor-pointer">
              View Passengers →
            </button>
          </div>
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

      <!-- User Management Section (Total Users, Drivers & Passengers) -->
      <section
        ref="usersSectionRef"
        v-show="adminTab === 'all' || adminTab === 'users'"
        class="mt-6 rounded-3xl border border-violet-200 bg-white p-6 shadow-xs"
      >
        <!-- Quick User Summary Cards inside User Management -->
        <div class="mb-5 grid gap-3 sm:grid-cols-3">
          <button
            type="button"
            @click="userRoleFilter = 'all'; pages.users = 1"
            class="rounded-2xl border p-4 text-left transition cursor-pointer"
            :class="userRoleFilter === 'all' ? 'border-violet-400 bg-violet-50/80 shadow-xs' : 'border-slate-200 bg-slate-50/50 hover:border-violet-300'"
          >
            <div class="flex items-center justify-between text-violet-800">
              <span class="text-[11px] font-bold uppercase">Total Users</span>
              <Users class="h-4 w-4 text-violet-600" />
            </div>
            <p class="mt-1.5 text-2xl font-extrabold text-slate-900">{{ dashboard.stats.total_users }}</p>
          </button>

          <button
            type="button"
            @click="userRoleFilter = 'driver'; pages.users = 1"
            class="rounded-2xl border p-4 text-left transition cursor-pointer"
            :class="userRoleFilter === 'driver' ? 'border-sky-400 bg-sky-50/80 shadow-xs' : 'border-slate-200 bg-slate-50/50 hover:border-sky-300'"
          >
            <div class="flex items-center justify-between text-sky-800">
              <span class="text-[11px] font-bold uppercase">Drivers</span>
              <Car class="h-4 w-4 text-sky-600" />
            </div>
            <p class="mt-1.5 text-2xl font-extrabold text-slate-900">{{ dashboard.stats.drivers }}</p>
          </button>

          <button
            type="button"
            @click="userRoleFilter = 'passenger'; pages.users = 1"
            class="rounded-2xl border p-4 text-left transition cursor-pointer"
            :class="userRoleFilter === 'passenger' ? 'border-indigo-400 bg-indigo-50/80 shadow-xs' : 'border-slate-200 bg-slate-50/50 hover:border-indigo-300'"
          >
            <div class="flex items-center justify-between text-indigo-800">
              <span class="text-[11px] font-bold uppercase">Passengers</span>
              <UserCheck class="h-4 w-4 text-indigo-600" />
            </div>
            <p class="mt-1.5 text-2xl font-extrabold text-slate-900">{{ dashboard.stats.passengers }}</p>
          </button>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
          <div class="flex items-center gap-2.5">
            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-violet-600 text-white">
              <UserCheck class="h-5 w-5" />
            </div>
            <div>
              <h2 class="text-lg font-extrabold text-slate-900">
                User Management ({{ filteredUsers.length }})
              </h2>
              <p class="text-xs text-slate-500">
                View, filter, edit roles &amp; account status, or delete registered drivers, passengers, and admins.
              </p>
            </div>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <div class="relative">
              <Search class="pointer-events-none absolute left-2.5 top-2 h-3.5 w-3.5 text-slate-400" />
              <input
                v-model="userSearch"
                @input="pages.users = 1"
                type="text"
                placeholder="Search name, email, phone..."
                class="rounded-xl border border-slate-300 bg-white pl-8 pr-3 py-1.5 text-xs outline-none focus:border-violet-500"
              />
            </div>
            <div class="flex rounded-xl border border-slate-200 bg-slate-50 p-0.5 text-[11px] font-bold">
              <button
                v-for="roleOpt in [
                  { id: 'all', label: 'All' },
                  { id: 'driver', label: 'Drivers' },
                  { id: 'passenger', label: 'Passengers' },
                  { id: 'admin', label: 'Admins' },
                ]"
                :key="roleOpt.id"
                type="button"
                @click="userRoleFilter = roleOpt.id; pages.users = 1"
                class="rounded-lg px-2.5 py-1 transition cursor-pointer"
                :class="userRoleFilter === roleOpt.id ? 'bg-violet-600 text-white' : 'text-slate-600 hover:bg-white'"
              >
                {{ roleOpt.label }}
              </button>
            </div>
          </div>
        </div>

        <div v-if="!filteredUsers.length" class="mt-4 rounded-xl border border-dashed border-slate-200 p-6 text-center text-xs text-slate-500">
          No users match the selected filter.
        </div>

        <div v-else class="mt-4 overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-xs">
            <thead>
              <tr class="bg-slate-50 text-left text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                <th class="px-4 py-3">User</th>
                <th class="px-4 py-3">Phone</th>
                <th class="px-4 py-3">Role</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Activity</th>
                <th class="px-4 py-3 text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
              <tr v-for="u in paginate(filteredUsers, 'users', 8)" :key="u.id" class="hover:bg-slate-50/80 transition">
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2.5">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-violet-100 text-xs font-extrabold text-violet-700 uppercase">
                      {{ (u.name || '?').slice(0, 2) }}
                    </div>
                    <div>
                      <p class="font-bold text-slate-900">{{ u.name }}</p>
                      <p class="text-[11px] text-slate-500">{{ u.email }}</p>
                    </div>
                  </div>
                </td>
                <td class="px-4 py-3 text-slate-600">{{ u.phone || '—' }}</td>
                <td class="px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase"
                    :class="
                      u.role === 'admin'
                        ? 'bg-violet-100 text-violet-800'
                        : u.role === 'driver'
                        ? 'bg-sky-100 text-sky-800'
                        : 'bg-slate-100 text-slate-700'
                    "
                  >
                    {{ u.role }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <span
                    class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase"
                    :class="u.is_active !== false ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                  >
                    {{ u.is_active !== false ? 'Active' : 'Inactive' }}
                  </span>
                </td>
                <td class="px-4 py-3 text-slate-600">
                  {{ u.rides_count || 0 }} rides • {{ u.bookings_count || 0 }} bookings
                </td>
                <td class="px-4 py-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      type="button"
                      @click="openEditUserModal(u)"
                      class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
                    >
                      <Pencil class="h-3 w-3" /> Edit
                    </button>
                    <button
                      type="button"
                      :disabled="u.id === auth.user?.id || processingId === `user-${u.id}`"
                      @click="deleteUser(u)"
                      class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 font-bold text-rose-700 hover:bg-rose-100 disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed"
                    >
                      <Trash2 class="h-3 w-3" /> Delete
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <AdminPagination
          :current-page="pages.users"
          :total-items="filteredUsers.length"
          :per-page="8"
          @update:current-page="pages.users = $event"
        />
      </section>

      <!-- Rides & Cancellations Modules -->
      <div v-show="adminTab === 'all' || adminTab === 'rides'" class="space-y-8">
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
            v-for="booking in paginate(dashboard.pending_booking_cancellations, 'pendingBookings')"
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
        <AdminPagination
          :current-page="pages.pendingBookings"
          :total-items="(dashboard.pending_booking_cancellations || []).length"
          @update:current-page="pages.pendingBookings = $event"
        />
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
            v-for="ride in paginate(dashboard.pending_ride_cancellations, 'pendingRides')"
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
        <AdminPagination
          :current-page="pages.pendingRides"
          :total-items="(dashboard.pending_ride_cancellations || []).length"
          @update:current-page="pages.pendingRides = $event"
        />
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
            v-for="ride in paginate(dashboard.scheduled_rides, 'scheduledRides')"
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
        <AdminPagination
          :current-page="pages.scheduledRides"
          :total-items="(dashboard.scheduled_rides || []).length"
          @update:current-page="pages.scheduledRides = $event"
        />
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
              v-for="ride in paginate(dashboard.recent_ride_cancellations, 'recentRides')"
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
          <AdminPagination
            :current-page="pages.recentRides"
            :total-items="(dashboard.recent_ride_cancellations || []).length"
            @update:current-page="pages.recentRides = $event"
          />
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
              v-for="booking in paginate(dashboard.recent_passenger_cancellations, 'recentPassenger')"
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
          <AdminPagination
            :current-page="pages.recentPassenger"
            :total-items="(dashboard.recent_passenger_cancellations || []).length"
            @update:current-page="pages.recentPassenger = $event"
          />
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
        <div class="rounded-2xl border border-slate-200 bg-slate-50/50 p-4 sm:p-5">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h3 class="text-sm font-extrabold text-slate-900">
                Distributor Registrations &amp; Licence Verification ({{ filteredDistributors.length }})
              </h3>
              <p class="text-[11px] text-slate-500">Click any distributor row to view complete KYC, licences, bank details, fleet &amp; verification actions.</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <div class="relative">
                <Search class="pointer-events-none absolute left-2.5 top-2 h-3.5 w-3.5 text-slate-400" />
                <input
                  v-model="distributorSearch"
                  @input="pages.distributors = 1"
                  type="text"
                  placeholder="Search company, GST, licence..."
                  class="rounded-xl border border-slate-300 bg-white pl-8 pr-3 py-1.5 text-xs outline-none focus:border-sky-500"
                />
              </div>
              <div class="flex rounded-xl border border-slate-200 bg-white p-0.5 text-[11px] font-bold">
                <button
                  v-for="st in ['all', 'pending', 'approved', 'rejected']"
                  :key="st"
                  type="button"
                  @click="distributorFilter = st; pages.distributors = 1"
                  class="rounded-lg px-2.5 py-1 capitalize transition cursor-pointer"
                  :class="distributorFilter === st ? 'bg-sky-600 text-white' : 'text-slate-600 hover:bg-slate-100'"
                >
                  {{ st }}
                </button>
              </div>
            </div>
          </div>

          <div v-if="!filteredDistributors.length" class="mt-3 rounded-xl border border-dashed border-slate-200 bg-white p-5 text-center text-xs text-slate-400">
            No distributors match the selected filter.
          </div>
          <div v-else class="mt-3 space-y-2.5">
            <div
              v-for="dist in paginate(filteredDistributors, 'distributors')"
              :key="dist.id"
              @click="openDistributorModal(dist)"
              class="group rounded-2xl border border-slate-200 bg-white p-4 text-xs shadow-2xs transition hover:border-sky-400 hover:shadow-sm cursor-pointer"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="font-extrabold text-slate-900 group-hover:text-sky-700">{{ dist.company_name }}</span>
                  <span class="ml-2 text-slate-600">Owner: {{ dist.owner_name }} ({{ dist.mobile_number }})</span>
                </div>
                <div class="flex items-center gap-2">
                  <span class="inline-flex items-center gap-1 rounded-lg bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700">
                    <Eye class="h-3 w-3" /> View Details
                  </span>
                  <span
                    class="rounded-full px-2.5 py-0.5 font-bold uppercase"
                    :class="dist.verification_status === 'approved' ? 'bg-emerald-100 text-emerald-700' : dist.verification_status === 'rejected' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800'"
                  >
                    {{ dist.verification_status }}
                  </span>
                </div>
              </div>
              <p class="mt-1 text-slate-600">
                GST: <strong>{{ dist.gst_number }}</strong> • Licence: <strong>{{ dist.petroleum_licence_number }}</strong> • Stock: {{ Number(dist.available_stock_liters).toLocaleString() }} Ltr • {{ dist.business_address }}
              </p>
              <div class="mt-2.5 flex flex-wrap items-center gap-2" @click.stop>
                <input v-model="distributorNotes[dist.id]" placeholder="Admin verification note (optional)" class="rounded-lg border border-slate-300 bg-slate-50 px-2.5 py-1" />
                <button v-if="dist.verification_status !== 'approved'" type="button" @click="verifyDistributor(dist.id, 'approved')" class="rounded-lg bg-emerald-600 px-3 py-1 font-bold text-white hover:bg-emerald-700 cursor-pointer">
                  Approve Distributor
                </button>
                <button v-if="dist.verification_status !== 'rejected'" type="button" @click="verifyDistributor(dist.id, 'rejected')" class="rounded-lg bg-rose-600 px-3 py-1 font-bold text-white hover:bg-rose-700 cursor-pointer">
                  Reject
                </button>
              </div>
            </div>
          </div>

          <AdminPagination
            :current-page="pages.distributors"
            :total-items="filteredDistributors.length"
            @update:current-page="pages.distributors = $event"
          />
        </div>

        <!-- Diesel Orders & Payments -->
        <div class="grid gap-6 lg:grid-cols-2">
          <div>
            <h3 class="text-sm font-extrabold text-slate-900">All Diesel Orders &amp; Active Tracking ({{ dieselAdmin.orders.length }})</h3>
            <div v-if="!dieselAdmin.orders.length" class="mt-2 text-xs text-slate-400">No diesel orders yet.</div>
            <div v-else class="mt-2 space-y-2.5">
              <div v-for="o in paginate(dieselAdmin.orders, 'dieselOrders')" :key="o.id" class="rounded-xl border border-slate-200 p-3 text-xs">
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
            <AdminPagination
              :current-page="pages.dieselOrders"
              :total-items="dieselAdmin.orders.length"
              @update:current-page="pages.dieselOrders = $event"
            />
          </div>

          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Diesel Payments ({{ dieselAdmin.payments.length }})</h3>
            <div v-if="!dieselAdmin.payments.length" class="mt-2 text-xs text-slate-400">No diesel payments yet.</div>
            <div v-else class="mt-2 space-y-2.5">
              <div v-for="p in paginate(dieselAdmin.payments, 'dieselPayments')" :key="p.id" class="rounded-xl border border-slate-200 p-3 text-xs">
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
            <AdminPagination
              :current-page="pages.dieselPayments"
              :total-items="dieselAdmin.payments.length"
              @update:current-page="pages.dieselPayments = $event"
            />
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
            <h3 class="text-sm font-extrabold text-slate-900">Owner KYC Verification ({{ rentalAdmin.owners.length }})</h3>
            <div v-if="!rentalAdmin.owners.length" class="mt-2 text-slate-400">No rental owners yet.</div>
            <div v-else class="mt-2 space-y-2">
              <div v-for="ow in paginate(rentalAdmin.owners, 'rentalOwners')" :key="ow.id" class="rounded-xl border border-slate-200 p-3">
                <div class="flex justify-between font-bold"><span>{{ ow.full_name }} ({{ ow.city }})</span><span class="uppercase">{{ ow.kyc_status }}</span></div>
                <div class="mt-2 flex gap-2">
                  <button v-if="ow.kyc_status !== 'verified'" type="button" @click="verifyRentalOwner(ow.id, 'verified')" class="rounded bg-emerald-600 px-2.5 py-1 font-bold text-white cursor-pointer">Verify KYC</button>
                  <button v-if="ow.kyc_status !== 'rejected'" type="button" @click="verifyRentalOwner(ow.id, 'rejected')" class="rounded bg-rose-600 px-2.5 py-1 font-bold text-white cursor-pointer">Reject</button>
                </div>
              </div>
            </div>
            <AdminPagination
              :current-page="pages.rentalOwners"
              :total-items="rentalAdmin.owners.length"
              @update:current-page="pages.rentalOwners = $event"
            />
          </div>

          <div>
            <h3 class="text-sm font-extrabold text-slate-900">Vehicle Approvals ({{ rentalAdmin.vehicles.length }})</h3>
            <div v-if="!rentalAdmin.vehicles.length" class="mt-2 text-slate-400">No rental vehicles yet.</div>
            <div v-else class="mt-2 space-y-2">
              <div v-for="rv in paginate(rentalAdmin.vehicles, 'rentalVehicles')" :key="rv.id" class="rounded-xl border border-slate-200 p-3">
                <div class="flex justify-between font-bold"><span>{{ rv.brand }} {{ rv.model }} ({{ rv.registration_number }})</span><span class="uppercase">{{ rv.approval_status }}</span></div>
                <div class="mt-2 flex gap-2">
                  <button v-if="rv.approval_status !== 'approved'" type="button" @click="moderateRentalVehicle(rv.id, true)" class="rounded bg-emerald-600 px-2.5 py-1 font-bold text-white cursor-pointer">Approve</button>
                  <button v-if="rv.approval_status !== 'rejected'" type="button" @click="moderateRentalVehicle(rv.id, false)" class="rounded bg-rose-600 px-2.5 py-1 font-bold text-white cursor-pointer">Reject</button>
                </div>
              </div>
            </div>
            <AdminPagination
              :current-page="pages.rentalVehicles"
              :total-items="rentalAdmin.vehicles.length"
              @update:current-page="pages.rentalVehicles = $event"
            />
          </div>
        </div>

        <div v-if="rentalAdmin.payouts.length" class="text-xs">
          <h3 class="text-sm font-extrabold text-slate-900">Owner Payout Requests ({{ rentalAdmin.payouts.length }})</h3>
          <div class="mt-2 space-y-2">
            <div v-for="po in paginate(rentalAdmin.payouts, 'rentalPayouts')" :key="po.id" class="flex items-center justify-between rounded-xl border border-slate-200 p-3">
              <span>{{ po.owner?.full_name }} • ₹{{ po.amount }} ({{ po.status }})</span>
              <button v-if="po.status === 'requested'" type="button" @click="processRentalPayout(po.id, 'paid')" class="rounded bg-sky-600 px-3 py-1 font-bold text-white cursor-pointer">Mark Paid</button>
            </div>
          </div>
          <AdminPagination
            :current-page="pages.rentalPayouts"
            :total-items="rentalAdmin.payouts.length"
            @update:current-page="pages.rentalPayouts = $event"
          />
        </div>
      </section>
    </template>

    <!-- Distributor Full Details Popup Modal -->
    <div
      v-if="selectedDistributor"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
      @click.self="closeDistributorModal"
    >
      <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-3xl border border-slate-200 bg-white shadow-2xl">
        <div class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-slate-100 bg-gradient-to-r from-slate-900 via-sky-900 to-blue-800 px-6 py-5 text-white">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <Building2 class="h-5 w-5 text-sky-300" />
              <h3 class="text-lg font-extrabold">{{ selectedDistributor.company_name }}</h3>
              <span
                class="rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase"
                :class="
                  selectedDistributor.verification_status === 'approved'
                    ? 'bg-emerald-500/20 text-emerald-200 border border-emerald-400/40'
                    : selectedDistributor.verification_status === 'rejected'
                    ? 'bg-rose-500/20 text-rose-200 border border-rose-400/40'
                    : 'bg-amber-500/20 text-amber-200 border border-amber-400/40'
                "
              >
                {{ selectedDistributor.verification_status }}
              </span>
            </div>
            <p class="mt-1 text-xs text-sky-100">
              Owner: <strong>{{ selectedDistributor.owner_name }}</strong>
              <span v-if="selectedDistributor.user"> • Registered User: {{ selectedDistributor.user.name }} ({{ selectedDistributor.user.email }})</span>
            </p>
          </div>
          <button
            type="button"
            @click="closeDistributorModal"
            class="rounded-xl bg-white/10 p-2 text-white hover:bg-white/20 cursor-pointer"
            aria-label="Close modal"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <div class="space-y-5 p-6 text-xs">
          <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-2">
              <p class="font-extrabold uppercase tracking-wide text-slate-500 text-[10px]">Contact &amp; Location</p>
              <p class="flex items-center gap-2 text-slate-800"><Phone class="h-3.5 w-3.5 text-sky-600" /> {{ selectedDistributor.mobile_number }}</p>
              <p class="flex items-center gap-2 text-slate-800"><Mail class="h-3.5 w-3.5 text-sky-600" /> {{ selectedDistributor.email }}</p>
              <p class="flex items-start gap-2 text-slate-700"><MapPin class="h-3.5 w-3.5 shrink-0 text-sky-600 mt-0.5" /> {{ selectedDistributor.business_address }}</p>
              <p class="text-slate-600"><strong>Service Areas:</strong> {{ selectedDistributor.service_areas }}</p>
              <p v-if="selectedDistributor.authorized_supply_details" class="text-slate-600">
                <strong>Authorized Supply:</strong> {{ selectedDistributor.authorized_supply_details }}
              </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-2">
              <p class="font-extrabold uppercase tracking-wide text-slate-500 text-[10px]">Licences &amp; Compliance</p>
              <p class="text-slate-800"><strong>GST Number:</strong> {{ selectedDistributor.gst_number }}</p>
              <p class="text-slate-800"><strong>Petroleum Licence:</strong> {{ selectedDistributor.petroleum_licence_number }}</p>
              <p v-if="selectedDistributor.petroleum_licence_details" class="text-slate-600">
                <strong>Licence Details:</strong> {{ selectedDistributor.petroleum_licence_details }}
              </p>
              <p v-if="selectedDistributor.driving_license" class="text-slate-600">
                <strong>Driving Licence:</strong> {{ selectedDistributor.driving_license }}
              </p>
              <div v-if="selectedDistributor.documents?.length" class="pt-1 space-y-1">
                <p class="font-bold text-slate-700 flex items-center gap-1"><FileText class="h-3.5 w-3.5 text-sky-600" /> Submitted Documents</p>
                <div v-for="doc in selectedDistributor.documents" :key="doc.id" class="flex items-center justify-between rounded-lg bg-white px-2.5 py-1.5 border border-slate-200">
                  <span class="capitalize font-semibold text-slate-700">{{ doc.document_type.replace(/_/g, ' ') }} ({{ doc.document_number || '—' }})</span>
                  <span class="uppercase font-bold text-[10px] text-sky-700">{{ doc.verification_status }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-sky-200 bg-sky-50/60 p-4 space-y-2">
              <p class="font-extrabold uppercase tracking-wide text-sky-800 text-[10px] flex items-center gap-1.5">
                <Fuel class="h-3.5 w-3.5" /> Tank Capacity &amp; Pricing
              </p>
              <div class="grid grid-cols-2 gap-2">
                <div class="rounded-xl bg-white p-2.5 border border-sky-100">
                  <p class="text-[10px] text-slate-500">Tank Capacity</p>
                  <p class="font-extrabold text-slate-900">{{ Number(selectedDistributor.tank_capacity_liters || 0).toLocaleString() }} Ltr</p>
                </div>
                <div class="rounded-xl bg-white p-2.5 border border-sky-100">
                  <p class="text-[10px] text-slate-500">Available Stock</p>
                  <p class="font-extrabold text-slate-900">{{ Number(selectedDistributor.available_stock_liters || 0).toLocaleString() }} Ltr</p>
                </div>
                <div class="rounded-xl bg-white p-2.5 border border-sky-100">
                  <p class="text-[10px] text-slate-500">Standard Price</p>
                  <p class="font-extrabold text-sky-700">₹{{ selectedDistributor.per_liter_price }}/Ltr</p>
                </div>
                <div class="rounded-xl bg-white p-2.5 border border-sky-100">
                  <p class="text-[10px] text-slate-500">Bulk Price</p>
                  <p class="font-extrabold text-sky-700">₹{{ selectedDistributor.bulk_per_liter_price }}/Ltr</p>
                </div>
              </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-1.5">
              <p class="font-extrabold uppercase tracking-wide text-slate-500 text-[10px] flex items-center gap-1.5">
                <CreditCard class="h-3.5 w-3.5 text-sky-600" /> Bank &amp; Settlement Details
              </p>
              <p class="text-slate-800"><strong>Account Holder:</strong> {{ selectedDistributor.bank_account_holder || '—' }}</p>
              <p class="text-slate-800"><strong>Bank Name:</strong> {{ selectedDistributor.bank_name || '—' }}</p>
              <p class="text-slate-800"><strong>Account Number:</strong> {{ selectedDistributor.bank_account_number || '—' }}</p>
              <p class="text-slate-800"><strong>IFSC Code:</strong> {{ selectedDistributor.bank_ifsc || '—' }}</p>
              <p v-if="selectedDistributor.upi_id" class="text-slate-800"><strong>UPI ID:</strong> {{ selectedDistributor.upi_id }}</p>
            </div>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-4">
              <p class="font-extrabold text-slate-900 flex items-center gap-1.5 mb-2">
                <Truck class="h-3.5 w-3.5 text-sky-600" /> Tanker Vehicles ({{ selectedDistributor.vehicles?.length || 0 }})
              </p>
              <p v-if="!selectedDistributor.vehicles?.length" class="text-slate-400">No tanker vehicles registered yet.</p>
              <div v-else class="space-y-1.5">
                <div v-for="v in selectedDistributor.vehicles" :key="v.id" class="rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                  <span class="font-bold text-slate-900">{{ v.registration_number }}</span>
                  <span class="text-slate-600"> • {{ v.vehicle_type }} ({{ Number(v.tanker_capacity_liters).toLocaleString() }} Ltr)</span>
                </div>
              </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-4">
              <p class="font-extrabold text-slate-900 flex items-center gap-1.5 mb-2">
                <Users class="h-3.5 w-3.5 text-sky-600" /> Drivers ({{ selectedDistributor.drivers?.length || 0 }})
              </p>
              <p v-if="!selectedDistributor.drivers?.length" class="text-slate-400">No drivers registered yet.</p>
              <div v-else class="space-y-1.5">
                <div v-for="d in selectedDistributor.drivers" :key="d.id" class="rounded-lg bg-slate-50 px-3 py-2 border border-slate-100">
                  <span class="font-bold text-slate-900">{{ d.name }}</span>
                  <span class="text-slate-600"> • {{ d.mobile_number }} • DL: {{ d.license_number }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
            <p v-if="selectedDistributor.admin_verification_note" class="text-slate-700">
              <strong>Previous Admin Note:</strong> {{ selectedDistributor.admin_verification_note }}
            </p>
            <div class="flex flex-wrap items-center gap-2">
              <input
                v-model="distributorNotes[selectedDistributor.id]"
                placeholder="Enter verification note (optional)..."
                class="flex-1 min-w-[200px] rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs outline-none focus:border-sky-500"
              />
              <button
                v-if="selectedDistributor.verification_status !== 'approved'"
                type="button"
                @click="verifyDistributor(selectedDistributor.id, 'approved')"
                class="inline-flex items-center gap-1 rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white hover:bg-emerald-700 cursor-pointer"
              >
                <Check class="h-3.5 w-3.5" /> Approve Distributor
              </button>
              <button
                v-if="selectedDistributor.verification_status !== 'rejected'"
                type="button"
                @click="verifyDistributor(selectedDistributor.id, 'rejected')"
                class="inline-flex items-center gap-1 rounded-xl bg-rose-600 px-4 py-2 font-bold text-white hover:bg-rose-700 cursor-pointer"
              >
                <X class="h-3.5 w-3.5" /> Reject
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
    <!-- Edit User Popup Modal -->
    <div
      v-if="editingUser"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
      @click.self="closeEditUserModal"
    >
      <div class="w-full max-w-lg overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-center justify-between border-b border-slate-100 bg-gradient-to-r from-slate-900 via-violet-900 to-indigo-800 px-6 py-4 text-white">
          <div>
            <h3 class="text-base font-extrabold">Edit User Account</h3>
            <p class="text-xs text-violet-200">{{ editingUser.email }}</p>
          </div>
          <button
            type="button"
            @click="closeEditUserModal"
            class="rounded-xl bg-white/10 p-2 text-white hover:bg-white/20 cursor-pointer"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <form @submit.prevent="saveUser" class="space-y-4 p-6 text-xs">
          <div>
            <label class="font-bold text-slate-700">Full Name</label>
            <input v-model="editUserForm.name" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-500" />
          </div>
          <div>
            <label class="font-bold text-slate-700">Email Address</label>
            <input v-model="editUserForm.email" type="email" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-500" />
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <div>
              <label class="font-bold text-slate-700">Phone Number</label>
              <input v-model="editUserForm.phone" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-500" />
            </div>
            <div>
              <label class="font-bold text-slate-700">Role</label>
              <select v-model="editUserForm.role" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-violet-500">
                <option value="passenger">Passenger</option>
                <option value="driver">Driver</option>
                <option value="admin">Admin</option>
              </select>
            </div>
          </div>
          <div>
            <label class="font-bold text-slate-700">New Password (Optional)</label>
            <input v-model="editUserForm.password" type="password" minlength="6" placeholder="Leave blank to keep current password" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-violet-500" />
          </div>
          <label class="flex items-center gap-2 font-semibold text-slate-700">
            <input v-model="editUserForm.is_active" type="checkbox" class="rounded border-slate-300" />
            Account Active (allow login)
          </label>

          <div class="flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
            <button type="button" @click="closeEditUserModal" class="rounded-xl border border-slate-300 bg-white px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="processingId === `user-${editingUser.id}`" class="rounded-xl bg-violet-600 px-5 py-2 font-bold text-white hover:bg-violet-700 disabled:opacity-60 cursor-pointer">
              Save Changes
            </button>
          </div>
        </form>
      </div>
    </div>
      </main>
    </div>
  </div>
</template>
