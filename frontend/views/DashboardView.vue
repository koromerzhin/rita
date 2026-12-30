<template>
  <div>
    <div v-if="state.loading && !state.widgets.length" class="empty">Chargement…</div>
    <div class="grid">
      <template v-for="w in visibleWidgets" :key="w.id">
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
      </template>
    </div>
    <div v-if="!state.widgets.length && !state.loading" class="empty">Aucune carte activée.</div>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { state, syncWidget } from '../stores/dashboard'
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

const props = defineProps<{ only?: string[] }>()

const visibleWidgets = computed(() => {
  if (!props.only || !props.only.length) return state.widgets
  return state.widgets.filter((w) => props.only!.includes(w.id))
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

function componentFor(id: string) {
  return map[id]
}

function onRefresh(id: string) {
  void syncWidget(id as any)
}
</script>