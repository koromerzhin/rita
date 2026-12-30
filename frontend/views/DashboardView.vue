<template>
  <div>
    <div v-if="props.slug && !currentView && !viewsState.loading" class="empty">Vue introuvable : {{ props.slug }}</div>
    <div v-if="state.loading && !state.widgets.length" class="empty">Chargement…</div>
    <div class="grid">
      <div
        v-for="w in visibleWidgets"
        :key="w.id"
        class="widget-group"
        draggable="true"
        @dragstart="onDragStart(w.id)"
        @dragover.prevent="onDragOver(w.id)"
        @drop.prevent="onDrop(w.id)"
        @dragend="onDragEnd"
        :class="{ dragging: draggedId === w.id, dragover: dragOverId === w.id }"
      >
        <template v-if="w.id === 'jellyfin' && w.enabled !== false">
          <JellyfinCountsWidget :key="w.id + '-counts'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <JellyfinSessionsWidget :key="w.id + '-sessions'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <JellyfinMoviesWidget :key="w.id + '-movies'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <JellyfinEpisodesWidget :key="w.id + '-episodes'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <JellyfinSeriesWidget :key="w.id + '-series'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <JellyfinRecentWidget :key="w.id + '-recent'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
        </template>
        <template v-else-if="w.id === 'free_games' && w.enabled !== false">
          <FreeGamesOnlyWidget :key="w.id + '-free'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
          <PcPromosWidget :key="w.id + '-promos'" :widget="w" :syncing="!!state.syncingIds[w.id]" @refresh="onRefresh(w.id)" />
        </template>
        <component
          v-else-if="w.enabled !== false"
          :is="componentFor(w.id)"
          :key="w.id"
          :widget="w"
          :syncing="!!state.syncingIds[w.id]"
          @refresh="onRefresh(w.id)"
        />
      </div>
    </div>
    <div v-if="!state.widgets.length && !state.loading" class="empty">Aucune carte activée.</div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import { state, syncWidget } from '../stores/dashboard'
import { viewsState, viewBySlug } from '../stores/views'
import { apiSend } from '../api'
import GmailWidget from '../components/GmailWidget.vue'
import CalendarWidget from '../components/CalendarWidget.vue'
import GithubIssuesWidget from '../components/GithubIssuesWidget.vue'
import GithubActionsWidget from '../components/GithubActionsWidget.vue'
import GithubRepoCountsWidget from '../components/GithubRepoCountsWidget.vue'
import GithubStarsWidget from '../components/GithubStarsWidget.vue'
import WeatherWidget from '../components/WeatherWidget.vue'
import JellyfinWidget from '../components/JellyfinWidget.vue'
import JellyfinCountsWidget from '../components/JellyfinCountsWidget.vue'
import JellyfinSessionsWidget from '../components/JellyfinSessionsWidget.vue'
import JellyfinMoviesWidget from '../components/JellyfinMoviesWidget.vue'
import JellyfinEpisodesWidget from '../components/JellyfinEpisodesWidget.vue'
import JellyfinSeriesWidget from '../components/JellyfinSeriesWidget.vue'
import JellyfinRecentWidget from '../components/JellyfinRecentWidget.vue'
import JellyfinLastWatchedWidget from '../components/JellyfinLastWatchedWidget.vue'
import LibrariesIoWidget from '../components/LibrariesIoWidget.vue'
import FreeGamesWidget from '../components/FreeGamesWidget.vue'
import SteamWidget from '../components/SteamWidget.vue'
import FreeGamesOnlyWidget from '../components/FreeGamesOnlyWidget.vue'
import PcPromosWidget from '../components/PcPromosWidget.vue'

const props = defineProps<{ only?: string[]; slug?: string }>()

const currentView = computed(() => (props.slug ? viewBySlug(props.slug) : undefined))
const viewWidgetIds = computed(() => props.only?.length ? props.only : (currentView.value?.widgets || []))

const visibleWidgets = computed(() => {
  if (!viewWidgetIds.value.length) return state.widgets
  return state.widgets.filter((w) => viewWidgetIds.value.includes(w.id))
})

const map: Record<string, any> = {
  gmail: GmailWidget,
  calendar: CalendarWidget,
  github_issues: GithubIssuesWidget,
  github_actions: GithubActionsWidget,
  github_repos: GithubRepoCountsWidget,
  github_stars: GithubStarsWidget,
  weather: WeatherWidget,
  jellyfin: JellyfinWidget,
  librariesio: LibrariesIoWidget,
  free_games: FreeGamesWidget,
  steam: SteamWidget,
  jellyfin_last: JellyfinLastWatchedWidget,
}

const draggedId = ref<string | null>(null)
const dragOverId = ref<string | null>(null)

function onDragStart(id: string) {
  draggedId.value = id
}

function onDragOver(id: string) {
  if (draggedId.value && draggedId.value !== id) dragOverId.value = id
}

function onDragEnd() {
  draggedId.value = null
  dragOverId.value = null
}

async function onDrop(targetId: string) {
  const fromId = draggedId.value
  draggedId.value = null
  dragOverId.value = null
  if (!fromId || fromId === targetId) return
  const arr = state.widgets
  const from = arr.findIndex((w) => w.id === fromId)
  const to = arr.findIndex((w) => w.id === targetId)
  if (from < 0 || to < 0) return
  const [moved] = arr.splice(from, 1)
  arr.splice(to, 0, moved)
  arr.forEach((w, i) => { w.order = i + 1 })
  try {
    const widgets: Record<string, { enabled: boolean; order: number; intervalSeconds: number }> = {}
    arr.forEach((w) => {
      widgets[w.id] = { enabled: w.enabled, order: w.order, intervalSeconds: w.intervalSeconds }
    })
    await apiSend('PUT', '/api/settings', { widgets })
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
  }
}

function componentFor(id: string) {
  return map[id]
}

function onRefresh(id: string) {
  void syncWidget(id as any)
}
</script>
<style scoped>
.widget-group { cursor: move; }
.widget-group.dragging { opacity: 0.5; }
.widget-group.dragover { outline: 2px dashed var(--accent); border-radius: 8px; }
</style>