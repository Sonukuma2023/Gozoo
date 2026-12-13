import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

import HomeView from '../views/HomeView.vue'
import LoginView from '../views/LoginView.vue'
import AuthCallbackView from '../views/AuthCallbackView.vue'
import RideDetailView from '../views/RideDetailView.vue'
import DriversView from '../views/DriversView.vue'
import DriverDetailView from '../views/DriverDetailView.vue'
import DashboardView from '../views/DashboardView.vue'
import AdminDashboardView from '../views/AdminDashboardView.vue'
import DieselDeliveryView from '../views/DieselDeliveryView.vue'
import DieselDistributorView from '../views/DieselDistributorView.vue'
import DieselDriverView from '../views/DieselDriverView.vue'
import RentalHomeView from '../views/rentals/RentalHomeView.vue'
import RentalVehicleDetailView from '../views/rentals/RentalVehicleDetailView.vue'
import RentalMyBookingsView from '../views/rentals/RentalMyBookingsView.vue'
import RentalOwnerDashboardView from '../views/rentals/RentalOwnerDashboardView.vue'
import TermsView from '../views/TermsView.vue'

const routes = [
  {
    path: '/',
    name: 'home',
    component: HomeView,
  },
  {
    path: '/login',
    name: 'login',
    component: LoginView,
    meta: { guestOnly: true },
  },
  {
    path: '/register',
    redirect: '/login',
  },
  {
    path: '/auth/callback',
    name: 'auth-callback',
    component: AuthCallbackView,
  },
  {
    path: '/rides/:id',
    name: 'ride-detail',
    component: RideDetailView,
  },
  {
    path: '/drivers',
    name: 'drivers',
    component: DriversView,
  },
  {
    path: '/drivers/:id',
    name: 'driver-detail',
    component: DriverDetailView,
  },
  {
    path: '/diesel-delivery',
    name: 'diesel-delivery',
    component: DieselDeliveryView,
  },
  {
    path: '/diesel-distributor',
    name: 'diesel-distributor',
    component: DieselDistributorView,
    meta: { requiresAuth: true },
  },
  {
    path: '/diesel-driver',
    name: 'diesel-driver',
    component: DieselDriverView,
    meta: { requiresAuth: true },
  },
  {
    path: '/rentals',
    name: 'rentals',
    component: RentalHomeView,
  },
  {
    path: '/rentals/bikes',
    name: 'rentals-bikes',
    component: RentalHomeView,
    meta: { vehicleType: 'bike' },
  },
  {
    path: '/rentals/cars',
    name: 'rentals-cars',
    component: RentalHomeView,
    meta: { vehicleType: 'car' },
  },
  {
    path: '/rentals/vehicles/:id',
    name: 'rental-vehicle-detail',
    component: RentalVehicleDetailView,
  },
  {
    path: '/rentals/my-bookings',
    name: 'rental-my-bookings',
    component: RentalMyBookingsView,
    meta: { requiresAuth: true },
  },
  {
    path: '/rentals/owner',
    name: 'rental-owner',
    component: RentalOwnerDashboardView,
    meta: { requiresAuth: true },
  },
  {
    path: '/terms',
    name: 'terms',
    component: TermsView,
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: DashboardView,
    meta: { requiresAuth: true },
  },
  {
    path: '/driver/dashboard',
    redirect: '/dashboard?tab=rides',
  },
  {
    path: '/passenger/dashboard',
    redirect: '/dashboard?tab=bookings',
  },
  {
    path: '/admin/dashboard',
    name: 'admin-dashboard',
    component: AdminDashboardView,
    meta: { requiresAuth: true, roles: ['admin'] },
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.token && !auth.initialized) {
    await auth.fetchUser()
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return auth.dashboardPath
  }

  if (to.meta.roles && !to.meta.roles.includes(auth.role)) {
    return auth.dashboardPath
  }

  return true
})

export default router
