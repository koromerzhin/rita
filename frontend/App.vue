<template>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <span class="logo">Rita</span>
        <span class="tagline">Tableau de bord local</span>
      </div>
      <nav class="nav">
        <RouterLink to="/" class="nav-link">Tableau de bord</RouterLink>
        <RouterLink to="/github" class="nav-link">GitHub</RouterLink>
        <RouterLink to="/medias" class="nav-link">Médias</RouterLink>
        <RouterLink to="/jeux" class="nav-link">Jeux vidéo</RouterLink>
        <RouterLink to="/reglages" class="nav-link">Réglages</RouterLink>
      </nav>
      <div class="topbar-actions">
        <button class="icon-btn" type="button" @click="toggleTheme" :title="state.theme === 'dark' ? 'Passer en clair' : 'Passer en sombre'">
          <span v-if="state.theme === 'dark'">☀</span>
          <span v-else>☾</span>
        </button>
        <button class="primary-btn" type="button" :disabled="state.syncAllPending" @click="onSyncAll">
          <span v-if="state.syncAllPending" class="spinner"></span>
          <span v-else>↻</span>
          Tout synchroniser
        </button>
        <span class="rt-indicator" :class="state.mercureConnected ? 'rt-on' : 'rt-off'" title="Temps réel Mercure">
          <span class="rt-dot"></span> Temps réel
        </span>
      </div>
    </header>
    <main class="main">
      <RouterView />
    </main>
    <div v-if="state.lastError" class="toast error" @click="state.lastError = null">{{ state.lastError }}</div>
  </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue'
import { state, loadDashboard, applyTheme, syncAll } from './stores/dashboard'
import { startMercure, stopMercure } from './mercure'
import { refreshSingleWidget } from './stores/dashboard'

onMounted(async () => {
  applyThemeDom(state.theme)
  await loadDashboard()
  const es = startMercure((id: string) => {
    state.mercureConnected = true
    void refreshSingleWidget(id)
  })
  es.onopen = () => { state.mercureConnected = true }
  es.onerror = () => { state.mercureConnected = false }
  document.addEventListener('visibilitychange', onVisibility)
})

onUnmounted(() => {
  stopMercure()
  document.removeEventListener('visibilitychange', onVisibility)
})

function applyThemeDom(theme: 'dark' | 'light') {
  document.documentElement.dataset.theme = theme
}

function toggleTheme() {
  void applyTheme(state.theme === 'dark' ? 'light' : 'dark')
}

function onSyncAll() {
  void syncAll()
}

function onVisibility() {
  if (document.visibilityState === 'visible') {
    void loadDashboard()
  }
}
</script>