<template>
  <div>
    <div v-if="props.slug && !currentView && !viewsState.loading" class="empty">Vue introuvable : {{ props.slug }}</div>
    <div v-if="state.loading && !state.widgets.length" class="empty">Chargement…</div>

    <div v-if="currentView" class="view-toolbar">
      <strong>{{ currentView.name }}</strong>
      <button class="btn" type="button" @click="toggleEdit">{{ editMode ? 'Terminer' : 'Modifier la vue' }}</button>
    </div>

    <div v-if="editMode && currentView" class="settings-section" style="margin-bottom:1rem">
      <div class="field-row">
        <div class="field">
          <label>Colonnes</label>
          <input type="number" min="1" max="12" v-model.number="editColumns" />
        </div>
        <div class="field">
          <label>Lignes</label>
          <input type="number" min="1" max="12" v-model.number="editRows" />
        </div>
        <div class="field">
          <label>Ajouter une carte</label>
          <select v-model="widgetToAdd">
            <option value="">—</option>
            <option v-for="id in availableWidgetsToAdd" :key="id" :value="id">{{ titleFor(id) }}</option>
          </select>
          <button class="btn" type="button" @click="addWidgetToView" :disabled="!widgetToAdd">Ajouter</button>
        </div>
        <button class="btn btn-primary" type="button" @click="saveViewLayout" :disabled="savingLayout">
          {{ savingLayout ? 'Enregistrement…' : 'Enregistrer la mise en page' }}
        </button>
      </div>
      <div v-for="(item, i) in editLayout" :key="item.widget + i" class="field-row" style="align-items:center">
        <span style="min-width:180px">{{ titleFor(item.widget) }}</span>
        <label>Colonnes <input type="number" min="1" max="12" v-model.number="item.colSpan" style="width:4rem" /></label>
        <label>Lignes <input type="number" min="1" max="12" v-model.number="item.rowSpan" style="width:4rem" /></label>
        <button class="btn btn-danger" type="button" @click="removeLayoutItem(i)">Retirer</button>
      </div>
    </div>

    <div class="grid view-grid" :style="gridStyle">
      <div
        v-for="item in renderItems"
        :key="item.widgetId"
        class="widget-group"
        :style="gridItemStyle(item)"
        draggable="true"
        @dragstart="onDragStart(item.widgetId)"
        @dragover.prevent="onDragOver(item.widgetId)"
        @drop.prevent="onDrop(item.widgetId)"
        @dragend="onDragEnd"
        :class="{ dragging: draggedId === item.widgetId, dragover: dragOverId === item.widgetId }"
      >
        <template v-if="item.widgetId === 'jellyfin' && item.meta?.enabled !== false">
          <JellyfinCountsWidget :key="item.widgetId + '-counts'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinSessionsWidget :key="item.widgetId + '-sessions'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinMoviesWidget :key="item.widgetId + '-movies'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinEpisodesWidget :key="item.widgetId + '-episodes'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinSeriesWidget :key="item.widgetId + '-series'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinRecentWidget :key="item.widgetId + '-recent'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
        </template>
        <template v-else-if="item.widgetId === 'free_games' && item.meta?.enabled !== false">
          <FreeGamesOnlyWidget :key="item.widgetId + '-free'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <PcPromosWidget :key="item.widgetId + '-promos'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
        </template>
        <component
          v-else-if="item.meta?.enabled !== false"
          :is="componentFor(item.widgetId)"
          :key="item.widgetId"
          :widget="item.meta"
          :syncing="!!state.syncingIds[item.widgetId]"
          @refresh="onRefresh(item.widgetId)"
        />
      </div>
    </div>
    <div v-if="!state.widgets.length && !state.loading" class="empty">Aucune carte activée.</div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { state, syncWidget } from '../stores/dashboard'
import { viewsState, viewBySlug } from '../stores/views'
import { apiGet, apiSend } from '../api'
import type { ViewConfig, ViewLayoutItem, WidgetId } from '../types'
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

const renderItems = computed(() => {
  const ids = viewWidgetIds.value
  const base = !ids.length ? state.widgets : state.widgets.filter((w) => ids.includes(w.id))
  if (currentView.value?.layout?.length) {
    return currentView.value.layout
      .map((l) => {
        const meta = state.widgets.find((w) => w.id === l.widget)
        if (!meta || meta.enabled === false) return null
        return { widgetId: l.widget, meta, colSpan: l.colSpan, rowSpan: l.rowSpan }
      })
      .filter(Boolean) as { widgetId: string; meta: any; colSpan: number; rowSpan: number }[]
  }
  return base.map((w) => ({ widgetId: w.id, meta: w, colSpan: 1, rowSpan: 1 }))
})

const gridStyle = computed(() => {
  const cols = currentView.value?.columns
  const rows = currentView.value?.rows
  if (!cols) return {}
  return {
    gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))`,
    gridTemplateRows: rows ? `repeat(${rows}, minmax(120px, auto))` : undefined,
  }
})

function gridItemStyle(item: { colSpan: number; rowSpan: number }) {
  return {
    gridColumn: `span ${item.colSpan}`,
    gridRow: `span ${item.rowSpan}`,
  }
}

const editMode = ref(false)
const savingLayout = ref(false)
const widgetToAdd = ref('')
const editColumns = ref(3)
const editRows = ref(2)
const editLayout = ref<{ widget: WidgetId; colSpan: number; rowSpan: number }[]>([])

const availableWidgetsToAdd = computed(() => {
  const used = new Set(editLayout.value.map((i) => i.widget))
  return (Object.keys(map) as WidgetId[]).filter((id) => !used.has(id))
})

watch(editMode, (value) => {
  if (!value || !currentView.value) return
  editColumns.value = currentView.value.columns || 3
  editRows.value = currentView.value.rows || 2
  editLayout.value = (currentView.value.layout || currentView.value.widgets.map((id) => ({ widget: id, colSpan: 1, rowSpan: 1 }))).map((i) => ({
    widget: i.widget,
    colSpan: i.colSpan || 1,
    rowSpan: i.rowSpan || 1,
  }))
})

function toggleEdit() {
  editMode.value = !editMode.value
}

function addWidgetToView() {
  if (!widgetToAdd.value) return
  editLayout.value.push({ widget: widgetToAdd.value as WidgetId, colSpan: 1, rowSpan: 1 })
  widgetToAdd.value = ''
}

function removeLayoutItem(i: number) {
  editLayout.value.splice(i, 1)
}

function titleFor(id: string) {
  const titles: Record<string, string> = {
    gmail: 'Gmail',
    calendar: 'Agenda',
    github_issues: 'Issues & PR',
    github_actions: 'GitHub Actions',
    github_repos: 'GitHub — Dépôts (issues/PR)',
    github_stars: 'GitHub — Stars',
    weather: 'Météo',
    jellyfin: 'Jellyfin',
    jellyfin_last: 'Jellyfin — Dernier visionnage',
    librariesio: 'Libraries.io',
    free_games: 'Jeux gratuits',
    steam: 'Steam — Bibliothèque',
  }
  return titles[id] || id
}

async function saveViewLayout() {
  if (!currentView.value) return
  savingLayout.value = true
  try {
    const updatedView = {
      ...currentView.value,
      columns: editColumns.value,
      rows: editRows.value,
      layout: editLayout.value.map((i) => ({ widget: i.widget, colSpan: i.colSpan, rowSpan: i.rowSpan })),
      widgets: editLayout.value.map((i) => i.widget),
    }
    const views = viewsState.views.map((v) => (v.id === currentView.value!.id ? updatedView : v))
    await apiSend('PUT', '/api/settings', { views })
    const s = await apiGet<any>('/api/settings')
    viewsState.views = Array.isArray(s.views) ? s.views : viewsState.views
    editMode.value = false
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
  } finally {
    savingLayout.value = false
  }
}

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