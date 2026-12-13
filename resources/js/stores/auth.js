import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import api from '../services/api'

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('auth_token') || null)
  const user = ref(JSON.parse(localStorage.getItem('auth_user') || 'null'))
  const loading = ref(false)
  const initialized = ref(false)

  const isAuthenticated = computed(() => Boolean(token.value && user.value))
  const role = computed(() => user.value?.role || 'passenger')
  const isAdmin = computed(() => role.value === 'admin')
  const hasCars = computed(() => (user.value?.vehicles?.length || 0) > 0)
  const dashboardPath = computed(() => (isAdmin.value ? '/admin/dashboard' : '/dashboard'))

  function setSession(newToken, newUser = null) {
    token.value = newToken
    localStorage.setItem('auth_token', newToken)
    if (newUser) {
      user.value = newUser
      localStorage.setItem('auth_user', JSON.stringify(newUser))
    }
  }

  function clearSession() {
    token.value = null
    user.value = null
    localStorage.removeItem('auth_token')
    localStorage.removeItem('auth_user')
  }

  async function loginWithGoogleToken(credential) {
    loading.value = true
    try {
      const { data } = await api.post('/auth/google/token', { credential })
      setSession(data.token, data.user)
      initialized.value = true
      return data
    } finally {
      loading.value = false
    }
  }

  async function fetchUser() {
    if (!token.value) {
      initialized.value = true
      return null
    }
    try {
      const { data } = await api.get('/auth/me')
      user.value = data.user
      localStorage.setItem('auth_user', JSON.stringify(data.user))
      return data.user
    } catch {
      clearSession()
      return null
    } finally {
      initialized.value = true
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await api.post('/auth/logout')
      }
    } catch {
      // Ignore API errors during logout and clear local session anyway.
    } finally {
      clearSession()
    }
  }

  return {
    token,
    user,
    loading,
    initialized,
    isAuthenticated,
    role,
    isAdmin,
    hasCars,
    dashboardPath,
    setSession,
    loginWithGoogleToken,
    fetchUser,
    logout,
    clearSession,
  }
})
