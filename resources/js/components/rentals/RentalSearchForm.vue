<script setup>
import { reactive } from 'vue'
import { Search } from 'lucide-vue-next'
import LocationAutocomplete from '../LocationAutocomplete.vue'

const props = defineProps({
  initialType: { type: String, default: '' },
})

const emit = defineEmits(['search'])

const today = new Date().toISOString().split('T')[0]
const tomorrow = new Date(Date.now() + 86400000).toISOString().split('T')[0]

const form = reactive({
  vehicle_type: props.initialType,
  city: '',
  location: '',
  pickup_date: today,
  pickup_time: '09:00',
  return_date: tomorrow,
  return_time: '09:00',
})

function handleCitySelected(place) {
  if (!place) return
  form.city = place.city || place.name || form.city
}

function handleLocationSelected(place) {
  if (!place) return
  form.location = place.formattedAddress || place.name || form.location
  if (place.city && !form.city) {
    form.city = place.city
  }
}

function submit() {
  emit('search', {
    ...form,
    pickup_at: `${form.pickup_date} ${form.pickup_time}:00`,
    return_at: `${form.return_date} ${form.return_time}:00`,
  })
}
</script>

<template>
  <form @submit.prevent="submit" class="rounded-3xl border border-slate-200 bg-white p-5 shadow-md">
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Vehicle Type</label>
        <select v-model="form.vehicle_type" class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm">
          <option value="">All (Bike &amp; Car)</option>
          <option value="bike">Bike Rental</option>
          <option value="car">Car Rental</option>
        </select>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Pickup City (Google Maps)</label>
        <div class="mt-1">
          <LocationAutocomplete
            v-model="form.city"
            placeholder="Search pickup city"
            @place-selected="handleCitySelected"
          />
        </div>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Pickup Address (Google Maps)</label>
        <div class="mt-1">
          <LocationAutocomplete
            v-model="form.location"
            placeholder="Search area or pickup address"
            @place-selected="handleLocationSelected"
          />
        </div>
      </div>
      <div class="flex items-end">
        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-sky-600 px-4 py-2.5 text-sm font-extrabold text-white hover:bg-sky-700 cursor-pointer">
          <Search class="h-4 w-4" />
          Find Available Vehicles
        </button>
      </div>
    </div>

    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Pickup Date</label>
        <input v-model="form.pickup_date" type="date" :min="today" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs" />
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Pickup Time</label>
        <input v-model="form.pickup_time" type="time" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs" />
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Return Date</label>
        <input v-model="form.return_date" type="date" :min="form.pickup_date" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs" />
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500">Return Time</label>
        <input v-model="form.return_time" type="time" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-1.5 text-xs" />
      </div>
    </div>
  </form>
</template>
