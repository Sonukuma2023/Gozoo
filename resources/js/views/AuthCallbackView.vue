<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const statusText = ref('Completing Google sign-in...')

onMounted(async () => {
  const token = typeof route.query.token === 'string' ? route.query.token : null
  const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/dashboard'

  if (!token) {
    router.replace('/login?error=google_token_missing')
    return
  }

  auth.setSession(token)
  const user = await auth.fetchUser()

  if (!user) {
    statusText.value = 'Unable to verify session. Redirecting...'
    router.replace('/login?error=invalid_oauth_state')
    return
  }

  router.replace(redirect.startsWith('/') ? redirect : '/dashboard')
})
</script>

<template>
  <div class="mx-auto flex min-h-[calc(100vh-73px)] max-w-md items-center justify-center px-4">
    <div class="w-full rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm">
      <div class="mx-auto h-10 w-10 animate-spin rounded-full border-4 border-sky-200 border-t-sky-600" />
      <p class="mt-4 text-sm font-semibold text-slate-700">{{ statusText }}</p>
    </div>
  </div>
</template>
