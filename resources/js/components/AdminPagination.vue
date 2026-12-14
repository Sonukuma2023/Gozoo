<script setup>
import { computed } from 'vue'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

const props = defineProps({
  currentPage: { type: Number, required: true },
  totalItems: { type: Number, required: true },
  perPage: { type: Number, default: 5 },
})

const emit = defineEmits(['update:currentPage'])

const totalPages = computed(() => Math.max(1, Math.ceil(props.totalItems / props.perPage)))
const startItem = computed(() => (props.totalItems === 0 ? 0 : (props.currentPage - 1) * props.perPage + 1))
const endItem = computed(() => Math.min(props.totalItems, props.currentPage * props.perPage))

const visiblePages = computed(() => {
  const total = totalPages.value
  const current = props.currentPage
  const pages = []
  const start = Math.max(1, current - 2)
  const end = Math.min(total, start + 4)
  for (let i = Math.max(1, end - 4); i <= end; i += 1) {
    pages.push(i)
  }
  return pages
})

function goTo(page) {
  if (page < 1 || page > totalPages.value || page === props.currentPage) return
  emit('update:currentPage', page)
}
</script>

<template>
  <div
    v-if="totalItems > perPage"
    class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs"
  >
    <span class="font-medium text-slate-500">
      Showing <strong class="text-slate-800">{{ startItem }}–{{ endItem }}</strong> of
      <strong class="text-slate-800">{{ totalItems }}</strong>
    </span>

    <div class="flex items-center gap-1">
      <button
        type="button"
        :disabled="currentPage <= 1"
        @click="goTo(currentPage - 1)"
        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed"
      >
        <ChevronLeft class="h-3.5 w-3.5" />
        Prev
      </button>

      <button
        v-for="page in visiblePages"
        :key="page"
        type="button"
        @click="goTo(page)"
        class="min-w-[28px] rounded-lg px-2 py-1 font-bold transition cursor-pointer"
        :class="
          page === currentPage
            ? 'bg-sky-600 text-white shadow-xs'
            : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
        "
      >
        {{ page }}
      </button>

      <button
        type="button"
        :disabled="currentPage >= totalPages"
        @click="goTo(currentPage + 1)"
        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer disabled:cursor-not-allowed"
      >
        Next
        <ChevronRight class="h-3.5 w-3.5" />
      </button>
    </div>
  </div>
</template>
