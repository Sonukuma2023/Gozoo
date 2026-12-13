import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '../services/api'

export const useNotificationsStore = defineStore('notifications', () => {
  const notifications = ref([])
  const unreadCount = ref(0)
  const loading = ref(false)
  let pollTimer = null

  const unreadNotifications = computed(() =>
    notifications.value.filter((item) => !item.read_at)
  )

  async function fetchNotifications() {
    if (!localStorage.getItem('auth_token')) {
      clear()
      return
    }
    loading.value = true
    try {
      const { data } = await api.get('/notifications')
      notifications.value = data.notifications || []
      unreadCount.value = Number(data.unread_count || 0)
    } catch {
      // Keep UI functional on transient failures
    } finally {
      loading.value = false
    }
  }

  function setFromDashboard(items = [], count = 0) {
    notifications.value = items
    unreadCount.value = Number(count || 0)
  }

  async function markRead(id) {
    try {
      const { data } = await api.patch(`/notifications/${id}/read`)
      const idx = notifications.value.findIndex((n) => n.id === id)
      if (idx !== -1 && data.notification) {
        notifications.value[idx] = data.notification
      }
      unreadCount.value = Number(data.unread_count ?? unreadNotifications.value.length)
    } catch {
      // Ignore transient error
    }
  }

  async function markAllRead() {
    try {
      await api.post('/notifications/read-all')
      notifications.value = []
      unreadCount.value = 0
    } catch {
      // Ignore transient error
    }
  }

  function startPolling(intervalMs = 10000) {
    stopPolling()
    fetchNotifications()
    pollTimer = setInterval(fetchNotifications, intervalMs)
  }

  function stopPolling() {
    if (pollTimer) {
      clearInterval(pollTimer)
      pollTimer = null
    }
  }

  function clear() {
    stopPolling()
    notifications.value = []
    unreadCount.value = 0
  }

  return {
    notifications,
    unreadNotifications,
    unreadCount,
    loading,
    fetchNotifications,
    setFromDashboard,
    markRead,
    markAllRead,
    startPolling,
    stopPolling,
    clear,
  }
})
