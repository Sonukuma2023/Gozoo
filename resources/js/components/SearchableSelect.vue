<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue'
import { Check, ChevronDown, Loader2, Plus, Search } from 'lucide-vue-next'

const props = defineProps({
  modelValue: {
    type: [String, Number],
    default: '',
  },
  options: {
    type: Array,
    default: () => [],
  },
  placeholder: {
    type: String,
    default: 'Select an option',
  },
  searchPlaceholder: {
    type: String,
    default: 'Search...',
  },
  loading: {
    type: Boolean,
    default: false,
  },
  disabled: {
    type: Boolean,
    default: false,
  },
  includeOther: {
    type: Boolean,
    default: true,
  },
  otherLabel: {
    type: String,
    default: 'Other (Enter custom)',
  },
  error: {
    type: String,
    default: '',
  },
})

const emit = defineEmits(['update:modelValue', 'change'])

const isOpen = ref(false)
const searchQuery = ref('')
const containerRef = ref(null)
const searchInputRef = ref(null)

const filteredOptions = computed(() => {
  const q = searchQuery.value.trim().toLowerCase()
  if (!q) return props.options
  return props.options.filter((opt) =>
    String(opt.name || '').toLowerCase().includes(q)
  )
})

const selectedLabel = computed(() => {
  if (props.modelValue === 'other') {
    return props.otherLabel
  }
  const match = props.options.find((opt) => String(opt.id) === String(props.modelValue))
  return match ? match.name : ''
})

function toggleOpen() {
  if (props.disabled) return
  isOpen.value = !isOpen.value
  if (isOpen.value) {
    searchQuery.value = ''
    nextTick(() => {
      searchInputRef.value?.focus()
    })
  }
}

function selectValue(val) {
  emit('update:modelValue', val)
  emit('change', val)
  isOpen.value = false
  searchQuery.value = ''
}

function handleOutsideClick(event) {
  if (containerRef.value && !containerRef.value.contains(event.target)) {
    isOpen.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleOutsideClick)
})

onUnmounted(() => {
  document.removeEventListener('click', handleOutsideClick)
})
</script>

<template>
  <div ref="containerRef" class="relative">
    <button
      type="button"
      :disabled="disabled"
      @click="toggleOpen"
      @keydown.escape="isOpen = false"
      class="flex w-full items-center justify-between gap-2 rounded-xl border bg-white px-3 py-2 text-left text-sm outline-none transition cursor-pointer disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-400"
      :class="
        error
          ? 'border-rose-400 focus:border-rose-500'
          : isOpen
            ? 'border-sky-500 ring-2 ring-sky-500/20'
            : 'border-slate-300 hover:border-slate-400'
      "
    >
      <span class="truncate" :class="selectedLabel ? 'font-medium text-slate-900' : 'text-slate-400'">
        {{ loading ? 'Loading...' : selectedLabel || placeholder }}
      </span>
      <span class="flex items-center gap-1 shrink-0 text-slate-400">
        <Loader2 v-if="loading" class="h-4 w-4 animate-spin text-sky-600" />
        <ChevronDown v-else class="h-4 w-4 transition-transform" :class="isOpen ? 'rotate-180' : ''" />
      </span>
    </button>

    <div
      v-if="isOpen"
      class="absolute left-0 right-0 z-50 mt-1.5 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
    >
      <div class="border-b border-slate-100 bg-slate-50 p-2">
        <div class="relative">
          <Search class="pointer-events-none absolute top-2.5 left-2.5 h-3.5 w-3.5 text-slate-400" />
          <input
            ref="searchInputRef"
            v-model="searchQuery"
            type="text"
            :placeholder="searchPlaceholder"
            @keydown.escape="isOpen = false"
            class="w-full rounded-lg border border-slate-200 bg-white py-1.5 pr-2.5 pl-8 text-xs text-slate-900 outline-none focus:border-sky-500"
          />
        </div>
      </div>

      <ul class="max-h-52 overflow-y-auto py-1 text-sm">
        <li v-if="loading" class="flex items-center gap-2 px-3 py-3 text-xs text-slate-500">
          <Loader2 class="h-3.5 w-3.5 animate-spin text-sky-600" />
          Loading options...
        </li>

        <template v-else>
          <li v-if="filteredOptions.length === 0 && !includeOther" class="px-3 py-3 text-xs text-slate-400">
            No matching options found.
          </li>

          <li v-for="option in filteredOptions" :key="option.id">
            <button
              type="button"
              @click="selectValue(option.id)"
              class="flex w-full items-center justify-between px-3 py-2 text-left text-xs font-medium transition hover:bg-sky-50 cursor-pointer"
              :class="String(modelValue) === String(option.id) ? 'bg-sky-50 text-sky-800 font-bold' : 'text-slate-700'"
            >
              <span>{{ option.name }}</span>
              <Check v-if="String(modelValue) === String(option.id)" class="h-3.5 w-3.5 text-sky-600" />
            </button>
          </li>

          <li v-if="includeOther" class="border-t border-slate-100 mt-1 pt-1">
            <button
              type="button"
              @click="selectValue('other')"
              class="flex w-full items-center justify-between px-3 py-2 text-left text-xs font-bold transition hover:bg-amber-50 cursor-pointer"
              :class="modelValue === 'other' ? 'bg-amber-50 text-amber-800' : 'text-sky-700'"
            >
              <span class="inline-flex items-center gap-1.5">
                <Plus class="h-3.5 w-3.5" />
                {{ otherLabel }}
              </span>
              <Check v-if="modelValue === 'other'" class="h-3.5 w-3.5 text-amber-600" />
            </button>
          </li>
        </template>
      </ul>
    </div>
  </div>
</template>
