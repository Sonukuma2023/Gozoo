<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import {
  AlertCircle,
  Bell,
  Calendar,
  Car,
  Check,
  CheckCircle2,
  ClipboardList,
  MapPin,
  MessageSquare,
  Pencil,
  PlusCircle,
  Search,
  Ticket,
  Trash2,
  UserCheck,
  UserCircle,
  UserPlus,
  X,
} from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useNotificationsStore } from '../stores/notifications'
import BookingChat from '../components/BookingChat.vue'
import LocationAutocomplete from '../components/LocationAutocomplete.vue'
import VehicleIcon from '../components/VehicleIcon.vue'
import VehicleManager from '../components/VehicleManager.vue'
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
import { calculateArrivalTime, fetchRouteEstimate } from '../utils/googleMaps'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const notificationsStore = useNotificationsStore()

const VALID_TABS = ['cars', 'rides', 'bookings', 'profile']
const activeTab = ref(
  VALID_TABS.includes(route.query.tab) ? route.query.tab : 'cars'
)

watch(
  () => route.query.tab,
  (tab) => {
    if (VALID_TABS.includes(tab)) {
      activeTab.value = tab
    }
  }
)

function setTab(tab) {
  activeTab.value = tab
  router.replace({ query: { ...route.query, tab } })
}

const dashboard = ref(null)
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')
const submitting = ref(false)
const openDriverChatId = ref(null)
const openPassengerChatId = ref(null)
const confirmingPassengerCancelId = ref(null)
const passengerCancelReason = ref(PASSENGER_CANCEL_REASONS[0])
const passengerCancelNote = ref('')
const confirmingRideCancelId = ref(null)
const driverCancelReason = ref(DRIVER_CANCEL_REASONS[0])
const driverCancelNote = ref('')
const confirmingDriverBookingCancelId = ref(null)
const driverPassengerCancelReason = ref(DRIVER_PASSENGER_CANCEL_REASONS[0])
const driverPassengerCancelNote = ref('')
const editingRideId = ref(null)
const rideFormRef = ref(null)
const tabsSectionRef = ref(null)
const publishedRidesSectionRef = ref(null)
const incomingRequestsSectionRef = ref(null)
const bookingsSectionRef = ref(null)

async function jumpToSection(tab, target = null) {
  setTab(tab)
  await nextTick()
  const el =
    target === 'published'
      ? publishedRidesSectionRef.value
      : target === 'requests'
        ? incomingRequestsSectionRef.value
        : target === 'bookings'
          ? bookingsSectionRef.value
          : tabsSectionRef.value
  el?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const showDriverForm = ref(false)
const editingDriverId = ref(null)
const driverForm = reactive({
  name: '',
  phone: '',
  license_number: '',
  is_active: true,
})

function handleVehicleFeedback({ success, error }) {
  successMessage.value = success || ''
  errorMessage.value = error || ''
}

const today = new Date().toISOString().split('T')[0]
const pickupInput = ref('')
const selectedOriginPlace = ref(null)
const selectedDestinationPlace = ref(null)
const rideForm = reactive({
  vehicle_id: '',
  ride_driver_id: '',
  origin_city: '',
  destination_city: '',
  origin_address: null,
  destination_address: null,
  origin_place_id: null,
  destination_place_id: null,
  origin_lat: null,
  origin_lng: null,
  destination_lat: null,
  destination_lng: null,
  pickup_points: [],
  dropoff_point: '',
  journey_date: today,
  departure_time: '09:00',
  arrival_time: '',
  duration_label: '',
  distance_km: null,
  available_seats: 3,
  price_per_seat: 450,
  pricing_mode: 'per_seat',
  price_per_km: 5,
  instructions: '',
  stops: [],
})
const pendingStopPlace = ref(null)
const routeEstimate = ref(null)
const estimatingRoute = ref(false)
const arrivalManuallyEdited = ref(false)

function addPickupPoint() {
  const raw = pickupInput.value.trim()
  if (!raw) return
  if (pendingStopPlace.value && !raw.includes(',')) {
    const clean = pendingStopPlace.value.city || pendingStopPlace.value.name || raw
    if (!rideForm.pickup_points.some((p) => p.toLowerCase() === clean.toLowerCase())) {
      rideForm.pickup_points.push(clean)
      rideForm.stops.push({
        name: clean,
        address: pendingStopPlace.value.formattedAddress || clean,
        place_id: pendingStopPlace.value.placeId || null,
        latitude: pendingStopPlace.value.lat ?? null,
        longitude: pendingStopPlace.value.lng ?? null,
      })
    }
    pendingStopPlace.value = null
    pickupInput.value = ''
    return
  }
  for (const piece of raw.split(',')) {
    const clean = piece.trim()
    if (
      clean &&
      !rideForm.pickup_points.some((p) => p.toLowerCase() === clean.toLowerCase())
    ) {
      rideForm.pickup_points.push(clean)
      rideForm.stops.push({ name: clean })
    }
  }
  pendingStopPlace.value = null
  pickupInput.value = ''
}

function moveStop(index, dir) {
  const target = index + dir
  if (target < 0 || target >= rideForm.pickup_points.length) return
  const pts = [...rideForm.pickup_points]
  ;[pts[index], pts[target]] = [pts[target], pts[index]]
  rideForm.pickup_points = pts

  const st = [...rideForm.stops]
  if (st.length === pts.length) {
    ;[st[index], st[target]] = [st[target], st[index]]
    rideForm.stops = st
  }
}

function removePickupPoint(index) {
  rideForm.pickup_points.splice(index, 1)
  if (rideForm.stops[index]) {
    rideForm.stops.splice(index, 1)
  }
}

const profileForm = reactive({
  name: '',
  phone: '',
  bio: '',
  license_number: '',
})

const hasCars = computed(() => (dashboard.value?.vehicles?.length || 0) > 0)
const rideDrivers = computed(() => dashboard.value?.ride_drivers || [])
const activeSavedDriver = computed(() => rideDrivers.value.find((d) => d.is_active) || null)
const currentDrivingLabel = computed(
  () => activeSavedDriver.value?.name || auth.user?.name || 'You'
)
const selectedRideVehicle = computed(() => {
  const list = dashboard.value?.vehicles || []
  return list.find((v) => String(v.id) === String(rideForm.vehicle_id)) || list[0] || null
})
const isSelectedVehicleCargo = computed(() =>
  Boolean(selectedRideVehicle.value && isCargoVehicleType(selectedRideVehicle.value.vehicle_type))
)
const maxSeatsForSelectedVehicle = computed(() => {
  const v = selectedRideVehicle.value
  if (!v) return 4
  if (isCargoVehicleType(v.vehicle_type)) {
    return Math.max(1, Number(v.seats || 2))
  }
  return Math.max(1, Number(v.available_passenger_seats || v.seats || 4))
})

watch(
  () => rideForm.vehicle_id,
  () => {
    if (!editingRideId.value && selectedRideVehicle.value) {
      rideForm.available_seats = Math.min(
        Number(rideForm.available_seats || 1),
        maxSeatsForSelectedVehicle.value
      )
    }
  }
)

async function recalculateRouteEstimate({ forceArrival = false } = {}) {
  if (
    rideForm.origin_lat == null ||
    rideForm.origin_lng == null ||
    rideForm.destination_lat == null ||
    rideForm.destination_lng == null
  ) {
    routeEstimate.value = null
    rideForm.distance_km = null
    rideForm.duration_label = ''
    if (!editingRideId.value && !arrivalManuallyEdited.value) {
      rideForm.arrival_time = ''
    }
    return
  }

  estimatingRoute.value = true
  try {
    const estimate = await fetchRouteEstimate({
      originLat: rideForm.origin_lat,
      originLng: rideForm.origin_lng,
      destLat: rideForm.destination_lat,
      destLng: rideForm.destination_lng,
      originPlaceId: rideForm.origin_place_id,
      destPlaceId: rideForm.destination_place_id,
      vehicleType: selectedRideVehicle.value?.vehicle_type || 'car',
    })

    if (!estimate) return

    const calc = calculateArrivalTime(rideForm.departure_time, estimate.durationMinutes)
    routeEstimate.value = {
      ...estimate,
      dayOffset: calc.dayOffset,
    }
    rideForm.distance_km = estimate.distanceKm
    rideForm.duration_label = estimate.durationLabel

    if (forceArrival || !arrivalManuallyEdited.value) {
      rideForm.arrival_time = calc.arrivalTime
      if (forceArrival) {
        arrivalManuallyEdited.value = false
      }
    }
  } finally {
    estimatingRoute.value = false
  }
}

watch(
  [
    () => rideForm.origin_lat,
    () => rideForm.origin_lng,
    () => rideForm.destination_lat,
    () => rideForm.destination_lng,
    () => selectedRideVehicle.value?.vehicle_type,
  ],
  () => {
    recalculateRouteEstimate()
  }
)

watch(
  () => rideForm.departure_time,
  () => {
    if (!routeEstimate.value || arrivalManuallyEdited.value) return
    const calc = calculateArrivalTime(rideForm.departure_time, routeEstimate.value.durationMinutes)
    routeEstimate.value = { ...routeEstimate.value, dayOffset: calc.dayOffset }
    rideForm.arrival_time = calc.arrivalTime
  }
)

function handleOriginPlaceSelected(place) {
  selectedOriginPlace.value = place
  rideForm.origin_address = place?.formattedAddress || null
  rideForm.origin_place_id = place?.placeId || null
  rideForm.origin_lat = place?.lat ?? null
  rideForm.origin_lng = place?.lng ?? null
}

function handleDestinationPlaceSelected(place) {
  selectedDestinationPlace.value = place
  rideForm.destination_address = place?.formattedAddress || null
  rideForm.destination_place_id = place?.placeId || null
  rideForm.destination_lat = place?.lat ?? null
  rideForm.destination_lng = place?.lng ?? null
}

async function loadDashboard() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get('/dashboard')
    dashboard.value = data
    notificationsStore.setFromDashboard(
      data.notifications || [],
      data.unread_notifications_count || 0
    )

    profileForm.name = data.user?.name || ''
    profileForm.phone = data.user?.phone || ''
    profileForm.bio = data.user?.bio || ''
    profileForm.license_number = data.driver_profile?.license_number || ''

    if (!rideForm.vehicle_id && data.vehicles?.length) {
      rideForm.vehicle_id = data.vehicles[0].id
      rideForm.available_seats = Math.min(3, data.vehicles[0].seats || 3)
    }

    if (!editingRideId.value) {
      const active = (data.ride_drivers || []).find((d) => d.is_active)
      rideForm.ride_driver_id = active ? active.id : ''
    }

    await auth.fetchUser()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Failed to load dashboard.'
  } finally {
    loading.value = false
  }
}

function resetDriverForm() {
  editingDriverId.value = null
  driverForm.name = ''
  driverForm.phone = ''
  driverForm.license_number = ''
  driverForm.is_active = true
  showDriverForm.value = false
}

function openAddDriverForm() {
  editingDriverId.value = null
  driverForm.name = ''
  driverForm.phone = ''
  driverForm.license_number = ''
  driverForm.is_active = true
  showDriverForm.value = true
}

function openEditDriverForm(driver) {
  editingDriverId.value = driver.id
  driverForm.name = driver.name || ''
  driverForm.phone = driver.phone || ''
  driverForm.license_number = driver.license_number || ''
  driverForm.is_active = Boolean(driver.is_active)
  showDriverForm.value = true
}

async function handleSaveDriver() {
  if (!driverForm.name.trim()) return
  submitting.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const payload = {
      name: driverForm.name.trim(),
      phone: driverForm.phone.trim() || null,
      license_number: driverForm.license_number.trim() || null,
      is_active: Boolean(driverForm.is_active),
    }

    if (editingDriverId.value) {
      const { data } = await api.put(`/ride-drivers/${editingDriverId.value}`, payload)
      successMessage.value = data.message || 'Driver updated!'
    } else {
      const { data } = await api.post('/ride-drivers', payload)
      successMessage.value = data.message || 'Driver added!'
    }

    resetDriverForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to save driver.'
  } finally {
    submitting.value = false
  }
}

async function handleActivateDriver(driverId) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/ride-drivers/${driverId}/activate`)
    successMessage.value = data.message || 'Active driver updated.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not switch active driver.'
  }
}

async function handleDeleteDriver(driverId) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.delete(`/ride-drivers/${driverId}`)
    successMessage.value = data.message || 'Driver removed.'
    if (editingDriverId.value === driverId) {
      resetDriverForm()
    }
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not remove driver.'
  }
}

function resetRideForm() {
  editingRideId.value = null
  rideForm.origin_city = ''
  rideForm.destination_city = ''
  rideForm.origin_address = null
  rideForm.destination_address = null
  rideForm.origin_place_id = null
  rideForm.destination_place_id = null
  rideForm.origin_lat = null
  rideForm.origin_lng = null
  rideForm.destination_lat = null
  rideForm.destination_lng = null
  selectedOriginPlace.value = null
  selectedDestinationPlace.value = null
  rideForm.pickup_points = []
  pickupInput.value = ''
  rideForm.dropoff_point = ''
  rideForm.journey_date = today
  rideForm.departure_time = '09:00'
  rideForm.arrival_time = ''
  rideForm.duration_label = ''
  rideForm.distance_km = null
  routeEstimate.value = null
  arrivalManuallyEdited.value = false
  rideForm.ride_driver_id = activeSavedDriver.value ? activeSavedDriver.value.id : ''
  if (dashboard.value?.vehicles?.length) {
    rideForm.vehicle_id = dashboard.value.vehicles[0].id
    rideForm.available_seats = Math.min(3, dashboard.value.vehicles[0].seats || 3)
  }
}

function startEditRide(ride) {
  editingRideId.value = ride.id
  rideForm.vehicle_id = ride.vehicle_id || dashboard.value?.vehicles?.[0]?.id || ''
  rideForm.ride_driver_id = ride.ride_driver_id || ''
  rideForm.origin_city = ride.origin_city || ''
  rideForm.destination_city = ride.destination_city || ''
  rideForm.origin_address = ride.origin_address || null
  rideForm.destination_address = ride.destination_address || null
  rideForm.origin_place_id = ride.origin_place_id || null
  rideForm.destination_place_id = ride.destination_place_id || null
  rideForm.origin_lat = ride.origin_lat ?? null
  rideForm.origin_lng = ride.origin_lng ?? null
  rideForm.destination_lat = ride.destination_lat ?? null
  rideForm.destination_lng = ride.destination_lng ?? null

  selectedOriginPlace.value =
    ride.origin_place_id || (ride.origin_lat != null && ride.origin_lng != null)
      ? {
          name: ride.origin_city,
          city: ride.origin_city,
          formattedAddress: ride.origin_address || ride.origin_city,
          placeId: ride.origin_place_id || null,
          lat: ride.origin_lat ?? null,
          lng: ride.origin_lng ?? null,
        }
      : { name: ride.origin_city, city: ride.origin_city }

  selectedDestinationPlace.value =
    ride.destination_place_id || (ride.destination_lat != null && ride.destination_lng != null)
      ? {
          name: ride.destination_city,
          city: ride.destination_city,
          formattedAddress: ride.destination_address || ride.destination_city,
          placeId: ride.destination_place_id || null,
          lat: ride.destination_lat ?? null,
          lng: ride.destination_lng ?? null,
        }
      : { name: ride.destination_city, city: ride.destination_city }

  rideForm.pickup_points = Array.isArray(ride.pickup_points)
    ? [...ride.pickup_points]
    : ride.pickup_point
      ? ride.pickup_point.split(',').map((s) => s.trim()).filter(Boolean)
      : []
  pickupInput.value = ''
  rideForm.dropoff_point = ride.dropoff_point || ''
  rideForm.journey_date = ride.journey_date || today
  rideForm.departure_time = ride.departure_time || '09:00'
  rideForm.arrival_time = ride.arrival_time || ''
  rideForm.duration_label = ride.duration_label || ''
  rideForm.distance_km = ride.distance_km ?? null
  arrivalManuallyEdited.value = Boolean(ride.arrival_time)
  rideForm.available_seats = ride.available_seats ?? 1
  rideForm.price_per_seat = ride.price_per_seat ?? 0
  rideForm.pricing_mode = ride.pricing_mode || 'per_seat'
  rideForm.price_per_km = ride.price_per_km ?? 5
  rideForm.instructions = ride.instructions || ''
  rideForm.stops = Array.isArray(ride.stops) && ride.stops.length > 2
    ? ride.stops.slice(1, -1).map((s) => ({
        name: s.name,
        address: s.address,
        place_id: s.place_id,
        latitude: s.latitude,
        longitude: s.longitude,
      }))
    : rideForm.pickup_points.map((name) => ({ name }))

  rideFormRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

async function handlePublishRide() {
  errorMessage.value = ''
  successMessage.value = ''

  const hasValidOrigin = Boolean(
    editingRideId.value
      ? rideForm.origin_city.trim()
      : rideForm.origin_place_id || (rideForm.origin_lat != null && rideForm.origin_lng != null)
  )
  const hasValidDestination = Boolean(
    editingRideId.value
      ? rideForm.destination_city.trim()
      : rideForm.destination_place_id ||
          (rideForm.destination_lat != null && rideForm.destination_lng != null)
  )

  if (!hasValidOrigin || !hasValidDestination) {
    errorMessage.value =
      'Please select valid Origin and Destination locations from the Google Maps suggestions.'
    return
  }

  submitting.value = true
  try {
    if (
      (rideForm.distance_km == null || !rideForm.arrival_time) &&
      rideForm.origin_lat != null &&
      rideForm.destination_lat != null
    ) {
      await recalculateRouteEstimate({ forceArrival: !rideForm.arrival_time })
    }

    addPickupPoint()

    const payload = {
      vehicle_id: rideForm.vehicle_id || undefined,
      ride_driver_id: rideForm.ride_driver_id ? Number(rideForm.ride_driver_id) : null,
      origin_city: rideForm.origin_city.trim(),
      destination_city: rideForm.destination_city.trim(),
      origin_address: rideForm.origin_address,
      destination_address: rideForm.destination_address,
      origin_place_id: rideForm.origin_place_id,
      destination_place_id: rideForm.destination_place_id,
      origin_lat: rideForm.origin_lat,
      origin_lng: rideForm.origin_lng,
      destination_lat: rideForm.destination_lat,
      destination_lng: rideForm.destination_lng,
      distance_km: rideForm.distance_km,
      duration_label: rideForm.duration_label || null,
      pickup_points: rideForm.pickup_points,
      stops: rideForm.stops.length ? rideForm.stops : rideForm.pickup_points.map((name) => ({ name })),
      dropoff_point: rideForm.dropoff_point.trim() || null,
      instructions: rideForm.instructions.trim() || null,
      journey_date: rideForm.journey_date,
      departure_time: rideForm.departure_time,
      arrival_time: rideForm.arrival_time || null,
      available_seats: Number(rideForm.available_seats),
      price_per_seat: Number(rideForm.price_per_seat),
      pricing_mode: rideForm.pricing_mode,
      price_per_km: rideForm.pricing_mode === 'per_km' ? Number(rideForm.price_per_km) : null,
    }

    if (editingRideId.value) {
      const { data } = await api.put(`/rides/${editingRideId.value}`, payload)
      successMessage.value = data.message || 'Ride updated!'
    } else {
      const { data } = await api.post('/rides', payload)
      successMessage.value = data.message || 'Ride published!'
    }

    resetRideForm()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to save ride.'
  } finally {
    submitting.value = false
  }
}

async function handleQuickSwitchRideDriver(ride, newRideDriverId) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.patch(`/rides/${ride.id}/driver`, {
      ride_driver_id: newRideDriverId ? Number(newRideDriverId) : null,
    })
    successMessage.value = data.message || 'Ride driver updated.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not update who is driving.'
  }
}

const gpsWatchId = ref(null)
const gpsActiveRideId = ref(null)

async function startJourney(rideId) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/rides/${rideId}/start`)
    successMessage.value = data.message || 'Ride started.'
    startRideGps(rideId)
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to start ride.'
  }
}

async function stopAction(rideId, stopId, action) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/rides/${rideId}/stops/${stopId}/${action}`)
    successMessage.value = data.message
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || `Unable to ${action} stop.`
  }
}

async function completeJourney(rideId) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.post(`/rides/${rideId}/complete`)
    successMessage.value = data.message || 'Ride completed.'
    stopRideGps()
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to complete ride.'
  }
}

function startRideGps(rideId) {
  if (!navigator.geolocation) return
  stopRideGps()
  gpsActiveRideId.value = rideId
  gpsWatchId.value = navigator.geolocation.watchPosition(
    async (pos) => {
      try {
        await api.post(`/rides/${rideId}/location`, {
          latitude: pos.coords.latitude,
          longitude: pos.coords.longitude,
        })
      } catch {
        // Silent retry on next tick
      }
    },
    () => {
      stopRideGps()
    },
    { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 }
  )
}

function stopRideGps() {
  if (gpsWatchId.value !== null && navigator.geolocation) {
    navigator.geolocation.clearWatch(gpsWatchId.value)
    gpsWatchId.value = null
  }
  gpsActiveRideId.value = null
}

function openRideCancelForm(ride) {
  confirmingRideCancelId.value = ride.id
  driverCancelReason.value = DRIVER_CANCEL_REASONS[0]
  driverCancelNote.value = ''
}

async function handleSubmitRideCancelRequest(rideId) {
  errorMessage.value = ''
  successMessage.value = ''

  if (!driverCancelReason.value) {
    errorMessage.value = 'Please select a cancellation reason.'
    return
  }
  if (driverCancelReason.value === 'Other' && !driverCancelNote.value.trim()) {
    errorMessage.value = 'Please write your cancellation reason when selecting Other.'
    return
  }

  submitting.value = true
  try {
    const { data } = await api.post(`/rides/${rideId}/cancel`, {
      reason: driverCancelReason.value,
      note: driverCancelNote.value.trim() || null,
    })
    confirmingRideCancelId.value = null
    driverCancelNote.value = ''
    if (editingRideId.value === rideId) {
      resetRideForm()
    }
    const notified = Number(data.notified_passengers_count || 0)
    successMessage.value = notified > 0
      ? `Ride cancelled directly. ${notified} passenger(s) notified.`
      : 'Ride cancelled directly.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not cancel ride.'
  } finally {
    submitting.value = false
  }
}

function openDriverBookingCancelForm(booking) {
  confirmingDriverBookingCancelId.value = booking.id
  driverPassengerCancelReason.value = DRIVER_PASSENGER_CANCEL_REASONS[0]
  driverPassengerCancelNote.value = ''
}

async function handleSubmitDriverBookingCancelRequest(bookingId) {
  errorMessage.value = ''
  successMessage.value = ''

  if (!driverPassengerCancelReason.value) {
    errorMessage.value = 'Please select a cancellation reason.'
    return
  }
  if (driverPassengerCancelReason.value === 'Other' && !driverPassengerCancelNote.value.trim()) {
    errorMessage.value = 'Please write your cancellation reason when selecting Other.'
    return
  }

  submitting.value = true
  try {
    const { data } = await api.post(`/bookings/${bookingId}/driver-cancel-request`, {
      reason: driverPassengerCancelReason.value,
      note: driverPassengerCancelNote.value.trim() || null,
    })
    confirmingDriverBookingCancelId.value = null
    driverPassengerCancelNote.value = ''
    successMessage.value = data.message || 'Passenger cancellation request sent to Admin for approval.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not submit passenger cancellation request.'
  } finally {
    submitting.value = false
  }
}

async function handleBookingDecision(bookingId, status) {
  errorMessage.value = ''
  successMessage.value = ''
  try {
    await api.patch(`/bookings/${bookingId}/status`, { status })
    successMessage.value = `Booking request ${status}.`
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not update booking.'
  }
}

function openPassengerCancelForm(booking) {
  confirmingPassengerCancelId.value = booking.id
  passengerCancelReason.value = PASSENGER_CANCEL_REASONS[0]
  passengerCancelNote.value = ''
}

async function handleCancelMyBooking(bookingId) {
  errorMessage.value = ''
  successMessage.value = ''

  if (!passengerCancelReason.value) {
    errorMessage.value = 'Please select a cancellation reason.'
    return
  }
  if (passengerCancelReason.value === 'Other' && !passengerCancelNote.value.trim()) {
    errorMessage.value = 'Please write your reason when selecting Other.'
    return
  }

  submitting.value = true
  try {
    const { data } = await api.post(`/bookings/${bookingId}/cancel`, {
      reason: passengerCancelReason.value,
      note: passengerCancelNote.value.trim() || null,
    })
    confirmingPassengerCancelId.value = null
    passengerCancelNote.value = ''
    successMessage.value = data.message || 'Booking cancelled directly. Driver has been notified.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Could not cancel booking.'
  } finally {
    submitting.value = false
  }
}

async function handleSaveProfile() {
  submitting.value = true
  errorMessage.value = ''
  successMessage.value = ''
  try {
    const { data } = await api.put('/profile', {
      name: profileForm.name.trim(),
      phone: profileForm.phone.trim() || null,
      bio: profileForm.bio.trim() || null,
      license_number: profileForm.license_number.trim() || null,
    })
    successMessage.value = data.message || 'Profile saved.'
    await loadDashboard()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to update profile.'
  } finally {
    submitting.value = false
  }
}

function statusPillClasses(status) {
  if (status === 'accepted') return 'bg-emerald-100 text-emerald-800'
  if (status === 'rejected' || status === 'cancelled') return 'bg-rose-100 text-rose-800'
  return 'bg-amber-100 text-amber-800'
}

function isCancellationAlert(type) {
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

onMounted(loadDashboard)
</script>

<template>
  <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
    <!-- User Header -->
    <div class="animate-banner-bg relative overflow-hidden flex flex-col justify-between gap-4 rounded-3xl bg-gradient-to-r from-slate-900 via-sky-800 to-blue-700 p-5 text-white shadow-lg sm:flex-row sm:items-center sm:p-6">
      <div class="animate-float-slow pointer-events-none absolute -top-12 -right-12 h-44 w-44 rounded-full bg-sky-400/25 blur-2xl" />
      <div class="animate-float-slow pointer-events-none absolute -bottom-12 -left-10 h-40 w-40 rounded-full bg-cyan-300/20 blur-2xl" style="animation-delay: -4s" />
      <div class="relative z-10 flex items-center gap-3.5 sm:gap-4">
        <img
          v-if="auth.user?.avatar_url"
          :src="auth.user.avatar_url"
          alt=""
          class="h-12 w-12 shrink-0 rounded-2xl border-2 border-white/30 object-cover sm:h-14 sm:w-14"
        />
        <span
          v-else
          class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 text-lg font-extrabold sm:h-14 sm:w-14 sm:text-xl"
        >
          {{ auth.user?.name?.charAt(0) || 'U' }}
        </span>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="truncate text-xl font-extrabold sm:text-2xl">{{ auth.user?.name }}</h1>
            <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-bold capitalize">
              {{ auth.user?.role || 'passenger' }}
            </span>
          </div>
          <p class="mt-0.5 truncate text-xs text-sky-100 sm:text-sm">{{ auth.user?.email }}</p>
        </div>
      </div>

      <div class="relative z-10 flex flex-wrap gap-2">
        <RouterLink
          to="/"
          class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-white px-3.5 py-2 text-xs font-bold text-sky-800 shadow-sm hover:bg-sky-50 sm:flex-none sm:text-sm"
        >
          <Search class="h-4 w-4" />
          Search Rides
        </RouterLink>
        <RouterLink
          to="/rentals"
          class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-white/25 bg-white/10 px-3.5 py-2 text-xs font-bold text-white hover:bg-white/20 sm:flex-none sm:text-sm"
        >
          Rentals
        </RouterLink>
        <RouterLink
          to="/diesel-delivery"
          class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-amber-300/40 bg-amber-500 px-3.5 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 sm:flex-none sm:text-sm"
        >
          Diesel
        </RouterLink>
      </div>
    </div>

    <!-- Stats Row (Clickable to render respective sections) -->
    <div v-if="dashboard" class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
      <button
        type="button"
        @click="jumpToSection('cars')"
        class="rounded-2xl border bg-white p-4 text-left shadow-xs transition hover:border-sky-400 hover:shadow-md cursor-pointer"
        :class="activeTab === 'cars' ? 'border-sky-500 ring-2 ring-sky-500/15' : 'border-slate-200'"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase text-slate-500">My Vehicles</span>
          <span class="text-[11px] font-bold text-sky-600">Open →</span>
        </div>
        <p class="mt-1 text-2xl font-extrabold text-slate-900">{{ dashboard.stats.vehicles_count }}</p>
      </button>

      <button
        type="button"
        @click="jumpToSection('rides', 'published')"
        class="rounded-2xl border bg-white p-4 text-left shadow-xs transition hover:border-sky-400 hover:shadow-md cursor-pointer"
        :class="activeTab === 'rides' ? 'border-sky-500 ring-2 ring-sky-500/15' : 'border-slate-200'"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase text-slate-500">Published Rides (Driver)</span>
          <span class="text-[11px] font-bold text-sky-600">View →</span>
        </div>
        <p class="mt-1 text-2xl font-extrabold text-slate-900">{{ dashboard.stats.published_rides }}</p>
      </button>

      <button
        type="button"
        @click="jumpToSection('rides', 'requests')"
        class="rounded-2xl border bg-white p-4 text-left shadow-xs transition hover:border-amber-400 hover:shadow-md cursor-pointer"
        :class="activeTab === 'rides' ? 'border-amber-400' : 'border-slate-200'"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase text-slate-500">Pending Driver Requests</span>
          <span class="text-[11px] font-bold text-amber-600">Review →</span>
        </div>
        <p class="mt-1 text-2xl font-extrabold text-amber-600">{{ dashboard.stats.pending_incoming_requests }}</p>
      </button>

      <button
        type="button"
        @click="jumpToSection('bookings', 'bookings')"
        class="rounded-2xl border bg-white p-4 text-left shadow-xs transition hover:border-emerald-400 hover:shadow-md cursor-pointer"
        :class="activeTab === 'bookings' ? 'border-emerald-500 ring-2 ring-emerald-500/15' : 'border-slate-200'"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase text-slate-500">My Passenger Bookings</span>
          <span class="text-[11px] font-bold text-emerald-600">Open →</span>
        </div>
        <p class="mt-1 text-2xl font-extrabold text-emerald-600">{{ dashboard.my_bookings?.length || 0 }}</p>
      </button>
    </div>

    <!-- Unread Notifications (Cancellations & Updates on Driver/Passenger Sides) -->
    <div
      v-if="notificationsStore.unreadNotifications.length > 0"
      class="mt-6 rounded-2xl border border-sky-200 bg-white p-4 shadow-xs"
    >
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
        <div class="flex items-center gap-2">
          <Bell class="h-4 w-4 text-rose-600" />
          <h2 class="text-sm font-bold text-slate-900">
            Recent Notifications ({{ notificationsStore.unreadNotifications.length }} unread)
          </h2>
        </div>
        <button
          type="button"
          @click="notificationsStore.markAllRead()"
          class="text-xs font-bold text-sky-700 hover:underline cursor-pointer"
        >
          Mark all as read
        </button>
      </div>
      <div class="mt-3 space-y-2">
        <div
          v-for="notif in notificationsStore.unreadNotifications.slice(0, 5)"
          :key="notif.id"
          class="flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3.5 py-2.5 text-xs"
          :class="
            isCancellationAlert(notif.type)
              ? 'border-rose-200 bg-rose-50 text-rose-900'
              : 'border-sky-200 bg-sky-50 text-sky-900'
          "
        >
          <div>
            <p class="font-bold">{{ notif.title }}</p>
            <p class="mt-0.5 opacity-90">{{ notif.message }}</p>
          </div>
          <button
            type="button"
            @click="notificationsStore.markRead(notif.id)"
            class="rounded-lg bg-white/80 px-2.5 py-1 text-[11px] font-bold text-slate-700 border border-slate-200 hover:bg-white cursor-pointer"
          >
            Dismiss
          </button>
        </div>
      </div>
    </div>

    <!-- Tabs -->
    <div ref="tabsSectionRef" class="mt-6 flex flex-nowrap overflow-x-auto gap-2 border-b border-slate-200 pb-3 sm:flex-wrap">
      <button
        type="button"
        @click="setTab('cars')"
        class="inline-flex shrink-0 whitespace-nowrap items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition cursor-pointer"
        :class="activeTab === 'cars' ? 'bg-sky-600 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'"
      >
        <Car class="h-4 w-4" />
        My Vehicles
      </button>
      <button
        type="button"
        @click="setTab('rides')"
        class="inline-flex shrink-0 whitespace-nowrap items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition cursor-pointer"
        :class="activeTab === 'rides' ? 'bg-sky-600 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'"
      >
        <PlusCircle class="h-4 w-4" />
        Publish &amp; Manage Rides (Driver)
      </button>
      <button
        type="button"
        @click="setTab('bookings')"
        class="inline-flex shrink-0 whitespace-nowrap items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition cursor-pointer"
        :class="activeTab === 'bookings' ? 'bg-sky-600 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'"
      >
        <Ticket class="h-4 w-4" />
        My Bookings (Passenger)
      </button>
      <button
        type="button"
        @click="setTab('profile')"
        class="inline-flex shrink-0 whitespace-nowrap items-center gap-2 rounded-xl px-4 py-2 text-sm font-bold transition cursor-pointer"
        :class="activeTab === 'profile' ? 'bg-sky-600 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50'"
      >
        <UserCircle class="h-4 w-4" />
        Profile
      </button>
    </div>

    <div
      v-if="successMessage"
      class="mt-5 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-800"
    >
      <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
      <span>{{ successMessage }}</span>
    </div>

    <div
      v-if="errorMessage"
      class="mt-5 flex items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"
    >
      <AlertCircle class="h-4 w-4 shrink-0" />
      <span>{{ errorMessage }}</span>
    </div>

    <div v-if="loading" class="mt-6 h-56 animate-pulse rounded-2xl bg-slate-200" />

    <template v-else-if="dashboard">
      <!-- TAB 1: MY VEHICLES -->
      <VehicleManager
        v-if="activeTab === 'cars'"
        :vehicles="dashboard.vehicles"
        @changed="loadDashboard"
        @publish-ride="setTab('rides')"
        @feedback="handleVehicleFeedback"
      />

      <!-- TAB 2: PUBLISH & MANAGE RIDES (DRIVER MODE) -->
      <div v-if="activeTab === 'rides'" class="mt-6 space-y-6">
        <div
          v-if="!hasCars"
          class="rounded-2xl border border-amber-200 bg-amber-50 p-6 text-center"
        >
          <Car class="mx-auto h-10 w-10 text-amber-600" />
          <h2 class="mt-2 text-base font-bold text-slate-900">Add a vehicle first to publish a ride</h2>
          <p class="mt-1 text-sm text-slate-600">
            Register your Car, Bike, Mini Truck, or Big Truck to unlock publishing rides or cargo trips as a Driver.
          </p>
          <button
            type="button"
            @click="setTab('cars')"
            class="mt-4 rounded-xl bg-sky-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-sky-700 cursor-pointer"
          >
            Add Your Vehicle
          </button>
        </div>

        <template v-else>
          <!-- Who's Driving / Driver Management Card -->
          <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <h2 class="text-lg font-bold text-slate-900">Who&apos;s Driving (Drivers)</h2>
                  <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-3 py-0.5 text-xs font-bold text-emerald-800">
                    <UserCheck class="h-3.5 w-3.5" />
                    Currently Driving: {{ currentDrivingLabel }}
                  </span>
                </div>
                <p class="mt-0.5 text-xs text-slate-500">
                  Add drivers, edit driver details, or choose who is driving each ride.
                </p>
              </div>

              <button
                type="button"
                @click="showDriverForm ? resetDriverForm() : openAddDriverForm()"
                class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-sky-700 cursor-pointer"
              >
                <UserPlus class="h-4 w-4" />
                {{ showDriverForm ? 'Close Driver Form' : 'Add New Driver' }}
              </button>
            </div>

            <!-- Add / Edit Driver Form -->
            <form
              v-if="showDriverForm"
              @submit.prevent="handleSaveDriver"
              class="mt-4 rounded-xl border border-sky-200 bg-sky-50/50 p-4 space-y-3"
            >
              <div class="flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900">
                  {{ editingDriverId ? 'Edit Driver Details' : 'Add New Driver' }}
                </h3>
                <button
                  type="button"
                  @click="resetDriverForm"
                  class="text-xs font-semibold text-slate-500 hover:text-slate-800 cursor-pointer"
                >
                  Cancel
                </button>
              </div>

              <div class="grid gap-3 sm:grid-cols-3">
                <div>
                  <label class="block text-xs font-semibold text-slate-700">Driver Name *</label>
                  <input
                    v-model="driverForm.name"
                    type="text"
                    required
                    placeholder="e.g. Amit Kumar"
                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
                  />
                </div>
                <div>
                  <label class="block text-xs font-semibold text-slate-700">Driver Phone</label>
                  <input
                    v-model="driverForm.phone"
                    type="tel"
                    placeholder="+91 98200 12345"
                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
                  />
                </div>
                <div>
                  <label class="block text-xs font-semibold text-slate-700">License Number</label>
                  <input
                    v-model="driverForm.license_number"
                    type="text"
                    placeholder="UP11-2021-4455"
                    class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
                  />
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer">
                  <input
                    v-model="driverForm.is_active"
                    type="checkbox"
                    class="h-4 w-4 rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                  />
                  Set as currently driving (default for new rides)
                </label>

                <button
                  type="submit"
                  :disabled="submitting"
                  class="rounded-xl bg-sky-600 px-5 py-2 text-xs font-bold text-white hover:bg-sky-700 disabled:opacity-60 cursor-pointer"
                >
                  {{ submitting ? 'Saving...' : editingDriverId ? 'Update Driver' : 'Save Driver' }}
                </button>
              </div>
            </form>

            <!-- Drivers List (Account Owner + Added Drivers) -->
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              <!-- Self (Account Owner) -->
              <div
                class="flex flex-col justify-between rounded-xl border p-3.5 text-xs"
                :class="!activeSavedDriver ? 'border-emerald-300 bg-emerald-50/50' : 'border-slate-200 bg-slate-50'"
              >
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-bold text-slate-900">{{ auth.user?.name }} (You)</span>
                    <span
                      v-if="!activeSavedDriver"
                      class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800"
                    >
                      Driving
                    </span>
                  </div>
                  <p class="mt-1 text-slate-500">
                    {{ auth.user?.phone || auth.user?.email }}
                  </p>
                  <p v-if="dashboard.driver_profile?.license_number" class="mt-0.5 text-slate-500">
                    License: {{ dashboard.driver_profile.license_number }}
                  </p>
                </div>

                <div class="mt-3 flex items-center justify-between gap-2 border-t border-slate-200/70 pt-2.5">
                  <button
                    type="button"
                    @click="setTab('profile')"
                    class="inline-flex items-center gap-1 font-semibold text-sky-700 hover:underline cursor-pointer"
                  >
                    <Pencil class="h-3 w-3" /> Edit Profile
                  </button>
                  <button
                    v-if="activeSavedDriver"
                    type="button"
                    @click="handleActivateDriver(0)"
                    class="rounded-lg bg-white px-2.5 py-1 font-bold text-emerald-700 border border-emerald-200 hover:bg-emerald-50 cursor-pointer"
                  >
                    Do Driving
                  </button>
                </div>
              </div>

              <!-- Saved Extra Drivers -->
              <div
                v-for="drv in rideDrivers"
                :key="drv.id"
                class="flex flex-col justify-between rounded-xl border p-3.5 text-xs"
                :class="drv.is_active ? 'border-emerald-300 bg-emerald-50/50' : 'border-slate-200 bg-slate-50'"
              >
                <div>
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-bold text-slate-900">{{ drv.name }}</span>
                    <span
                      v-if="drv.is_active"
                      class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800"
                    >
                      Driving
                    </span>
                  </div>
                  <p v-if="drv.phone" class="mt-1 text-slate-500">{{ drv.phone }}</p>
                  <p v-if="drv.license_number" class="mt-0.5 text-slate-500">
                    License: {{ drv.license_number }}
                  </p>
                </div>

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200/70 pt-2.5">
                  <div class="flex items-center gap-2.5">
                    <button
                      type="button"
                      @click="openEditDriverForm(drv)"
                      class="inline-flex items-center gap-1 font-semibold text-sky-700 hover:underline cursor-pointer"
                    >
                      <Pencil class="h-3 w-3" /> Edit
                    </button>
                    <button
                      type="button"
                      @click="handleDeleteDriver(drv.id)"
                      class="inline-flex items-center gap-1 font-semibold text-rose-600 hover:underline cursor-pointer"
                    >
                      <Trash2 class="h-3 w-3" /> Delete
                    </button>
                  </div>

                  <button
                    v-if="!drv.is_active"
                    type="button"
                    @click="handleActivateDriver(drv.id)"
                    class="rounded-lg bg-white px-2.5 py-1 font-bold text-emerald-700 border border-emerald-200 hover:bg-emerald-50 cursor-pointer"
                  >
                    Do Driving
                  </button>
                </div>
              </div>
            </div>
          </section>

          <!-- Publish / Edit a Ride Form -->
          <form
            ref="rideFormRef"
            @submit.prevent="handlePublishRide"
            class="rounded-2xl border bg-white p-6 shadow-xs"
            :class="editingRideId ? 'border-sky-400 ring-2 ring-sky-500/15' : 'border-slate-200'"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-lg font-bold text-slate-900">
                  {{ editingRideId ? `Edit Ride #${editingRideId}` : 'Publish a Ride' }}
                </h2>
                <p class="text-xs text-slate-500">
                  {{
                    editingRideId
                      ? 'Update route, timing, seats, price, or change who is driving this ride.'
                      : 'Use location autocomplete to select your starting location and destination, and choose who is driving.'
                  }}
                </p>
              </div>
              <button
                v-if="editingRideId"
                type="button"
                @click="resetRideForm"
                class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
              >
                Cancel Edit
              </button>
            </div>

            <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Starting Location *</label>
                <LocationAutocomplete
                  v-model="rideForm.origin_city"
                  :required="true"
                  :selected-place="selectedOriginPlace"
                  placeholder="e.g. Saharanpur"
                  icon-color-class="text-sky-600"
                  @place-selected="handleOriginPlaceSelected"
                />
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Destination City *</label>
                <LocationAutocomplete
                  v-model="rideForm.destination_city"
                  :required="true"
                  :selected-place="selectedDestinationPlace"
                  placeholder="e.g. Dehradun"
                  icon-color-class="text-emerald-600"
                  @place-selected="handleDestinationPlaceSelected"
                />
              </div>

              <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-semibold text-slate-700">
                  Add Pickup Points Along the Route (multiple stops allowed)
                </label>
                <div class="flex gap-2">
                  <div class="flex-1">
                    <LocationAutocomplete
                      v-model="pickupInput"
                      :require-selection="false"
                      placeholder="e.g. Chhutmalpur, Biharigarh"
                      icon-color-class="text-amber-600"
                      @place-selected="(place) => { pendingStopPlace = place; if (place) pickupInput = place.city || place.name || pickupInput }"
                      @keydown.enter.prevent="addPickupPoint"
                    />
                  </div>
                  <button
                    type="button"
                    @click="addPickupPoint"
                    class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-2 text-xs font-bold text-sky-700 hover:bg-sky-100 cursor-pointer"
                  >
                    + Add Stop
                  </button>
                </div>

                <div
                  v-if="rideForm.origin_city || rideForm.pickup_points.length || rideForm.destination_city"
                  class="mt-2.5 flex flex-wrap items-center gap-1.5 text-xs"
                >
                  <span v-if="rideForm.origin_city" class="rounded-full bg-sky-100 px-2.5 py-0.5 font-semibold text-sky-800">
                    {{ rideForm.origin_city }}
                  </span>
                  <template v-for="(stop, idx) in rideForm.pickup_points" :key="stop">
                    <span class="text-slate-400">→</span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-800">
                      <button v-if="idx > 0" type="button" @click="moveStop(idx, -1)" title="Move earlier" class="text-[10px] hover:text-sky-700 cursor-pointer">←</button>
                      {{ idx + 1 }}. {{ stop }}
                      <button v-if="idx < rideForm.pickup_points.length - 1" type="button" @click="moveStop(idx, 1)" title="Move later" class="text-[10px] hover:text-sky-700 cursor-pointer">→</button>
                      <button type="button" @click="removePickupPoint(idx)" class="hover:text-rose-700 cursor-pointer">
                        <X class="h-3 w-3" />
                      </button>
                    </span>
                  </template>
                  <template v-if="rideForm.destination_city">
                    <span class="text-slate-400">→</span>
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-semibold text-emerald-800">
                      {{ rideForm.destination_city }}
                    </span>
                  </template>
                </div>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Drop-off Landmark</label>
                <input v-model="rideForm.dropoff_point" type="text" placeholder="e.g. ISBT Dehradun" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Select Vehicle *</label>
                <select v-model="rideForm.vehicle_id" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white">
                  <option v-for="v in dashboard.vehicles" :key="v.id" :value="v.id">
                    [{{ formatVehicleType(v.vehicle_type) }}] {{ v.make }} {{ v.model }} ({{ v.plate_number }})
                  </option>
                </select>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Who&apos;s Driving *</label>
                <select v-model="rideForm.ride_driver_id" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white">
                  <option value="">{{ auth.user?.name }} (You)</option>
                  <option v-for="drv in rideDrivers" :key="drv.id" :value="drv.id">
                    {{ drv.name }}<template v-if="drv.phone"> ({{ drv.phone }})</template>
                  </option>
                </select>
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Travel Date *</label>
                <input v-model="rideForm.journey_date" type="date" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
              </div>

              <div>
                <label class="mb-1 block text-xs font-semibold text-slate-700">Departure Time *</label>
                <input v-model="rideForm.departure_time" type="time" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
              </div>

              <div>
                <div class="mb-1 flex items-center justify-between gap-1">
                  <label class="block text-xs font-semibold text-slate-700">
                    Arrival Time
                    <span
                      v-if="routeEstimate && !arrivalManuallyEdited"
                      class="ml-1 rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700"
                    >
                      Auto
                    </span>
                  </label>
                  <button
                    v-if="arrivalManuallyEdited && routeEstimate"
                    type="button"
                    @click="recalculateRouteEstimate({ forceArrival: true })"
                    class="text-[10px] font-bold text-sky-600 hover:underline cursor-pointer"
                  >
                    Recalculate
                  </button>
                </div>
                <input
                  v-model="rideForm.arrival_time"
                  type="time"
                  @input="arrivalManuallyEdited = true"
                  class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white"
                />
                <p v-if="estimatingRoute" class="mt-1 text-[11px] text-sky-600">
                  Calculating route time...
                </p>
                <p v-else-if="routeEstimate" class="mt-1 text-[11px] text-slate-500">
                  ~{{ routeEstimate.distanceKm }} km · {{ routeEstimate.durationLabel }}
                  <span v-if="routeEstimate.dayOffset > 0" class="font-semibold text-amber-700">
                    (+{{ routeEstimate.dayOffset }} day)
                  </span>
                </p>
              </div>

              <div class="grid grid-cols-2 gap-2">
                <div>
                  <label class="mb-1 block text-xs font-semibold text-slate-700">
                    {{ isSelectedVehicleCargo ? 'Crew Seats *' : 'Passenger Seats *' }}
                  </label>
                  <input
                    v-model.number="rideForm.available_seats"
                    type="number"
                    :min="editingRideId ? 0 : 1"
                    :max="maxSeatsForSelectedVehicle"
                    required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white"
                  />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-semibold text-slate-700">Pricing Mode</label>
                  <select v-model="rideForm.pricing_mode" class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white">
                    <option value="per_seat">Per Seat (₹)</option>
                    <option value="per_km">Per KM (₹/km)</option>
                  </select>
                </div>
                <div v-if="rideForm.pricing_mode === 'per_km'">
                  <label class="mb-1 block text-xs font-semibold text-slate-700">Price per KM (₹) *</label>
                  <input v-model.number="rideForm.price_per_km" type="number" min="1" step="0.5" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
                </div>
                <div v-else>
                  <label class="mb-1 block text-xs font-semibold text-slate-700">
                    {{ isSelectedVehicleCargo ? 'Cargo Rate (₹) *' : 'Price (₹) *' }}
                  </label>
                  <input v-model.number="rideForm.price_per_seat" type="number" min="0" step="10" required class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
                </div>
                <div class="sm:col-span-2">
                  <label class="mb-1 block text-xs font-semibold text-slate-700">Additional Ride Instructions (optional)</label>
                  <input v-model="rideForm.instructions" type="text" placeholder="e.g. Luggage limit, AC preference, boarding landmark..." class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm outline-none focus:border-sky-500 focus:bg-white" />
                </div>
              </div>
            </div>

            <!-- Selected Vehicle Info Banner -->
            <div
              v-if="selectedRideVehicle"
              class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs"
              :class="isSelectedVehicleCargo ? 'border-amber-200 bg-amber-50/70' : 'border-sky-200 bg-sky-50/60'"
            >
              <div class="flex items-center gap-3">
                <img
                  v-if="selectedRideVehicle.vehicle_image_url"
                  :src="selectedRideVehicle.vehicle_image_url"
                  alt=""
                  class="h-10 w-14 rounded-lg border border-slate-200 object-cover"
                />
                <span
                  v-else
                  class="flex h-10 w-10 items-center justify-center rounded-xl bg-white border border-slate-200 text-sky-700"
                >
                  <VehicleIcon :type="selectedRideVehicle.vehicle_type" size-class="h-5 w-5" />
                </span>
                <div>
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-900">
                      {{ selectedRideVehicle.color }} {{ selectedRideVehicle.make }} {{ selectedRideVehicle.model }}
                    </span>
                    <span
                      class="rounded-full border px-2 py-0.5 text-[10px] font-bold"
                      :class="vehicleTypeBadgeClasses(selectedRideVehicle.vehicle_type)"
                    >
                      {{ formatVehicleType(selectedRideVehicle.vehicle_type) }}
                    </span>
                    <span
                      class="rounded-full px-2 py-0.5 text-[10px] font-bold"
                      :class="isSelectedVehicleCargo ? 'bg-amber-200/70 text-amber-900' : 'bg-emerald-100 text-emerald-800'"
                    >
                      {{ isSelectedVehicleCargo ? 'Cargo / Freight Trip' : 'Passenger Ride' }}
                    </span>
                  </div>
                  <p class="mt-0.5 text-slate-600">
                    Reg: <strong>{{ selectedRideVehicle.plate_number }}</strong>
                    <template v-if="selectedRideVehicle.fuel_type"> · {{ selectedRideVehicle.fuel_type }}</template>
                    <template v-if="isSelectedVehicleCargo && selectedRideVehicle.load_capacity">
                      · {{ selectedRideVehicle.body_type || 'Cargo' }} · {{ selectedRideVehicle.load_capacity }} KG capacity
                    </template>
                    <template v-else-if="normalizeVehicleType(selectedRideVehicle.vehicle_type) === 'bike'">
                      · {{ selectedRideVehicle.bike_type || 'Motorcycle' }}
                      <template v-if="selectedRideVehicle.engine_capacity"> ({{ selectedRideVehicle.engine_capacity }} CC)</template>
                      · Max {{ maxSeatsForSelectedVehicle }} pillion seat
                    </template>
                    <template v-else>
                      · Max {{ maxSeatsForSelectedVehicle }} passenger seat(s)
                    </template>
                  </p>
                </div>
              </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
              <button
                v-if="editingRideId"
                type="button"
                @click="resetRideForm"
                class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="inline-flex items-center gap-2 rounded-xl bg-sky-600 px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-sky-700 disabled:opacity-60 cursor-pointer"
              >
                <Pencil v-if="editingRideId" class="h-4 w-4" />
                <PlusCircle v-else class="h-4 w-4" />
                {{
                  submitting
                    ? editingRideId
                      ? 'Saving...'
                      : 'Publishing...'
                    : editingRideId
                      ? 'Update Ride'
                      : 'Publish Ride'
                }}
              </button>
            </div>
          </form>

          <!-- Published Rides & Incoming Requests -->
          <div class="grid gap-6 lg:grid-cols-2">
            <div ref="publishedRidesSectionRef" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
              <h3 class="text-base font-bold text-slate-900">Your Published Rides ({{ dashboard.published_rides.length }})</h3>
              <div v-if="!dashboard.published_rides.length" class="mt-4 text-xs text-slate-400">
                You have not published any rides yet.
              </div>
              <div v-else class="mt-4 space-y-3">
                <div
                  v-for="ride in dashboard.published_rides"
                  :key="ride.id"
                  class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs"
                >
                  <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 flex-1">
                      <div class="flex flex-wrap items-center gap-2">
                        <RouterLink :to="`/rides/${ride.id}`" class="text-sm font-bold text-slate-900 hover:text-sky-700">
                          {{ ride.origin_city }} → {{ ride.destination_city }}
                        </RouterLink>
                        <span
                          class="rounded-full px-2 py-0.5 text-[10px] font-bold capitalize"
                          :class="ride.status === 'cancelled' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800'"
                        >
                          {{ ride.status }}
                        </span>
                        <span
                          v-if="ride.status === 'scheduled' && ride.cancellation_status === 'pending_admin'"
                          class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800"
                        >
                          Cancel Pending Admin Approval
                        </span>
                        <span
                          v-else-if="ride.status === 'scheduled' && ride.cancellation_status === 'rejected'"
                          class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800"
                        >
                          Cancel Request Rejected
                        </span>
                      </div>
                      <div class="mt-1.5 flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1 rounded-full bg-sky-100 px-2.5 py-0.5 text-[11px] font-bold text-sky-800">
                          <UserCheck class="h-3 w-3" />
                          Driving: {{ ride.driving_driver_name || auth.user?.name }}
                        </span>
                        <span v-if="ride.vehicle" class="text-[11px] text-slate-500">
                          {{ ride.vehicle.make }} {{ ride.vehicle.model }} ({{ ride.vehicle.plate_number }})
                        </span>
                      </div>
                      <p v-if="ride.pickup_point" class="mt-1 text-[11px] font-medium text-amber-700">
                        Pickup points: {{ ride.pickup_point }}
                      </p>
                      <p class="mt-1 text-slate-500">
                        <Calendar class="inline h-3.5 w-3.5" /> {{ ride.journey_date }} ·
                        {{ ride.departure_time }} → {{ ride.arrival_time || '—' }}
                        <template v-if="ride.duration_label"> ({{ ride.duration_label }})</template> ·
                        {{ ride.available_seats }} seat(s) left
                      </p>
                      <p
                        v-if="ride.cancellation_reason"
                        class="mt-1.5 rounded-lg border px-2.5 py-1.5 text-[11px]"
                        :class="
                          ride.cancellation_status === 'pending_admin'
                            ? 'border-amber-200 bg-amber-50 text-amber-900'
                            : 'border-rose-200 bg-rose-50 text-rose-800'
                        "
                      >
                        <strong>Cancel Reason:</strong> {{ ride.cancellation_reason }}
                        <template v-if="ride.cancellation_note"> — {{ ride.cancellation_note }}</template>
                        <template v-if="ride.admin_cancellation_note">
                          <br /><strong>Admin Note:</strong> {{ ride.admin_cancellation_note }}
                        </template>
                      </p>
                    </div>
                    <div class="text-right shrink-0">
                      <p class="text-sm font-extrabold text-sky-700">
                        {{ ride.pricing_mode === 'per_km' ? `₹${Number(ride.price_per_km || 0).toFixed(1)}/km` : `₹${Number(ride.price_per_seat).toFixed(0)}` }}
                      </p>
                    </div>
                  </div>

                  <!-- Journey Controls & Stop-wise Management -->
                  <div v-if="ride.stops?.length" class="mt-3 rounded-xl border border-slate-200 bg-white p-3 text-xs space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="font-bold text-slate-800">Stop-wise Route &amp; Live Journey</span>
                      <div class="flex flex-wrap gap-1.5">
                        <button v-if="ride.status === 'scheduled'" type="button" @click="startJourney(ride.id)" class="rounded-lg bg-emerald-600 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-emerald-700 cursor-pointer">
                          Start Ride
                        </button>
                        <button v-if="ride.status === 'ongoing' && gpsActiveRideId !== ride.id" type="button" @click="startRideGps(ride.id)" class="rounded-lg bg-indigo-600 px-2.5 py-1 text-[11px] font-bold text-white cursor-pointer">
                          Share Live GPS
                        </button>
                        <span v-if="gpsActiveRideId === ride.id" class="rounded-lg bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-800">
                          GPS Active
                        </span>
                        <button v-if="ride.status === 'ongoing'" type="button" @click="completeJourney(ride.id)" class="rounded-lg bg-slate-900 px-2.5 py-1 text-[11px] font-bold text-white cursor-pointer">
                          Complete Ride
                        </button>
                      </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                      <div
                        v-for="stop in ride.stops"
                        :key="stop.id"
                        class="flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5"
                        :class="stop.status === 'departed' ? 'border-slate-200 bg-slate-100 text-slate-500 line-through' : stop.status === 'arrived' ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-sky-200 bg-sky-50 text-slate-800'"
                      >
                        <span class="font-bold">{{ stop.stop_sequence }}. {{ stop.name }}</span>
                        <span class="text-[11px] font-semibold text-sky-700">Est {{ stop.estimated_arrival_time }}</span>
                        <button
                          v-if="['scheduled', 'ongoing'].includes(ride.status) && stop.status === 'upcoming'"
                          type="button"
                          @click="stopAction(ride.id, stop.id, 'arrive')"
                          class="rounded bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white cursor-pointer"
                        >
                          Arrive
                        </button>
                        <button
                          v-if="['scheduled', 'ongoing'].includes(ride.status) && ['upcoming', 'arrived'].includes(stop.status) && stop.stop_sequence < ride.stops.length"
                          type="button"
                          @click="stopAction(ride.id, stop.id, 'depart')"
                          class="rounded bg-sky-600 px-2 py-0.5 text-[10px] font-bold text-white cursor-pointer"
                        >
                          Depart
                        </button>
                      </div>
                    </div>

                    <div v-if="ride.segments?.length" class="flex flex-wrap gap-2 text-[11px]">
                      <span v-for="seg in ride.segments" :key="seg.id" class="rounded bg-emerald-50 px-2 py-0.5 font-semibold text-emerald-800">
                        {{ seg.from_stop?.name }} → {{ seg.to_stop?.name }}: {{ seg.available_seats }}/{{ seg.total_seats }} seats ({{ seg.distance }} km)
                      </span>
                    </div>
                  </div>

                  <div
                    v-if="ride.status === 'scheduled'"
                    class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-2.5"
                  >
                    <div class="flex items-center gap-1.5">
                      <span class="text-[11px] font-semibold text-slate-500">Switch Driver:</span>
                      <select
                        :value="ride.ride_driver_id || ''"
                        @change="handleQuickSwitchRideDriver(ride, $event.target.value)"
                        class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 outline-none focus:border-sky-500"
                      >
                        <option value="">{{ auth.user?.name }} (You)</option>
                        <option v-for="drv in rideDrivers" :key="drv.id" :value="drv.id">
                          {{ drv.name }}
                        </option>
                      </select>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                      <button
                        type="button"
                        @click="startEditRide(ride)"
                        class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-white px-2.5 py-1 text-[11px] font-bold text-sky-700 hover:bg-sky-50 cursor-pointer"
                      >
                        <Pencil class="h-3 w-3" /> Edit
                      </button>

                      <button
                        v-if="confirmingRideCancelId !== ride.id"
                        type="button"
                        @click="openRideCancelForm(ride)"
                        class="rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50 cursor-pointer"
                      >
                        Cancel Ride
                      </button>
                    </div>
                  </div>

                  <!-- Driver Direct Ride Cancellation Form (No Admin Approval Required) -->
                  <form
                    v-if="ride.status === 'scheduled' && confirmingRideCancelId === ride.id"
                    @submit.prevent="handleSubmitRideCancelRequest(ride.id)"
                    class="mt-3 rounded-xl border border-rose-200 bg-white p-3 space-y-2.5"
                  >
                    <p class="text-[11px] font-bold text-rose-800">
                      Cancel Ride Directly (Passengers will be notified immediately)
                    </p>
                    <div>
                      <label class="block text-[11px] font-semibold text-slate-700">Select Reason *</label>
                      <select
                        v-model="driverCancelReason"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                      >
                        <option v-for="reason in DRIVER_CANCEL_REASONS" :key="reason" :value="reason">
                          {{ reason }}
                        </option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-[11px] font-semibold text-slate-700">
                        Write Reason Details {{ driverCancelReason === 'Other' ? '*' : '(optional)' }}
                      </label>
                      <textarea
                        v-model="driverCancelNote"
                        rows="2"
                        :required="driverCancelReason === 'Other'"
                        placeholder="Write cancellation reason for passengers..."
                        class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                      />
                    </div>
                    <div class="flex justify-end gap-2">
                      <button
                        type="button"
                        @click="confirmingRideCancelId = null"
                        class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                      >
                        Keep Ride
                      </button>
                      <button
                        type="submit"
                        :disabled="submitting"
                        class="rounded-lg bg-rose-600 px-3 py-1 text-[11px] font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                      >
                        {{ submitting ? 'Cancelling...' : 'Confirm Cancel Ride' }}
                      </button>
                    </div>
                  </form>
                </div>
              </div>
            </div>

            <div ref="incomingRequestsSectionRef" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
              <div class="flex items-center gap-2">
                <ClipboardList class="h-4 w-4 text-sky-600" />
                <h3 class="text-base font-bold text-slate-900">
                  Incoming Booking Requests ({{ dashboard.incoming_requests.length }})
                </h3>
              </div>

              <div v-if="!dashboard.incoming_requests.length" class="mt-4 text-xs text-slate-400">
                No passengers have requested your rides yet.
              </div>

              <div v-else class="mt-4 space-y-3">
                <div
                  v-for="booking in dashboard.incoming_requests"
                  :key="booking.id"
                  class="rounded-xl border border-slate-200 bg-slate-50 p-4"
                >
                  <div class="flex items-start justify-between gap-2">
                    <div>
                      <div class="flex items-center gap-2">
                        <span class="text-sm font-bold text-slate-900">{{ booking.passenger_name }}</span>
                        <span
                          class="rounded-full px-2 py-0.5 text-[10px] font-bold capitalize"
                          :class="statusPillClasses(booking.status)"
                        >
                          {{ booking.status }}
                        </span>
                      </div>
                      <p v-if="booking.ride" class="mt-0.5 text-xs text-slate-600">
                        <MapPin class="inline h-3.5 w-3.5 text-sky-600" />
                        {{ booking.ride.origin_city }} → {{ booking.ride.destination_city }} ({{ booking.ride.journey_date }})
                      </p>
                      <p v-if="booking.pickup_note" class="mt-1 text-xs italic text-slate-500">
                        "{{ booking.pickup_note }}"
                      </p>
                      <p
                        v-if="booking.status === 'cancelled'"
                        class="mt-1 text-[11px] font-semibold text-rose-700"
                      >
                        {{
                          booking.cancelled_by === 'passenger'
                            ? 'Cancelled by passenger'
                            : booking.cancelled_by === 'admin'
                              ? 'Cancelled by admin'
                              : 'Cancelled by driver'
                        }}
                        <template v-if="booking.cancellation_reason">
                          — {{ booking.cancellation_reason }}
                        </template>
                        <template v-if="booking.cancellation_note">
                          ({{ booking.cancellation_note }})
                        </template>
                      </p>
                    </div>
                    <div class="text-right text-xs">
                      <p class="text-sm font-extrabold text-slate-900">₹{{ Number(booking.total_price).toFixed(0) }}</p>
                      <p class="text-slate-500">{{ booking.seats_requested }} seat(s)</p>
                    </div>
                  </div>

                  <div v-if="booking.status === 'pending'" class="mt-3 flex justify-end gap-2">
                    <button
                      type="button"
                      @click="handleBookingDecision(booking.id, 'rejected')"
                      class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                    >
                      <X class="h-3.5 w-3.5" /> Reject
                    </button>
                    <button
                      type="button"
                      @click="handleBookingDecision(booking.id, 'accepted')"
                      class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 cursor-pointer"
                    >
                      <Check class="h-3.5 w-3.5" /> Accept
                    </button>
                  </div>

                  <div v-if="booking.status === 'accepted'" class="mt-3">
                    <div class="flex flex-wrap items-center gap-2">
                      <button
                        type="button"
                        @click="openDriverChatId = openDriverChatId === booking.id ? null : booking.id"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-white px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-50 cursor-pointer"
                      >
                        <MessageSquare class="h-3.5 w-3.5" />
                        {{ openDriverChatId === booking.id ? 'Hide Chat' : 'Chat with Passenger' }}
                      </button>

                      <span
                        v-if="booking.cancellation_status === 'pending_admin'"
                        class="rounded-lg bg-amber-100 px-2.5 py-1.5 text-[11px] font-bold text-amber-800"
                      >
                        Cancel Pending Admin Approval
                      </span>
                      <span
                        v-else-if="booking.cancellation_status === 'rejected'"
                        class="rounded-lg bg-rose-100 px-2.5 py-1.5 text-[11px] font-bold text-rose-800"
                      >
                        Cancel Rejected
                      </span>
                      <button
                        v-if="booking.cancellation_status !== 'pending_admin' && confirmingDriverBookingCancelId !== booking.id"
                        type="button"
                        @click="openDriverBookingCancelForm(booking)"
                        class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                      >
                        Request Cancellation
                      </button>
                    </div>

                    <p
                      v-if="booking.cancellation_status === 'pending_admin' && booking.cancellation_reason"
                      class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] text-amber-900"
                    >
                      <strong>Pending Reason:</strong> {{ booking.cancellation_reason }}
                      <template v-if="booking.cancellation_note"> — {{ booking.cancellation_note }}</template>
                    </p>
                    <p
                      v-else-if="booking.cancellation_status === 'rejected' && booking.admin_cancellation_note"
                      class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] text-rose-800"
                    >
                      <strong>Admin Note:</strong> {{ booking.admin_cancellation_note }}
                    </p>

                    <!-- Individual Passenger Cancellation Request Form (Goes to Admin for Approval) -->
                    <form
                      v-if="confirmingDriverBookingCancelId === booking.id"
                      @submit.prevent="handleSubmitDriverBookingCancelRequest(booking.id)"
                      class="mt-3 rounded-xl border border-rose-200 bg-white p-3 space-y-2.5"
                    >
                      <p class="text-[11px] font-bold text-rose-800">
                        Request Passenger Cancellation for {{ booking.passenger_name }} (Requires Admin Approval)
                      </p>
                      <div>
                        <label class="block text-[11px] font-semibold text-slate-700">Select Reason *</label>
                        <select
                          v-model="driverPassengerCancelReason"
                          class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                        >
                          <option v-for="r in DRIVER_PASSENGER_CANCEL_REASONS" :key="r" :value="r">{{ r }}</option>
                        </select>
                      </div>
                      <div>
                        <label class="block text-[11px] font-semibold text-slate-700">
                          Details {{ driverPassengerCancelReason === 'Other' ? '*' : '(optional)' }}
                        </label>
                        <textarea
                          v-model="driverPassengerCancelNote"
                          rows="2"
                          :required="driverPassengerCancelReason === 'Other'"
                          placeholder="Explain why this passenger needs to be cancelled..."
                          class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs outline-none focus:border-rose-500"
                        />
                      </div>
                      <div class="flex justify-end gap-2">
                        <button
                          type="button"
                          @click="confirmingDriverBookingCancelId = null"
                          class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                        >
                          Keep Passenger
                        </button>
                        <button
                          type="submit"
                          :disabled="submitting"
                          class="rounded-lg bg-rose-600 px-3 py-1 text-[11px] font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                        >
                          {{ submitting ? 'Sending...' : 'Send to Admin' }}
                        </button>
                      </div>
                    </form>

                    <div v-if="openDriverChatId === booking.id" class="mt-3">
                      <BookingChat
                        :booking-id="booking.id"
                        :partner-name="booking.passenger_name"
                        title="Chat with Passenger"
                      />
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>

      <!-- TAB 3: MY BOOKINGS (PASSENGER MODE) -->
      <div
        v-if="activeTab === 'bookings'"
        ref="bookingsSectionRef"
        class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs"
      >
        <div class="flex items-center justify-between">
          <h2 class="text-lg font-bold text-slate-900">My Booked Rides (Passenger)</h2>
          <RouterLink to="/" class="text-xs font-bold text-sky-600 hover:underline">
            Find More Rides →
          </RouterLink>
        </div>

        <div v-if="!dashboard.my_bookings.length" class="mt-6 rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
          You have not booked any rides yet. Search rides on the home page to book seats!
        </div>

        <div v-else class="mt-4 space-y-3">
          <div
            v-for="booking in dashboard.my_bookings"
            :key="booking.id"
            class="rounded-xl border border-slate-200 bg-slate-50 p-4"
          >
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <RouterLink
                    :to="`/rides/${booking.ride_id}`"
                    class="text-sm font-bold text-slate-900 hover:text-sky-700"
                  >
                    {{ booking.ride?.origin_city }} → {{ booking.ride?.destination_city }}
                  </RouterLink>
                  <span
                    class="rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize"
                    :class="statusPillClasses(booking.status)"
                  >
                    {{ booking.status }}
                  </span>
                  <span
                    v-if="booking.ride?.status === 'cancelled'"
                    class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800"
                  >
                    Ride Cancelled by Driver
                  </span>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                  {{ booking.ride?.journey_date }} at {{ booking.ride?.departure_time }} ·
                  Driving: {{ booking.ride?.driving_driver_name || booking.driver?.name }}
                  <template v-if="booking.ride?.driving_driver_phone || booking.driver?.phone">
                    ({{ booking.ride?.driving_driver_phone || booking.driver?.phone }})
                  </template>
                </p>
                <p
                  v-if="booking.status === 'cancelled'"
                  class="mt-1 text-[11px] font-semibold text-rose-700"
                >
                  {{
                    booking.cancelled_by === 'driver'
                      ? 'Cancelled by driver — this ride is no longer active.'
                      : booking.cancelled_by === 'admin'
                        ? 'Cancelled by admin.'
                        : 'Cancelled by you (direct cancellation).'
                  }}
                  <template v-if="booking.cancellation_reason">
                    Reason: {{ booking.cancellation_reason }}
                  </template>
                  <template v-if="booking.cancellation_note">
                    ({{ booking.cancellation_note }})
                  </template>
                </p>
              </div>

              <div class="flex flex-wrap items-center gap-2.5">
                <div class="text-right">
                  <p class="text-base font-extrabold text-slate-900">₹{{ Number(booking.total_price).toFixed(0) }}</p>
                  <p class="text-xs text-slate-500">{{ booking.seats_requested }} seat(s)</p>
                </div>

                <button
                  v-if="['pending', 'accepted'].includes(booking.status) && confirmingPassengerCancelId !== booking.id"
                  type="button"
                  @click="openPassengerCancelForm(booking)"
                  class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-700 hover:bg-rose-50 cursor-pointer"
                >
                  Cancel Booking
                </button>

                <button
                  v-if="booking.status === 'accepted'"
                  type="button"
                  @click="openPassengerChatId = openPassengerChatId === booking.id ? null : booking.id"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-white px-3 py-1.5 text-xs font-bold text-sky-700 hover:bg-sky-50 cursor-pointer"
                >
                  <MessageSquare class="h-3.5 w-3.5" />
                  {{ openPassengerChatId === booking.id ? 'Hide Chat' : 'Live Chat' }}
                </button>
              </div>
            </div>

            <!-- Passenger Direct Cancellation Reason Dropdown Form (No Admin Approval) -->
            <form
              v-if="['pending', 'accepted'].includes(booking.status) && confirmingPassengerCancelId === booking.id"
              @submit.prevent="handleCancelMyBooking(booking.id)"
              class="mt-3 rounded-xl border border-rose-200 bg-white p-3.5 space-y-2.5"
            >
              <p class="text-xs font-bold text-rose-800">
                Direct Booking Cancellation (Immediate — No Admin Approval Required)
              </p>
              <div class="grid gap-2.5 sm:grid-cols-2">
                <div>
                  <label class="block text-[11px] font-semibold text-slate-700">Cancellation Reason *</label>
                  <select
                    v-model="passengerCancelReason"
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs outline-none focus:border-rose-500"
                  >
                    <option v-for="reason in PASSENGER_CANCEL_REASONS" :key="reason" :value="reason">
                      {{ reason }}
                    </option>
                  </select>
                </div>
                <div>
                  <label class="block text-[11px] font-semibold text-slate-700">
                    Additional Details {{ passengerCancelReason === 'Other' ? '*' : '(optional)' }}
                  </label>
                  <input
                    v-model="passengerCancelNote"
                    type="text"
                    :required="passengerCancelReason === 'Other'"
                    placeholder="Write reason details..."
                    class="mt-1 w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs outline-none focus:border-rose-500"
                  />
                </div>
              </div>
              <div class="flex justify-end gap-2">
                <button
                  type="button"
                  @click="confirmingPassengerCancelId = null"
                  class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 cursor-pointer"
                >
                  Keep Booking
                </button>
                <button
                  type="submit"
                  :disabled="submitting"
                  class="rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-rose-700 disabled:opacity-60 cursor-pointer"
                >
                  {{ submitting ? 'Cancelling...' : 'Confirm Direct Cancel' }}
                </button>
              </div>
            </form>

            <div v-if="booking.status === 'accepted' && openPassengerChatId === booking.id" class="mt-3">
              <BookingChat
                :booking-id="booking.id"
                :partner-name="booking.driver?.name || 'Driver'"
                title="Real-Time Chat with Driver"
              />
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 4: PROFILE -->
      <form
        v-if="activeTab === 'profile'"
        @submit.prevent="handleSaveProfile"
        class="mt-6 max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4"
      >
        <h2 class="text-lg font-bold text-slate-900">Your Profile</h2>

        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="block text-xs font-semibold text-slate-700">Full Name *</label>
            <input v-model="profileForm.name" type="text" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500" />
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700">Phone</label>
            <input v-model="profileForm.phone" type="tel" placeholder="+91 98200 12345" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500" />
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Driver License Number (optional)</label>
          <input v-model="profileForm.license_number" type="text" placeholder="MH12-2022-8899" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500" />
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Bio / Travel Preferences</label>
          <textarea v-model="profileForm.bio" rows="3" placeholder="Music friendly, non-smoking, highway commuter..." class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500" />
        </div>

        <button
          type="submit"
          :disabled="submitting"
          class="rounded-xl bg-sky-600 px-6 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-sky-700 disabled:opacity-60 cursor-pointer"
        >
          {{ submitting ? 'Saving...' : 'Save Profile' }}
        </button>
      </form>
    </template>
  </div>
</template>
