<template>
  <div>
    <div v-if="state.loading && !state.widgets.length" class="empty">Chargement…</div>
    <div class="grid">
      <template v-for="w in state.widgets" :key="w.id">
        <component
          :is="componentFor(w.id)"
          v-if="w.enabled !== false"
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
import WeatherWidget from '../components/WeatherWidget.vue'
import JellyfinWidget from '../components/JellyfinWidget.vue'
import LibrariesIoWidget from '../components/LibrariesIoWidget.vue'
import FreeGamesWidget from '../components/FreeGamesWidget.vue'

const map: Record<string, any> = {
  gmail: GmailWidget,
  calendar: CalendarWidget,
  github_issues: GithubIssuesWidget,
  github_actions: GithubActionsWidget,
  weather: WeatherWidget,
  jellyfin: JellyfinWidget,
  librariesio: LibrariesIoWidget,
  free_games: FreeGamesWidget,
}

function componentFor(id: string) {
  return map[id]
}

function onRefresh(id: string) {
  void syncWidget(id as any)
}
</script>