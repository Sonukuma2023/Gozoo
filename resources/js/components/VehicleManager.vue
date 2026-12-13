<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import {
  CheckCircle2,
  Eye,
  FileText,
  Image as ImageIcon,
  Pencil,
  Trash2,
  Upload,
} from 'lucide-vue-next'
import api from '../services/api'
import SearchableSelect from './SearchableSelect.vue'
import VehicleIcon from './VehicleIcon.vue'
import {
  DRIVER_VEHICLE_TYPES,
  formatVehicleType,
  normalizeVehicleType,
  vehicleTypeBadgeClasses,
} from '../constants/vehicles'

const props = defineProps({
  vehicles: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['changed', 'publish-ride', 'feedback'])

const currentYear = new Date().getFullYear()
const defaultYears = Array.from({ length: currentYear + 1 - 1990 + 1 }, (_, i) => currentYear + 1 - i)
const defaultColors = [
  'White',
  'Silver',
  'Black',
  'Grey',
  'Red',
  'Blue',
  'Brown',
  'Green',
  'Yellow',
  'Orange',
  'Beige',
  'Other',
]

const catalogTypes = ref([])
const yearsList = ref(defaultYears)
const colorsList = ref(defaultColors)

const makesList = ref([])
const modelsList = ref([])
const loadingMakes = ref(false)
const loadingModels = ref(false)
const submitting = ref(false)
const editingVehicleId = ref(null)
const formRef = ref(null)

const rcFileInputRef = ref(null)
const imageFileInputRef = ref(null)
const rcFile = ref(null)
const imageFile = ref(null)
const imagePreviewUrl = ref('')
const existingImageUrl = ref('')
const existingHasRc = ref(false)

const fieldErrors = ref({})

const form = reactive({
  vehicle_type: 'car',
  vehicle_make_id: '',
  custom_make: '',
  vehicle_model_id: '',
  custom_model: '',
  manufacturing_year: currentYear,
  vehicle_color: 'White',
  registration_number: '',
  fuel_type: 'Petrol',
  total_seats: 5,
  available_passenger_seats: 4,
  bike_type: 'Commuter',
  engine_capacity: 125,
  body_type: 'Open',
  number_of_wheels: 4,
  axle_count: 2,
  gross_vehicle_weight: 16000,
  load_capacity: 1000,
})

const activeTypeMeta = computed(() => {
  return (
    catalogTypes.value.find((t) => t.value === form.vehicle_type) ||
    DRIVER_VEHICLE_TYPES.find((t) => t.value === form.vehicle_type) ||
    DRIVER_VEHICLE_TYPES[0]
  )
})

const fuelTypeOptions = computed(() => {
  if (activeTypeMeta.value?.fuel_types?.length) {
    return activeTypeMeta.value.fuel_types
  }
  switch (form.vehicle_type) {
    case 'bike':
      return ['Petrol', 'Electric']
    case 'minitruck':
      return ['Diesel', 'Petrol', 'CNG', 'Electric']
    case 'bigtruck':
      return ['Diesel', 'CNG', 'Electric']
    case 'car':
    default:
      return ['Petrol', 'Diesel', 'CNG', 'Electric', 'Hybrid']
  }
})

const bikeTypeOptions = computed(() => {
  return (
    activeTypeMeta.value?.bike_types || ['Commuter', 'Sports', 'Cruiser', 'Scooter', 'Electric']
  )
})

const bodyTypeOptions = computed(() => {
  if (activeTypeMeta.value?.body_types?.length) {
    return activeTypeMeta.value.body_types
  }
  return form.vehicle_type === 'bigtruck'
    ? ['Container', 'Trailer', 'Open', 'Flatbed', 'Tanker']
    : ['Open', 'Closed', 'Container']
})

const makeLabel = computed(() => (form.vehicle_type === 'bike' ? 'Bike Brand *' : 'Vehicle Make *'))
const modelLabel = computed(() => (form.vehicle_type === 'bike' ? 'Bike Model *' : 'Vehicle Model *'))
const colorLabel = computed(() => (form.vehicle_type === 'bike' ? 'Bike Color *' : 'Vehicle Color *'))
const imageLabel = computed(() =>
  form.vehicle_type === 'bike' ? 'Bike Image Upload' : 'Vehicle Image Upload'
)

const isCustomMake = computed(() => form.vehicle_make_id === 'other')
const isCustomModel = computed(() => form.vehicle_model_id === 'other')

const resolvedPreviewMake = computed(() => {
  if (isCustomMake.value) return form.custom_make.trim() || 'Custom Make'
  const found = makesList.value.find((m) => String(m.id) === String(form.vehicle_make_id))
  return found?.name || 'Select Make'
})

const resolvedPreviewModel = computed(() => {
  if (isCustomModel.value) return form.custom_model.trim() || 'Custom Model'
  const found = modelsList.value.find((m) => String(m.id) === String(form.vehicle_model_id))
  return found?.name || 'Select Model'
})

const previewPhotoUrl = computed(() => imagePreviewUrl.value || existingImageUrl.value || '')

function clearPreviewUrl() {
  if (imagePreviewUrl.value) {
    URL.revokeObjectURL(imagePreviewUrl.value)
    imagePreviewUrl.value = ''
  }
}

function resetTypeDefaults(type) {
  fieldErrors.value = {}
  if (type === 'car') {
    form.fuel_type = 'Petrol'
    form.total_seats = 5
    form.available_passenger_seats = 4
  } else if (type === 'bike') {
    form.fuel_type = 'Petrol'
    form.bike_type = 'Commuter'
    form.engine_capacity = 125
  } else if (type === 'minitruck') {
    form.fuel_type = 'Diesel'
    form.body_type = 'Open'
    form.load_capacity = 1000
    form.number_of_wheels = 4
  } else if (type === 'bigtruck') {
    form.fuel_type = 'Diesel'
    form.body_type = 'Container'
    form.number_of_wheels = 10
    form.axle_count = 3
    form.gross_vehicle_weight = 28000
    form.load_capacity = 18000
  }
}

async function fetchCatalogTypes() {
  try {
    const { data } = await api.get('/vehicle-types')
    catalogTypes.value = data.vehicle_types || []
    if (data.years?.length) yearsList.value = data.years
    if (data.colors?.length) colorsList.value = data.colors
  } catch {
    // Fallback defaults already configured
  }
}

async function fetchMakes(vehicleType) {
  loadingMakes.value = true
  makesList.value = []
  try {
    const { data } = await api.get('/vehicle-makes', {
      params: { vehicle_type: vehicleType },
    })
    makesList.value = data.makes || []
  } catch {
    makesList.value = []
  } finally {
    loadingMakes.value = false
  }
}

async function fetchModels(vehicleType, makeId) {
  if (!makeId || makeId === 'other') {
    modelsList.value = []
    return
  }
  loadingModels.value = true
  modelsList.value = []
  try {
    const { data } = await api.get('/vehicle-models', {
      params: {
        vehicle_type: vehicleType,
        vehicle_make_id: makeId,
      },
    })
    modelsList.value = data.models || []
  } catch {
    modelsList.value = []
  } finally {
    loadingModels.value = false
  }
}

async function onVehicleTypeChange(newType) {
  if (form.vehicle_type === newType && makesList.value.length > 0) return
  form.vehicle_type = newType
  form.vehicle_make_id = ''
  form.custom_make = ''
  form.vehicle_model_id = ''
  form.custom_model = ''
  modelsList.value = []
  resetTypeDefaults(newType)
  await fetchMakes(newType)
}

async function onMakeChange(newMakeId) {
  form.vehicle_make_id = newMakeId
  form.custom_make = ''
  form.vehicle_model_id = ''
  form.custom_model = ''
  modelsList.value = []
  delete fieldErrors.value.vehicle_make_id
  delete fieldErrors.value.custom_make
  delete fieldErrors.value.vehicle_model_id
  delete fieldErrors.value.custom_model

  if (newMakeId === 'other') {
    form.vehicle_model_id = 'other'
    return
  }

  if (newMakeId) {
    await fetchModels(form.vehicle_type, newMakeId)
  }
}

function onModelChange(newModelId) {
  form.vehicle_model_id = newModelId
  if (newModelId !== 'other') {
    form.custom_model = ''
  }
  delete fieldErrors.value.vehicle_model_id
  delete fieldErrors.value.custom_model
}

function onRcFileSelected(event) {
  const file = event.target.files?.[0] || null
  rcFile.value = file
  delete fieldErrors.value.rc_document
}

function onImageFileSelected(event) {
  const file = event.target.files?.[0] || null
  clearPreviewUrl()
  imageFile.value = file
  if (file) {
    imagePreviewUrl.value = URL.createObjectURL(file)
  }
  delete fieldErrors.value.vehicle_image
}

function resetForm() {
  editingVehicleId.value = null
  form.vehicle_type = 'car'
  form.vehicle_make_id = ''
  form.custom_make = ''
  form.vehicle_model_id = ''
  form.custom_model = ''
  form.manufacturing_year = currentYear
  form.vehicle_color = 'White'
  form.registration_number = ''
  resetTypeDefaults('car')
  rcFile.value = null
  imageFile.value = null
  existingImageUrl.value = ''
  existingHasRc.value = false
  clearPreviewUrl()
  if (rcFileInputRef.value) rcFileInputRef.value.value = ''
  if (imageFileInputRef.value) imageFileInputRef.value.value = ''
  fetchMakes('car')
}

async function startEditVehicle(vehicle) {
  const type = normalizeVehicleType(vehicle.vehicle_type)
  editingVehicleId.value = vehicle.id
  fieldErrors.value = {}
  form.vehicle_type = type
  resetTypeDefaults(type)

  await fetchMakes(type)

  if (vehicle.vehicle_make_id) {
    form.vehicle_make_id = vehicle.vehicle_make_id
    form.custom_make = ''
    await fetchModels(type, vehicle.vehicle_make_id)
  } else {
    const matchedMake = makesList.value.find(
      (m) => m.name.toLowerCase() === String(vehicle.make || '').toLowerCase()
    )
    if (matchedMake) {
      form.vehicle_make_id = matchedMake.id
      form.custom_make = ''
      await fetchModels(type, matchedMake.id)
    } else {
      form.vehicle_make_id = 'other'
      form.custom_make = vehicle.custom_make || vehicle.make || ''
      modelsList.value = []
    }
  }

  if (vehicle.vehicle_model_id && form.vehicle_make_id !== 'other') {
    form.vehicle_model_id = vehicle.vehicle_model_id
    form.custom_model = ''
  } else if (form.vehicle_make_id !== 'other') {
    const matchedModel = modelsList.value.find(
      (m) => m.name.toLowerCase() === String(vehicle.model || '').toLowerCase()
    )
    if (matchedModel) {
      form.vehicle_model_id = matchedModel.id
      form.custom_model = ''
    } else {
      form.vehicle_model_id = 'other'
      form.custom_model = vehicle.custom_model || vehicle.model || ''
    }
  } else {
    form.vehicle_model_id = 'other'
    form.custom_model = vehicle.custom_model || vehicle.model || ''
  }

  form.manufacturing_year = vehicle.year || currentYear
  form.vehicle_color = vehicle.color || 'White'
  form.registration_number = vehicle.plate_number || ''
  form.fuel_type = vehicle.fuel_type || fuelTypeOptions.value[0]

  if (type === 'car') {
    form.total_seats = vehicle.total_seats || Math.max(vehicle.seats || 4, 4)
    form.available_passenger_seats = vehicle.available_passenger_seats || vehicle.seats || 4
  } else if (type === 'bike') {
    form.bike_type = vehicle.bike_type || 'Commuter'
    form.engine_capacity = vehicle.engine_capacity ?? 125
  } else if (type === 'minitruck') {
    form.body_type = vehicle.body_type || 'Open'
    form.load_capacity = vehicle.load_capacity || 1000
    form.number_of_wheels = vehicle.number_of_wheels || 4
  } else if (type === 'bigtruck') {
    form.body_type = vehicle.body_type || 'Container'
    form.number_of_wheels = vehicle.number_of_wheels || 10
    form.axle_count = vehicle.axle_count || 3
    form.gross_vehicle_weight = vehicle.gross_vehicle_weight || 28000
    form.load_capacity = vehicle.load_capacity || 18000
  }

  rcFile.value = null
  imageFile.value = null
  clearPreviewUrl()
  existingImageUrl.value = vehicle.vehicle_image_url || ''
  existingHasRc.value = Boolean(vehicle.has_rc_document)
  if (rcFileInputRef.value) rcFileInputRef.value.value = ''
  if (imageFileInputRef.value) imageFileInputRef.value.value = ''

  formRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function validateClientSide() {
  const errors = {}

  if (!form.vehicle_make_id) {
    errors.vehicle_make_id = ['Please select a manufacturer or choose Other.']
  } else if (isCustomMake.value && !form.custom_make.trim()) {
    errors.custom_make = ['Please enter the custom manufacturer name.']
  }

  if (!form.vehicle_model_id) {
    errors.vehicle_model_id = ['Please select a model or choose Other.']
  } else if (isCustomModel.value && !form.custom_model.trim()) {
    errors.custom_model = ['Please enter the custom model name.']
  }

  if (!form.manufacturing_year || form.manufacturing_year < 1990 || form.manufacturing_year > currentYear + 1) {
    errors.manufacturing_year = ['Please select a valid manufacturing year.']
  }

  if (!form.registration_number.trim() || form.registration_number.trim().length < 4) {
    errors.registration_number = ['Please enter a valid registration number.']
  }

  if (form.vehicle_type === 'car') {
    if (!form.total_seats || form.total_seats < 1 || form.total_seats > 12) {
      errors.total_seats = ['Total seats must be between 1 and 12.']
    }
    if (!form.available_passenger_seats || form.available_passenger_seats < 1 || form.available_passenger_seats > 8) {
      errors.available_passenger_seats = ['Available passenger seats must be between 1 and 8.']
    } else if (Number(form.available_passenger_seats) > Number(form.total_seats)) {
      errors.available_passenger_seats = ['Available passenger seats cannot exceed total seats.']
    }
  } else if (form.vehicle_type === 'bike') {
    if (!form.bike_type) {
      errors.bike_type = ['Please select a bike type.']
    }
    if (form.fuel_type === 'Petrol' && (!form.engine_capacity || form.engine_capacity < 49)) {
      errors.engine_capacity = ['Engine capacity (CC) is required for petrol bikes (min 49 CC).']
    }
  } else if (form.vehicle_type === 'minitruck') {
    if (!form.body_type) errors.body_type = ['Please select a body type.']
    if (!form.load_capacity || Number(form.load_capacity) <= 0) {
      errors.load_capacity = ['Load capacity must be greater than 0 KG.']
    }
    if (!form.number_of_wheels || Number(form.number_of_wheels) < 3) {
      errors.number_of_wheels = ['Number of wheels must be at least 3.']
    }
  } else if (form.vehicle_type === 'bigtruck') {
    if (!form.body_type) errors.body_type = ['Please select a truck body type.']
    if (!form.number_of_wheels || Number(form.number_of_wheels) < 6) {
      errors.number_of_wheels = ['Big truck wheels must be at least 6.']
    }
    if (!form.axle_count || Number(form.axle_count) < 2) {
      errors.axle_count = ['Axle count must be at least 2.']
    }
    if (!form.gross_vehicle_weight || Number(form.gross_vehicle_weight) <= 0) {
      errors.gross_vehicle_weight = ['Gross vehicle weight must be greater than zero.']
    }
    if (!form.load_capacity || Number(form.load_capacity) <= 0) {
      errors.load_capacity = ['Load capacity must be a positive number.']
    }
  }

  fieldErrors.value = errors
  return Object.keys(errors).length === 0
}

function buildFormData() {
  const fd = new FormData()
  fd.append('vehicle_type', form.vehicle_type)

  if (isCustomMake.value) {
    fd.append('vehicle_make_id', 'other')
    fd.append('custom_make', form.custom_make.trim())
  } else {
    fd.append('vehicle_make_id', String(form.vehicle_make_id))
  }

  if (isCustomModel.value) {
    fd.append('vehicle_model_id', 'other')
    fd.append('custom_model', form.custom_model.trim())
  } else {
    fd.append('vehicle_model_id', String(form.vehicle_model_id))
  }

  fd.append('manufacturing_year', String(form.manufacturing_year))
  fd.append('vehicle_color', form.vehicle_color)
  fd.append('registration_number', form.registration_number.trim().toUpperCase())
  fd.append('fuel_type', form.fuel_type)

  if (form.vehicle_type === 'car') {
    fd.append('total_seats', String(form.total_seats))
    fd.append('available_passenger_seats', String(form.available_passenger_seats))
  } else if (form.vehicle_type === 'bike') {
    fd.append('bike_type', form.bike_type)
    if (form.engine_capacity !== '' && form.engine_capacity != null) {
      fd.append('engine_capacity', String(form.engine_capacity))
    }
  } else if (form.vehicle_type === 'minitruck') {
    fd.append('body_type', form.body_type)
    fd.append('load_capacity', String(form.load_capacity))
    fd.append('number_of_wheels', String(form.number_of_wheels))
  } else if (form.vehicle_type === 'bigtruck') {
    fd.append('body_type', form.body_type)
    fd.append('number_of_wheels', String(form.number_of_wheels))
    fd.append('axle_count', String(form.axle_count))
    fd.append('gross_vehicle_weight', String(form.gross_vehicle_weight))
    fd.append('load_capacity', String(form.load_capacity))
  }

  if (rcFile.value) {
    fd.append('rc_document', rcFile.value)
  }
  if (imageFile.value) {
    fd.append('vehicle_image', imageFile.value)
  }

  if (editingVehicleId.value) {
    fd.append('_method', 'PUT')
  }

  return fd
}

async function handleSubmit() {
  emit('feedback', { success: '', error: '' })
  if (!validateClientSide()) {
    emit('feedback', { success: '', error: 'Please fix the highlighted vehicle fields.' })
    return
  }

  submitting.value = true
  try {
    const formData = buildFormData()
    const url = editingVehicleId.value
      ? `/vehicles/${editingVehicleId.value}`
      : '/vehicles'

    const { data } = await api.post(url, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })

    const msg =
      data.message ||
      (editingVehicleId.value ? 'Vehicle updated successfully.' : 'Vehicle registered successfully!')
    resetForm()
    emit('feedback', { success: msg, error: '' })
    emit('changed')
  } catch (err) {
    const serverErrors = err.response?.data?.errors || {}
    fieldErrors.value = serverErrors
    emit('feedback', {
      success: '',
      error: err.response?.data?.message || 'Unable to save vehicle details.',
    })
  } finally {
    submitting.value = false
  }
}

async function handleDelete(vehicleId) {
  emit('feedback', { success: '', error: '' })
  try {
    await api.delete(`/vehicles/${vehicleId}`)
    if (editingVehicleId.value === vehicleId) {
      resetForm()
    }
    emit('feedback', { success: 'Vehicle removed.', error: '' })
    emit('changed')
  } catch (err) {
    emit('feedback', {
      success: '',
      error: err.response?.data?.message || 'Could not remove vehicle.',
    })
  }
}

async function openRcDocument(vehicleId) {
  try {
    const response = await api.get(`/vehicles/${vehicleId}/rc-document`, {
      responseType: 'blob',
    })
    const blobUrl = URL.createObjectURL(response.data)
    window.open(blobUrl, '_blank', 'noopener,noreferrer')
    setTimeout(() => URL.revokeObjectURL(blobUrl), 60000)
  } catch (err) {
    emit('feedback', {
      success: '',
      error: err.response?.data?.message || 'Unable to open RC document.',
    })
  }
}

function getFieldError(field) {
  const err = fieldErrors.value?.[field]
  return Array.isArray(err) ? err[0] : err || ''
}

onMounted(async () => {
  await Promise.all([fetchCatalogTypes(), fetchMakes(form.vehicle_type)])
})

onUnmounted(() => {
  clearPreviewUrl()
})
</script>

<template>
  <div class="mt-6 grid gap-6 lg:grid-cols-12">
    <!-- Add / Edit Vehicle Form -->
    <form
      ref="formRef"
      @submit.prevent="handleSubmit"
      class="lg:col-span-6 rounded-2xl border bg-white p-6 shadow-xs space-y-4"
      :class="editingVehicleId ? 'border-sky-400 ring-2 ring-sky-500/15' : 'border-slate-200'"
    >
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 class="text-lg font-bold text-slate-900">
            {{ editingVehicleId ? 'Edit Vehicle Details' : 'Add Your Vehicle' }}
          </h2>
          <p class="text-xs text-slate-500">
            Select your vehicle type to load its manufacturers, models, and specifications.
          </p>
        </div>

        <button
          v-if="editingVehicleId"
          type="button"
          @click="resetForm"
          class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 cursor-pointer"
        >
          Cancel Edit
        </button>
      </div>

      <!-- 4 Vehicle Types Selector -->
      <div>
        <label class="mb-2 block text-xs font-semibold text-slate-700">Vehicle Type *</label>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
          <button
            v-for="vt in DRIVER_VEHICLE_TYPES"
            :key="vt.value"
            type="button"
            @click="onVehicleTypeChange(vt.value)"
            class="relative flex flex-col items-center justify-center gap-1.5 rounded-2xl border-2 p-3 text-center transition cursor-pointer"
            :class="
              form.vehicle_type === vt.value
                ? 'border-sky-600 bg-sky-50 text-sky-900 shadow-xs'
                : 'border-slate-200 bg-slate-50/70 text-slate-700 hover:border-sky-300 hover:bg-white'
            "
          >
            <VehicleIcon :type="vt.value" size-class="h-6 w-6 text-sky-600" />
            <span class="text-xs font-bold">{{ vt.label }}</span>
            <CheckCircle2
              v-if="form.vehicle_type === vt.value"
              class="absolute top-1.5 right-1.5 h-3.5 w-3.5 text-sky-600"
            />
          </button>
        </div>
      </div>

      <!-- Searchable Make & Model Dropdowns -->
      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-700">{{ makeLabel }}</label>
          <SearchableSelect
            :model-value="form.vehicle_make_id"
            :options="makesList"
            :loading="loadingMakes"
            placeholder="Select manufacturer..."
            search-placeholder="Search brand..."
            :error="getFieldError('vehicle_make_id')"
            @change="onMakeChange"
          />
          <p v-if="getFieldError('vehicle_make_id')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('vehicle_make_id') }}
          </p>
        </div>

        <div>
          <label class="mb-1 block text-xs font-semibold text-slate-700">{{ modelLabel }}</label>
          <SearchableSelect
            :model-value="form.vehicle_model_id"
            :options="modelsList"
            :loading="loadingModels"
            :disabled="!form.vehicle_make_id"
            :placeholder="form.vehicle_make_id ? 'Select model...' : 'Select make first'"
            search-placeholder="Search model..."
            :error="getFieldError('vehicle_model_id')"
            @change="onModelChange"
          />
          <p v-if="getFieldError('vehicle_model_id')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('vehicle_model_id') }}
          </p>
        </div>
      </div>

      <!-- Conditional Custom Make & Model Inputs ("Other") -->
      <div v-if="isCustomMake || isCustomModel" class="grid gap-3 sm:grid-cols-2">
        <div v-if="isCustomMake">
          <label class="block text-xs font-semibold text-slate-700">Custom Vehicle Make *</label>
          <input
            v-model="form.custom_make"
            type="text"
            placeholder="Enter manufacturer name"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('custom_make')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('custom_make') }}
          </p>
        </div>

        <div v-if="isCustomModel">
          <label class="block text-xs font-semibold text-slate-700">Custom Vehicle Model *</label>
          <input
            v-model="form.custom_model"
            type="text"
            placeholder="Enter model name"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('custom_model')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('custom_model') }}
          </p>
        </div>
      </div>

      <!-- Common Core Fields: Manufacturing Year, Color, Registration Number, Fuel Type -->
      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="block text-xs font-semibold text-slate-700">Manufacturing Year *</label>
          <select
            v-model.number="form.manufacturing_year"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="yr in yearsList" :key="yr" :value="yr">{{ yr }}</option>
          </select>
          <p v-if="getFieldError('manufacturing_year')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('manufacturing_year') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">{{ colorLabel }}</label>
          <select
            v-model="form.vehicle_color"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="clr in colorsList" :key="clr" :value="clr">{{ clr }}</option>
          </select>
          <p v-if="getFieldError('vehicle_color')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('vehicle_color') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Registration Number *</label>
          <input
            v-model="form.registration_number"
            type="text"
            required
            placeholder="MH-02-AB-1234"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('registration_number')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('registration_number') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Fuel Type *</label>
          <select
            v-model="form.fuel_type"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="fuel in fuelTypeOptions" :key="fuel" :value="fuel">{{ fuel }}</option>
          </select>
          <p v-if="getFieldError('fuel_type')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('fuel_type') }}
          </p>
        </div>
      </div>

      <!-- A. Car Specific Fields -->
      <div v-if="form.vehicle_type === 'car'" class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="block text-xs font-semibold text-slate-700">Total Seats *</label>
          <input
            v-model.number="form.total_seats"
            type="number"
            min="1"
            max="12"
            required
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('total_seats')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('total_seats') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Available Passenger Seats *</label>
          <input
            v-model.number="form.available_passenger_seats"
            type="number"
            min="1"
            max="8"
            required
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('available_passenger_seats')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('available_passenger_seats') }}
          </p>
        </div>
      </div>

      <!-- B. Bike Specific Fields -->
      <div v-else-if="form.vehicle_type === 'bike'" class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="block text-xs font-semibold text-slate-700">Bike Type *</label>
          <select
            v-model="form.bike_type"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="bt in bikeTypeOptions" :key="bt" :value="bt">{{ bt }}</option>
          </select>
          <p v-if="getFieldError('bike_type')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('bike_type') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">
            Engine Capacity (CC) {{ form.fuel_type === 'Petrol' ? '*' : '(optional for Electric)' }}
          </label>
          <input
            v-model.number="form.engine_capacity"
            type="number"
            min="0"
            max="2500"
            :required="form.fuel_type === 'Petrol'"
            placeholder="e.g. 125"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('engine_capacity')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('engine_capacity') }}
          </p>
        </div>
      </div>

      <!-- C. Mini Truck Specific Fields -->
      <div v-else-if="form.vehicle_type === 'minitruck'" class="grid gap-3 sm:grid-cols-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700">Body Type *</label>
          <select
            v-model="form.body_type"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="b in bodyTypeOptions" :key="b" :value="b">{{ b }}</option>
          </select>
          <p v-if="getFieldError('body_type')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('body_type') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Load Capacity (KG) *</label>
          <input
            v-model.number="form.load_capacity"
            type="number"
            min="1"
            max="25000"
            required
            placeholder="1000"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('load_capacity')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('load_capacity') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Number of Wheels *</label>
          <input
            v-model.number="form.number_of_wheels"
            type="number"
            min="3"
            max="10"
            required
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('number_of_wheels')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('number_of_wheels') }}
          </p>
        </div>
      </div>

      <!-- D. Big Truck Specific Fields -->
      <div v-else-if="form.vehicle_type === 'bigtruck'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700">Truck Body Type *</label>
          <select
            v-model="form.body_type"
            class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-sky-500"
          >
            <option v-for="b in bodyTypeOptions" :key="b" :value="b">{{ b }}</option>
          </select>
          <p v-if="getFieldError('body_type')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('body_type') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Number of Wheels *</label>
          <input
            v-model.number="form.number_of_wheels"
            type="number"
            min="6"
            max="26"
            required
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('number_of_wheels')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('number_of_wheels') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Axle Count *</label>
          <input
            v-model.number="form.axle_count"
            type="number"
            min="2"
            max="8"
            required
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('axle_count')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('axle_count') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">Gross Vehicle Weight (KG) *</label>
          <input
            v-model.number="form.gross_vehicle_weight"
            type="number"
            min="1"
            max="100000"
            required
            placeholder="28000"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('gross_vehicle_weight')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('gross_vehicle_weight') }}
          </p>
        </div>

        <div class="sm:col-span-2">
          <label class="block text-xs font-semibold text-slate-700">Load Capacity (KG) *</label>
          <input
            v-model.number="form.load_capacity"
            type="number"
            min="1"
            max="80000"
            required
            placeholder="18000"
            class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-sky-500"
          />
          <p v-if="getFieldError('load_capacity')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('load_capacity') }}
          </p>
        </div>
      </div>

      <!-- RC Document & Vehicle Image Uploads -->
      <div class="grid gap-3 sm:grid-cols-2">
        <div>
          <label class="block text-xs font-semibold text-slate-700">RC Document Upload</label>
          <label class="mt-1 flex items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-2.5 text-xs text-slate-600 hover:border-sky-400 hover:bg-sky-50/40 cursor-pointer">
            <Upload class="h-4 w-4 shrink-0 text-sky-600" />
            <span class="truncate">
              {{ rcFile ? rcFile.name : existingHasRc ? 'Replace RC file...' : 'PDF / JPG / PNG (max 5MB)' }}
            </span>
            <input
              ref="rcFileInputRef"
              type="file"
              accept=".pdf,.jpg,.jpeg,.png,.webp"
              @change="onRcFileSelected"
              class="hidden"
            />
          </label>
          <p v-if="getFieldError('rc_document')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('rc_document') }}
          </p>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700">{{ imageLabel }}</label>
          <label class="mt-1 flex items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 px-3 py-2.5 text-xs text-slate-600 hover:border-sky-400 hover:bg-sky-50/40 cursor-pointer">
            <ImageIcon class="h-4 w-4 shrink-0 text-emerald-600" />
            <span class="truncate">
              {{ imageFile ? imageFile.name : existingImageUrl ? 'Replace image...' : 'JPG / PNG / WEBP (max 5MB)' }}
            </span>
            <input
              ref="imageFileInputRef"
              type="file"
              accept="image/jpeg,image/png,image/webp"
              @change="onImageFileSelected"
              class="hidden"
            />
          </label>
          <p v-if="getFieldError('vehicle_image')" class="mt-1 text-[11px] font-medium text-rose-600">
            {{ getFieldError('vehicle_image') }}
          </p>
        </div>
      </div>

      <!-- Live Vehicle Preview Before Submission -->
      <div class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs">
        <div class="flex items-center justify-between gap-2">
          <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
            Vehicle Preview
          </span>
          <span
            class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-bold"
            :class="vehicleTypeBadgeClasses(form.vehicle_type)"
          >
            <VehicleIcon :type="form.vehicle_type" size-class="h-3 w-3" />
            {{ formatVehicleType(form.vehicle_type) }}
          </span>
        </div>

        <div class="mt-2 flex items-center gap-3">
          <img
            v-if="previewPhotoUrl"
            :src="previewPhotoUrl"
            alt="Vehicle preview"
            class="h-14 w-20 shrink-0 rounded-lg border border-slate-200 object-cover"
          />
          <span
            v-else
            class="flex h-14 w-16 shrink-0 items-center justify-center rounded-lg border border-slate-200 bg-white text-sky-600"
          >
            <VehicleIcon :type="form.vehicle_type" size-class="h-6 w-6" />
          </span>

          <div class="min-w-0 flex-1 space-y-0.5">
            <p class="truncate text-sm font-bold text-slate-900">
              {{ form.vehicle_color }} {{ resolvedPreviewMake }} {{ resolvedPreviewModel }} ({{ form.manufacturing_year }})
            </p>
            <p class="text-slate-600">
              Reg: <strong class="uppercase">{{ form.registration_number || '—' }}</strong> · {{ form.fuel_type }}
            </p>
            <p class="text-slate-500">
              <template v-if="form.vehicle_type === 'car'">
                {{ form.available_passenger_seats }} passenger seats (of {{ form.total_seats }} total)
              </template>
              <template v-else-if="form.vehicle_type === 'bike'">
                {{ form.bike_type }}<template v-if="form.engine_capacity"> · {{ form.engine_capacity }} CC</template>
              </template>
              <template v-else-if="form.vehicle_type === 'minitruck'">
                {{ form.body_type }} body · {{ form.load_capacity }} KG · {{ form.number_of_wheels }} wheels
              </template>
              <template v-else-if="form.vehicle_type === 'bigtruck'">
                {{ form.body_type }} · {{ form.number_of_wheels }}W / {{ form.axle_count }} Axles · GVW {{ form.gross_vehicle_weight }} KG · Load {{ form.load_capacity }} KG
              </template>
            </p>
          </div>
        </div>
      </div>

      <button
        type="submit"
        :disabled="submitting"
        class="w-full rounded-xl bg-sky-600 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-sky-700 disabled:opacity-60 cursor-pointer"
      >
        {{
          submitting
            ? 'Saving...'
            : editingVehicleId
              ? 'Update Vehicle'
              : 'Save Vehicle'
        }}
      </button>
    </form>

    <!-- Driver's Registered Vehicles List -->
    <div class="lg:col-span-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-xs">
      <div class="flex items-center justify-between">
        <h2 class="text-lg font-bold text-slate-900">Your Registered Vehicles ({{ vehicles.length }})</h2>
        <button
          v-if="vehicles.length > 0"
          type="button"
          @click="emit('publish-ride')"
          class="rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-700 hover:bg-emerald-100 cursor-pointer"
        >
          Publish a Ride →
        </button>
      </div>

      <div
        v-if="!vehicles.length"
        class="mt-8 rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500"
      >
        You have not registered any vehicles yet. Complete the form on the left to register your Car, Bike, Mini Truck, or Big Truck.
      </div>

      <div v-else class="mt-4 space-y-3">
        <div
          v-for="car in vehicles"
          :key="car.id"
          class="rounded-xl border border-slate-200 bg-slate-50 p-4"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
              <img
                v-if="car.vehicle_image_url"
                :src="car.vehicle_image_url"
                :alt="`${car.make} ${car.model}`"
                class="h-14 w-16 shrink-0 rounded-xl border border-slate-200 object-cover"
              />
              <span
                v-else
                class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white border border-slate-200 text-sky-600"
              >
                <VehicleIcon :type="car.vehicle_type" size-class="h-5 w-5" />
              </span>

              <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-sm font-bold text-slate-900">
                    {{ car.color }} {{ car.make }} {{ car.model }}
                  </span>
                  <span
                    class="rounded-full border px-2 py-0.5 text-[10px] font-bold"
                    :class="vehicleTypeBadgeClasses(car.vehicle_type)"
                  >
                    {{ formatVehicleType(car.vehicle_type) }}
                  </span>
                </div>

                <p class="mt-0.5 text-xs text-slate-600">
                  Reg: <strong class="text-slate-800">{{ car.plate_number }}</strong>
                  <template v-if="car.year"> · {{ car.year }}</template>
                  <template v-if="car.fuel_type"> · {{ car.fuel_type }}</template>
                </p>

                <p class="mt-1 text-[11px] text-slate-500">
                  <template v-if="normalizeVehicleType(car.vehicle_type) === 'car'">
                    {{ car.available_passenger_seats || car.seats }} passenger seats
                    <template v-if="car.total_seats"> (total {{ car.total_seats }})</template>
                  </template>
                  <template v-else-if="normalizeVehicleType(car.vehicle_type) === 'bike'">
                    {{ car.bike_type || 'Motorcycle' }}
                    <template v-if="car.engine_capacity"> · {{ car.engine_capacity }} CC</template>
                  </template>
                  <template v-else-if="normalizeVehicleType(car.vehicle_type) === 'minitruck'">
                    {{ car.body_type || 'Cargo' }} body
                    <template v-if="car.load_capacity"> · {{ car.load_capacity }} KG load</template>
                    <template v-if="car.number_of_wheels"> · {{ car.number_of_wheels }} wheels</template>
                  </template>
                  <template v-else-if="normalizeVehicleType(car.vehicle_type) === 'bigtruck'">
                    {{ car.body_type || 'Heavy Truck' }}
                    <template v-if="car.number_of_wheels"> · {{ car.number_of_wheels }} wheels</template>
                    <template v-if="car.axle_count"> / {{ car.axle_count }} axles</template>
                    <template v-if="car.gross_vehicle_weight"> · GVW {{ car.gross_vehicle_weight }} KG</template>
                    <template v-if="car.load_capacity"> · Load {{ car.load_capacity }} KG</template>
                  </template>
                </p>
              </div>
            </div>

            <div class="flex items-center gap-1 shrink-0">
              <button
                v-if="car.has_rc_document"
                type="button"
                @click="openRcDocument(car.id)"
                title="View RC Document"
                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-[11px] font-bold text-slate-700 hover:bg-sky-50 hover:text-sky-700 cursor-pointer"
              >
                <FileText class="h-3.5 w-3.5" />
                <Eye class="h-3 w-3" />
              </button>
              <button
                type="button"
                @click="startEditVehicle(car)"
                title="Edit vehicle"
                class="rounded-lg p-2 text-slate-500 hover:bg-sky-50 hover:text-sky-700 cursor-pointer"
              >
                <Pencil class="h-4 w-4" />
              </button>
              <button
                type="button"
                @click="handleDelete(car.id)"
                title="Delete vehicle"
                class="rounded-lg p-2 text-slate-400 hover:bg-rose-50 hover:text-rose-600 cursor-pointer"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
