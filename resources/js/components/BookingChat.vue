<script setup>
import { nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { MessageSquare, Send } from 'lucide-vue-next'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const props = defineProps({
  bookingId: {
    type: Number,
    required: true,
  },
  partnerName: {
    type: String,
    default: 'Travel Partner',
  },
  title: {
    type: String,
    default: 'Live Ride Chat',
  },
})

const auth = useAuthStore()
const messages = ref([])
const newMessage = ref('')
const loading = ref(true)
const sending = ref(false)
const errorMessage = ref('')
const scrollBoxRef = ref(null)

let pollTimer = null

function scrollToBottom() {
  nextTick(() => {
    if (scrollBoxRef.value) {
      scrollBoxRef.value.scrollTop = scrollBoxRef.value.scrollHeight
    }
  })
}

async function fetchInitialMessages() {
  loading.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.get(`/bookings/${props.bookingId}/messages`)
    messages.value = data.messages || []
    scrollToBottom()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Unable to load chat.'
  } finally {
    loading.value = false
  }
}

async function pollNewMessages() {
  if (!props.bookingId) return
  try {
    const lastId = messages.value.length > 0 ? messages.value[messages.value.length - 1].id : 0
    const { data } = await api.get(`/bookings/${props.bookingId}/messages`, {
      params: lastId ? { after_id: lastId } : undefined,
    })
    const incoming = data.messages || []
    if (incoming.length > 0) {
      const existingIds = new Set(messages.value.map((m) => m.id))
      const fresh = incoming.filter((m) => !existingIds.has(m.id))
      if (fresh.length > 0) {
        messages.value.push(...fresh)
        scrollToBottom()
      }
    }
  } catch {
    // Keep polling silently on transient network hiccups
  }
}

async function sendMessage() {
  const text = newMessage.value.trim()
  if (!text || sending.value) return

  sending.value = true
  errorMessage.value = ''
  try {
    const { data } = await api.post(`/bookings/${props.bookingId}/messages`, {
      message: text,
    })
    if (data.message && !messages.value.some((m) => m.id === data.message.id)) {
      messages.value.push(data.message)
    }
    newMessage.value = ''
    scrollToBottom()
  } catch (err) {
    errorMessage.value = err.response?.data?.message || 'Failed to send message.'
  } finally {
    sending.value = false
  }
}

function formatTime(iso) {
  if (!iso) return ''
  try {
    return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
  } catch {
    return ''
  }
}

function startPolling() {
  stopPolling()
  pollTimer = setInterval(pollNewMessages, 2000)
}

function stopPolling() {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

watch(
  () => props.bookingId,
  async () => {
    await fetchInitialMessages()
    startPolling()
  }
)

onMounted(async () => {
  await fetchInitialMessages()
  startPolling()
})

onUnmounted(stopPolling)
</script>

<template>
  <div class="rounded-2xl border border-slate-200 bg-white shadow-xs overflow-hidden">
    <!-- Chat Header -->
    <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-3">
      <div class="flex items-center gap-2">
        <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-100 text-sky-700">
          <MessageSquare class="h-4 w-4" />
        </span>
        <div>
          <h3 class="text-sm font-bold text-slate-900">{{ title }}</h3>
          <p class="text-[11px] text-slate-500">Chatting with {{ partnerName }}</p>
        </div>
      </div>

      <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
        <span class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse" />
        Live
      </span>
    </div>

    <!-- Message List -->
    <div
      ref="scrollBoxRef"
      class="h-64 overflow-y-auto bg-slate-50/60 p-4 space-y-2.5"
    >
      <div v-if="loading" class="text-center text-xs text-slate-400 py-8">
        Loading messages...
      </div>

      <div v-else-if="errorMessage" class="rounded-xl bg-rose-50 p-3 text-xs text-rose-700">
        {{ errorMessage }}
      </div>

      <div v-else-if="messages.length === 0" class="py-10 text-center text-xs text-slate-400">
        Booking accepted! Say hello to {{ partnerName }} to coordinate pickup.
      </div>

      <template v-else>
        <div
          v-for="msg in messages"
          :key="msg.id"
          class="flex"
          :class="msg.sender_id === auth.user?.id ? 'justify-end' : 'justify-start'"
        >
          <div
            class="max-w-[80%] rounded-2xl px-3.5 py-2 text-xs shadow-2xs"
            :class="
              msg.sender_id === auth.user?.id
                ? 'bg-sky-600 text-white rounded-br-sm'
                : 'bg-white text-slate-800 border border-slate-200 rounded-bl-sm'
            "
          >
            <p
              v-if="msg.sender_id !== auth.user?.id"
              class="mb-0.5 text-[10px] font-bold text-sky-700"
            >
              {{ msg.sender?.name || partnerName }}
            </p>
            <p class="whitespace-pre-wrap break-words leading-relaxed">{{ msg.message }}</p>
            <p
              class="mt-1 text-[10px] text-right"
              :class="msg.sender_id === auth.user?.id ? 'text-sky-100' : 'text-slate-400'"
            >
              {{ formatTime(msg.created_at) }}
            </p>
          </div>
        </div>
      </template>
    </div>

    <!-- Input Form -->
    <form @submit.prevent="sendMessage" class="flex items-center gap-2 border-t border-slate-100 bg-white p-3">
      <input
        v-model="newMessage"
        type="text"
        maxlength="1000"
        placeholder="Type a message..."
        class="flex-1 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm text-slate-900 outline-none transition focus:border-sky-500 focus:bg-white"
      />
      <button
        type="submit"
        :disabled="sending || !newMessage.trim()"
        class="inline-flex items-center gap-1.5 rounded-xl bg-sky-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-sky-700 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
      >
        <Send class="h-3.5 w-3.5" />
        Send
      </button>
    </form>
  </div>
</template>
