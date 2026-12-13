<script setup>
import { onUnmounted, ref, watch } from 'vue'
import { AlertCircle, Loader2, MapPin, X } from 'lucide-vue-next'
import {
  createPlacesSessionToken,
  fetchPlaceDetails,
  fetchPlaceSuggestions,
  getGoogleMapsErrorMessage,
} from '../utils/googleMaps'

const props = defineProps({
  modelValue: {
    type: String,
    default: '',
  },
  placeholder: {
    type: String,
    default: 'Search city, village, station, landmark...',
  },
  iconColorClass: {
    type: String,
    default: 'text-sky-600',
  },
  required: {
    type: Boolean,
    default: false,
  },
  inputId: {
    type: String,
    default: undefined,
  },
  requireSelection: {
    type: Boolean,
    default: true,
  },
  selectedPlace: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'place-selected'])

const inputRef = ref(null)
const suggestions = ref([])
const loading = ref(false)
const showDropdown = ref(false)
const highlightedIndex = ref(-1)
const apiError = ref('')
const touched = ref(false)
const isValidSelection = ref(Boolean(props.selectedPlace?.placeId))

let debounceTimer = null
let sessionToken = null
let latestRequestId = 0

watch(
  () => props.selectedPlace,
  (val) => {
    isValidSelection.value = Boolean(val?.placeId || (val?.lat != null && val?.lng != null))
  }
)

watch(
  () => props.modelValue,
  (val) => {
    if (!val) {
      isValidSelection.value = false
      suggestions.value = []
      showDropdown.value = false
    }
  }
)

async function ensureSessionToken() {
  if (!sessionToken) {
    try {
      sessionToken = await createPlacesSessionToken()
    } catch {
      sessionToken = null
    }
  }
  return sessionToken
}

async function runAutocomplete(query) {
  const trimmed = query.trim()
  if (trimmed.length < 3) {
    suggestions.value = []
    showDropdown.value = false
    loading.value = false
    return
  }

  const requestId = ++latestRequestId
  loading.value = true
  apiError.value = ''

  try {
    const token = await ensureSessionToken()
    const results = await fetchPlaceSuggestions(trimmed, token)
    if (requestId !== latestRequestId) return

    suggestions.value = results
    highlightedIndex.value = results.length > 0 ? 0 : -1
    showDropdown.value = true
  } catch (err) {
    if (requestId !== latestRequestId) return
    suggestions.value = []
    showDropdown.value = false
    apiError.value = getGoogleMapsErrorMessage(err)
  } finally {
    if (requestId === latestRequestId) {
      loading.value = false
    }
  }
}

function onInput(event) {
  const value = event.target.value
  touched.value = true
  isValidSelection.value = false
  apiError.value = ''
  emit('update:modelValue', value)
  emit('place-selected', null)

  if (debounceTimer) {
    clearTimeout(debounceTimer)
  }

  if (value.trim().length < 3) {
    suggestions.value = []
    showDropdown.value = false
    loading.value = false
    return
  }

  loading.value = true
  debounceTimer = setTimeout(() => {
    runAutocomplete(value)
  }, 500)
}

async function selectSuggestion(item) {
  if (!item) return

  loading.value = true
  apiError.value = ''
  showDropdown.value = false
  highlightedIndex.value = -1

  try {
    const details = await fetchPlaceDetails(item, sessionToken)
    sessionToken = null

    if (details) {
      isValidSelection.value = true
      touched.value = false
      emit('update:modelValue', details.name)
      emit('place-selected', details)
    }
  } catch (err) {
    isValidSelection.value = false
    apiError.value = getGoogleMapsErrorMessage(err)
  } finally {
    loading.value = false
  }
}

function clearLocation() {
  if (debounceTimer) {
    clearTimeout(debounceTimer)
  }
  latestRequestId++
  suggestions.value = []
  highlightedIndex.value = -1
  showDropdown.value = false
  loading.value = false
  apiError.value = ''
  touched.value = false
  isValidSelection.value = false
  sessionToken = null

  emit('update:modelValue', '')
  emit('place-selected', null)
  inputRef.value?.focus()
}

function onKeyDown(event) {
  if (event.key === 'Escape') {
    showDropdown.value = false
    highlightedIndex.value = -1
    return
  }

  if (event.key === 'ArrowDown') {
    if (suggestions.value.length > 0) {
      event.preventDefault()
      showDropdown.value = true
      highlightedIndex.value = (highlightedIndex.value + 1) % suggestions.value.length
    }
    return
  }

  if (event.key === 'ArrowUp') {
    if (suggestions.value.length > 0) {
      event.preventDefault()
      showDropdown.value = true
      highlightedIndex.value =
        highlightedIndex.value <= 0 ? suggestions.value.length - 1 : highlightedIndex.value - 1
    }
    return
  }

  if (event.key === 'Enter' && showDropdown.value && suggestions.value.length > 0) {
    event.preventDefault()
    const index = highlightedIndex.value >= 0 ? highlightedIndex.value : 0
    selectSuggestion(suggestions.value[index])
  }
}

function onFocus() {
  if (suggestions.value.length > 0 && !isValidSelection.value) {
    showDropdown.value = true
  }
}

function onBlur() {
  touched.value = true
  setTimeout(() => {
    showDropdown.value = false
  }, 180)
}

onUnmounted(() => {
  if (debounceTimer) {
    clearTimeout(debounceTimer)
  }
})
</script>

<template>
  <div class="relative">
    <div class="relative flex items-center">
      <MapPin
        class="pointer-events-none absolute left-3.5 h-4 w-4 shrink-0"
        :class="iconColorClass"
      />
      <input
        :id="inputId"
        ref="inputRef"
        :value="modelValue"
        :required="required"
        type="text"
        autocomplete="off"
        role="combobox"
        aria-autocomplete="list"
        :aria-expanded="showDropdown"
        :aria-invalid="requireSelection && touched && Boolean(modelValue) && !isValidSelection"
        :placeholder="placeholder"
        @input="onInput"
        @keydown="onKeyDown"
        @focus="onFocus"
        @blur="onBlur"
        class="w-full rounded-xl border bg-slate-50 py-3 pr-16 pl-10 text-sm font-medium text-slate-900 placeholder:text-slate-400 outline-none transition focus:bg-white focus:ring-2"
        :class="
          requireSelection && touched && modelValue && !isValidSelection && !showDropdown && !loading
            ? 'border-amber-400 focus:border-amber-500 focus:ring-amber-500/20'
            : 'border-slate-200 focus:border-sky-500 focus:ring-sky-500/20'
        "
      />

      <div class="absolute right-2.5 flex items-center gap-1">
        <Loader2 v-if="loading" class="h-4 w-4 animate-spin text-sky-600" />
        <button
          v-if="modelValue"
          type="button"
          title="Clear location"
          aria-label="Clear location"
          @mousedown.prevent="clearLocation"
          class="flex h-6 w-6 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-200 hover:text-slate-700 cursor-pointer"
        >
          <X class="h-3.5 w-3.5" />
        </button>
      </div>
    </div>

    <!-- Suggestions Dropdown (Mobile & Desktop friendly) -->
    <ul
      v-if="showDropdown"
      role="listbox"
      class="absolute left-0 right-0 z-50 mt-1.5 max-h-64 overflow-y-auto rounded-2xl border border-slate-200 bg-white py-1.5 shadow-xl"
    >
      <li v-if="suggestions.length === 0 && !loading" class="px-4 py-3 text-xs text-slate-500">
        No matching locations found. Try another town, landmark, or station.
      </li>

      <li
        v-for="(item, idx) in suggestions"
        :key="item.placeId || idx"
        role="option"
        :aria-selected="idx === highlightedIndex"
      >
        <button
          type="button"
          @mousedown.prevent="selectSuggestion(item)"
          @mouseenter="highlightedIndex = idx"
          class="flex min-h-[44px] w-full items-start gap-2.5 px-3.5 py-2.5 text-left transition cursor-pointer"
          :class="
            idx === highlightedIndex
              ? 'bg-sky-50 text-sky-900'
              : 'text-slate-700 hover:bg-slate-50'
          "
        >
          <MapPin
            class="mt-0.5 h-4 w-4 shrink-0"
            :class="idx === highlightedIndex ? 'text-sky-600' : 'text-slate-400'"
          />
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold">{{ item.mainText }}</span>
            <span v-if="item.secondaryText" class="block truncate text-xs text-slate-500">
              {{ item.secondaryText }}
            </span>
          </span>
        </button>
      </li>
    </ul>

    <!-- API Error -->
    <p
      v-if="apiError"
      class="mt-1.5 flex items-start gap-1.5 text-[11px] font-medium text-rose-600"
    >
      <AlertCircle class="mt-0.5 h-3.5 w-3.5 shrink-0" />
      <span>{{ apiError }}</span>
    </p>

    <!-- Selection Required Hint -->
    <p
      v-else-if="requireSelection && touched && modelValue && !isValidSelection && !showDropdown && !loading"
      class="mt-1 text-[11px] font-medium text-amber-700"
    >
      Please select a location from the dropdown suggestions.
    </p>
  </div>
</template>
