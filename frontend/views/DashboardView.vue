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
          <label>Grille automatique</label>
          <span class="hint">{{ editColumns }} colonnes × {{ editRows }} lignes</span>
        </div>
        <div class="field">
          <label>Ajouter une carte</label>
          <select v-model="widgetToAdd" @change="addWidgetToView">
            <option value="">— choisir —</option>
            <option v-for="card in availableCardsToAdd" :key="card.value" :value="card.value">{{ card.label }}</option>
          </select>
        </div>
        <span class="hint" v-if="savingLayout">Enregistrement…</span>
      </div>
    </div>

    <div ref="viewGridRef" class="grid view-grid" :class="{ editing: editMode }" :style="gridStyle">
      <div
        v-for="(item, i) in displayItems"
        :key="item.widgetId"
        class="widget-group"
        :style="gridItemStyle(item)"
        :draggable="!editMode"
        @dragstart="onDragStart(item.widgetId)"
        @dragover.prevent="onDragOver(item.widgetId)"
        @drop.prevent="onDrop(item.widgetId)"
        @dragend="onDragEnd"
        :class="{ dragging: draggedId === item.widgetId, dragover: dragOverId === item.widgetId, editing: editMode }"
      @mousedown="editMode ? startEditDrag($event, i, 'move') : undefined"
      >
        <template v-if="item.widgetId === 'jellyfin' && !(item as any).part && item.meta?.enabled !== false">
          <JellyfinCountsWidget :key="item.widgetId + '-counts'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinPlayingWidget :key="item.widgetId + '-playing'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinMoviesWidget :key="item.widgetId + '-movies'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinEpisodesWidget :key="item.widgetId + '-episodes'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinSeriesWidget :key="item.widgetId + '-series'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <JellyfinRecentWidget :key="item.widgetId + '-recent'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
        </template>
        <template v-else-if="item.widgetId === 'free_games' && item.meta?.enabled !== false">
          <FreeGamesOnlyWidget v-if="!(item as any).part || (item as any).part === 'free'" :key="item.widgetId + '-free'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
          <PcPromosWidget v-if="(item as any).part === 'promos'" :key="item.widgetId + '-promos'" :widget="item.meta" :syncing="!!state.syncingIds[item.widgetId]" @refresh="onRefresh(item.widgetId)" />
        </template>
        <component
          v-else-if="item.meta?.enabled !== false"
          :is="componentForItem(item)"
          :key="item.widgetId"
          :widget="item.meta"
          :syncing="!!state.syncingIds[item.widgetId]"
          @refresh="onRefresh(item.widgetId)"
        />
        <template v-if="editMode">
          <button class="edit-remove" type="button" @mousedown.stop @click="removeLayoutItem(i)" title="Supprimer">✕</button>
          <div class="resize-handle resize-nw" @mousedown.stop="startEditDrag($event, i, 'resize', 'nw')"></div>
          <div class="resize-handle resize-n" @mousedown.stop="startEditDrag($event, i, 'resize', 'n')"></div>
          <div class="resize-handle resize-ne" @mousedown.stop="startEditDrag($event, i, 'resize', 'ne')"></div>
          <div class="resize-handle resize-e" @mousedown.stop="startEditDrag($event, i, 'resize', 'e')"></div>
          <div class="resize-handle resize-se" @mousedown.stop="startEditDrag($event, i, 'resize', 'se')"></div>
          <div class="resize-handle resize-s" @mousedown.stop="startEditDrag($event, i, 'resize', 's')"></div>
          <div class="resize-handle resize-sw" @mousedown.stop="startEditDrag($event, i, 'resize', 'sw')"></div>
          <div class="resize-handle resize-w" @mousedown.stop="startEditDrag($event, i, 'resize', 'w')"></div>
        </template>
      </div>
    </div>
    <div v-if="currentView && !displayItems.length && !state.loading" class="empty">Aucune carte dans cette vue. Cliquez sur « Modifier la vue » pour en ajouter.</div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { state, syncWidget } from '../stores/dashboard'
import { viewsState, viewBySlug } from '../stores/views'
import { apiGet, apiSend } from '../api'
import type { ViewConfig, ViewLayoutItem, WidgetId } from '../types'
import GmailWidget from '../components/GmailWidget.vue'
import CalendarFullWidget from '../components/CalendarFullWidget.vue'
import CalendarWidget from '../components/CalendarWidget.vue'
import GithubIssuesWidget from '../components/GithubIssuesWidget.vue'
import GithubActionsWidget from '../components/GithubActionsWidget.vue'
import GithubRepoCountsWidget from '../components/GithubRepoCountsWidget.vue'
import GithubStarsWidget from '../components/GithubStarsWidget.vue'
import GithubReleasesWidget from '../components/GithubReleasesWidget.vue'
import GithubCommitsWidget from '../components/GithubCommitsWidget.vue'
import GithubSecurityWidget from '../components/GithubSecurityWidget.vue'
import GithubDependabotWidget from '../components/GithubDependabotWidget.vue'
import GithubCodeScanningWidget from '../components/GithubCodeScanningWidget.vue'
import GithubSecretScanningWidget from '../components/GithubSecretScanningWidget.vue'
import GithubTagsBranchesWidget from '../components/GithubTagsBranchesWidget.vue'
import WeatherWidget from '../components/WeatherWidget.vue'
import JellyfinWidget from '../components/JellyfinWidget.vue'
import JellyfinCountsWidget from '../components/JellyfinCountsWidget.vue'
import JellyfinPlayingWidget from '../components/JellyfinPlayingWidget.vue'
import JellyfinMoviesWidget from '../components/JellyfinMoviesWidget.vue'
import JellyfinEpisodesWidget from '../components/JellyfinEpisodesWidget.vue'
import JellyfinSeriesWidget from '../components/JellyfinSeriesWidget.vue'
import JellyfinRecentWidget from '../components/JellyfinRecentWidget.vue'
import JellyfinStatsWidget from '../components/JellyfinStatsWidget.vue'
import JellyfinCollectionsWidget from '../components/JellyfinCollectionsWidget.vue'
import JellyfinServerWidget from '../components/JellyfinServerWidget.vue'
import JellyfinLastWatchedWidget from '../components/JellyfinLastWatchedWidget.vue'
import LibrariesIoWidget from '../components/LibrariesIoWidget.vue'
import FreeGamesWidget from '../components/FreeGamesWidget.vue'
import SteamWidget from '../components/SteamWidget.vue'
import SteamAccountWidget from '../components/SteamAccountWidget.vue'
import RobloxWidget from '../components/RobloxWidget.vue'
import RetroAchievementsWidget from '../components/RetroAchievementsWidget.vue'
import ContactsWidget from '../components/ContactsWidget.vue'
import ContactsListWidget from '../components/ContactsListWidget.vue'

import FreeGamesOnlyWidget from '../components/FreeGamesOnlyWidget.vue'
import PcPromosWidget from '../components/PcPromosWidget.vue'

const props = defineProps<{ only?: string[]; slug?: string }>()

const currentView = computed(() => {
  if (props.slug) return viewBySlug(props.slug)
  const d = state.dashboardLayout
  return {
    id: 'dashboard',
    name: 'Tableau de bord',
    slug: '',
    widgets: d?.widgets || state.widgets.map((w) => w.id),
    columns: d?.columns || 3,
    rows: d?.rows || 2,
    layout: d?.layout,
  }
})
const viewWidgetIds = computed(() => props.only?.length ? props.only : (currentView.value?.widgets || []))

const renderItems = computed(() => {
  const ids = viewWidgetIds.value
  const base = (props.slug ? state.widgets.filter((w) => ids.includes(w.id)) : (!ids.length ? state.widgets : state.widgets.filter((w) => ids.includes(w.id))))
  if (currentView.value?.layout?.length) {
    return currentView.value.layout
      .map((l) => {
        const meta = state.widgets.find((w) => w.id === l.widget)
        if (!meta || meta.enabled === false) return null
        return { widgetId: l.widget, part: (l as any).part, meta, colSpan: l.colSpan, rowSpan: l.rowSpan, colStart: l.colStart, rowStart: l.rowStart }
      })
      .filter(Boolean) as { widgetId: string; part?: string; meta: any; colSpan: number; rowSpan: number; colStart?: number; rowStart?: number }[]
  }
  return base.map((w) => ({ widgetId: w.id, meta: w, colSpan: 1, rowSpan: 1 }))
})

const displayItems = computed(() => {
  if (!editMode.value) return renderItems.value
  return editLayout.value
    .map((l) => {
      const meta = metaFor(l.widget)
      if (meta?.enabled === false) return null
      return { widgetId: l.widget, part: (l as any).part, meta, colSpan: l.colSpan || 1, rowSpan: l.rowSpan || 1, colStart: l.colStart, rowStart: l.rowStart }
    })
    .filter(Boolean) as { widgetId: string; part?: string; meta: any; colSpan: number; rowSpan: number; colStart?: number; rowStart?: number }[]
})

const gridStyle = computed(() => {
  const cols = editMode.value ? editColumns.value : currentView.value?.columns
  const rows = editMode.value ? editRows.value : currentView.value?.rows
  if (!cols) return {}
  return {
    gridTemplateColumns: `repeat(${cols}, minmax(0, 1fr))`,
    gridTemplateRows: rows ? `repeat(${rows}, minmax(120px, auto))` : undefined,
  }
})

function gridItemStyle(item: { colSpan: number; rowSpan: number; colStart?: number; rowStart?: number }) {
  if (item.colStart && item.rowStart) {
    return {
      gridColumn: `${item.colStart} / span ${item.colSpan}`,
      gridRow: `${item.rowStart} / span ${item.rowSpan}`,
    }
  }
  return {
    gridColumn: `span ${item.colSpan}`,
    gridRow: `span ${item.rowSpan}`,
  }
}

const editGridStyle = computed(() => ({
  gridTemplateColumns: `repeat(${editColumns.value}, 1fr)`,
  gridTemplateRows: `repeat(${editRows.value}, 120px)`,
  position: 'relative' as const,
  height: `${editRows.value * 120}px`,
}))

function editItemStyle(item: { colStart?: number; colSpan: number; rowStart?: number; rowSpan: number }) {
  const cols = editColumns.value
  const rows = editRows.value
  const c = item.colStart || 1
  const r = item.rowStart || 1
  return {
    left: `${((c - 1) / cols) * 100}%`,
    top: `${((r - 1) / rows) * 100}%`,
    width: `${(item.colSpan / cols) * 100}%`,
    height: `${(item.rowSpan / rows) * 100}%`,
  }
}

const viewGridRef = ref<HTMLElement | null>(null)
const editMode = ref(false)
const savingLayout = ref(false)
const widgetToAdd = ref('')
const editColumns = ref(3)
const editRows = ref(2)
const editLayout = ref<{ widget: WidgetId; part?: string; colSpan: number; rowSpan: number; colStart?: number; rowStart?: number }[]>([])

const jellyfinParts: { part: string; label: string }[] = [
  { part: 'counts', label: 'Jellyfin — Compteurs' },
  { part: 'playing', label: 'Jellyfin — En cours' },
  { part: 'movies', label: 'Jellyfin — Films' },
  { part: 'episodes', label: 'Jellyfin — Épisodes' },
  { part: 'series', label: 'Jellyfin — Séries' },
  { part: 'recent', label: 'Jellyfin — Récents' },
  { part: 'stats', label: 'Jellyfin — Statistiques' },
  { part: 'collections', label: 'Jellyfin — Collections' },
  { part: 'server', label: 'Jellyfin — Serveur' },
]

const availableCardsToAdd = computed(() => {
  const used = new Set(editLayout.value.map((i) => i.widget + ':' + (i.part || '')))
  const cards: { value: string; label: string }[] = []
  for (const id of Object.keys(map) as WidgetId[]) {
    if (id === 'jellyfin') {
      for (const p of jellyfinParts) {
        if (!used.has('jellyfin:' + p.part)) cards.push({ value: 'jellyfin:' + p.part, label: p.label })
      }
    } else if (id === 'steam') {
      if (!used.has('steam:account')) cards.push({ value: 'steam:account', label: 'Steam — Compte' })
    } else if (id === 'free_games') {
      const freeParts = [
        { part: 'free', label: 'Jeux gratuits PC' },
        { part: 'promos', label: 'Promos PC (Steam)' },
      ]
      for (const p of freeParts) {
        if (!used.has('free_games:' + p.part)) cards.push({ value: 'free_games:' + p.part, label: p.label })
      }
    } else if (!used.has(id + ':')) {
      cards.push({ value: id, label: titleFor(id) })
    }
  }
  return cards
})

watch(editMode, (value) => {
  if (!value || !currentView.value) return
  editColumns.value = currentView.value.columns || 3
  editRows.value = currentView.value.rows || 2
  editLayout.value = (currentView.value.layout || currentView.value.widgets.map((id) => ({ widget: id, colSpan: 1, rowSpan: 1 }))).map((i: any) => ({
    widget: i.widget,
    part: i.part,
    colSpan: i.colSpan || 1,
    rowSpan: i.rowSpan || 1,
    colStart: i.colStart,
    rowStart: i.rowStart,
  }))
  ensurePositions(editLayout.value, editColumns.value, editRows.value)
  autoGridSize()
})

const dragState = ref<{ index: number; mode: 'move' | 'resize'; dir: string; offsetCol: number; offsetRow: number; startCol: number; startRow: number; startW: number; startH: number } | null>(null)

function overlaps(a: { colStart: number; rowStart: number; colSpan: number; rowSpan: number }, b: { colStart: number; rowStart: number; colSpan: number; rowSpan: number }) {
  return a.colStart < b.colStart + b.colSpan && a.colStart + a.colSpan > b.colStart &&
    a.rowStart < b.rowStart + b.rowSpan && a.rowStart + a.rowSpan > b.rowStart
}

function canPlace(items: any[], ignoreIndex: number, c: number, r: number, w: number, h: number, cols: number, rows: number) {
  if (c < 1 || r < 1 || c + w - 1 > cols || r + h - 1 > rows) return false
  for (let i = 0; i < items.length; i++) {
    if (i === ignoreIndex) continue
    const o = items[i]
    if (!o.colStart || !o.rowStart) continue
    if (overlaps({ colStart: c, rowStart: r, colSpan: w, rowSpan: h }, o)) return false
  }
  return true
}

function ensurePositions(items: any[], cols: number, rows: number) {
  for (let i = 0; i < items.length; i++) {
    const it = items[i]
    if (it.colStart && it.rowStart) continue
    let placed = false
    for (let r = 1; r <= rows && !placed; r++) {
      for (let c = 1; c <= cols; c++) {
        if (canPlace(items, i, c, r, it.colSpan || 1, it.rowSpan || 1, cols, rows)) {
          it.colStart = c
          it.rowStart = r
          placed = true
          break
        }
      }
    }
    if (!placed) {
      it.colStart = 1
      it.rowStart = rows + 1
    }
  }
}

function findEmpty(items: any[], cols: number, rows: number, w: number, h: number, ignoreIndex = -1) {
  for (let r = 1; r <= rows; r++) {
    for (let c = 1; c <= cols; c++) {
      if (canPlace(items, ignoreIndex, c, r, w, h, cols, rows)) return { c, r }
    }
  }
  return null
}

function resolveOverlaps() {
  ensurePositions(editLayout.value, editColumns.value, editRows.value)
  let guard = 0
  while (guard < 50) {
    guard++
    let changed = false
    for (let i = 0; i < editLayout.value.length; i++) {
      for (let j = 0; j < i; j++) {
        if (overlaps(editLayout.value[i] as any, editLayout.value[j] as any)) {
          const it = editLayout.value[i]
          let pos = findEmpty(editLayout.value, editColumns.value, editRows.value, it.colSpan || 1, it.rowSpan || 1, i)
          if (!pos) {
            if (editRows.value < 12) {
              editRows.value++
              pos = findEmpty(editLayout.value, editColumns.value, editRows.value, it.colSpan || 1, it.rowSpan || 1, i)
            }
          }
          if (pos) {
            it.colStart = pos.c
            it.rowStart = pos.r
            changed = true
          }
        }
      }
    }
    if (!changed) break
  }
  autoGridSize()
}

function autoGridSize() {
  let maxC = 1
  let maxR = 1
  for (const it of editLayout.value) {
    maxC = Math.max(maxC, (it.colStart || 1) + (it.colSpan || 1) - 1)
    maxR = Math.max(maxR, (it.rowStart || 1) + (it.rowSpan || 1) - 1)
  }
  editColumns.value = Math.min(12, Math.max(3, maxC || 1))
  editRows.value = Math.min(12, Math.max(2, maxR || 1))
}

function startEditDrag(e: MouseEvent, index: number, mode: 'move' | 'resize', dir = 'se') {
  e.preventDefault()
  e.stopPropagation()
  const rect = viewGridRef.value?.getBoundingClientRect()
  if (!rect) return
  const item = editLayout.value[index]
  const mouseCol = ((e.clientX - rect.left) / rect.width) * editColumns.value
  const mouseRow = ((e.clientY - rect.top) / rect.height) * editRows.value
  dragState.value = {
    index,
    mode,
    dir,
    offsetCol: mouseCol - (item.colStart || 1),
    offsetRow: mouseRow - (item.rowStart || 1),
    startCol: item.colStart || 1,
    startRow: item.rowStart || 1,
    startW: item.colSpan || 1,
    startH: item.rowSpan || 1,
  }
  window.addEventListener('mousemove', onEditMouseMove)
  window.addEventListener('mouseup', onEditMouseUp)
}

function onEditMouseMove(e: MouseEvent) {
  if (!dragState.value) return
  const rect = viewGridRef.value?.getBoundingClientRect()
  if (!rect) return
  const ds = dragState.value
  const item = editLayout.value[ds.index]
  let cols = editColumns.value
  let rows = editRows.value
  const mouseCol = ((e.clientX - rect.left) / rect.width) * cols
  const mouseRow = ((e.clientY - rect.top) / rect.height) * rows
  const mouseC = Math.round(mouseCol)
  const mouseR = Math.round(mouseRow)
  if (ds.mode === 'move') {
    const spanW = item.colSpan || 1
    const spanH = item.rowSpan || 1
    let gridCols = cols
    let gridRows = rows
    let newCol = Math.round(mouseCol - ds.offsetCol)
    let newRow = Math.round(mouseRow - ds.offsetRow)
    if (newCol + spanW - 1 > gridCols) gridCols = Math.min(12, newCol + spanW - 1)
    if (newRow + spanH - 1 > gridRows) gridRows = Math.min(12, newRow + spanH - 1)
    if (gridCols !== cols) editColumns.value = gridCols
    if (gridRows !== rows) editRows.value = gridRows
    cols = editColumns.value
    rows = editRows.value
    newCol = Math.max(1, Math.min(cols - spanW + 1, newCol))
    newRow = Math.max(1, Math.min(rows - spanH + 1, newRow))
    item.colStart = newCol
    item.rowStart = newRow
    autoGridSize()
    return
  }
  const dir = ds.dir
  const left = dir.includes('w')
  const right = dir.includes('e')
  const top = dir.includes('n')
  const bottom = dir.includes('s')
  let c = ds.startCol
  let r = ds.startRow
  let w = ds.startW
  let h = ds.startH
  if (left) {
    const newC = Math.max(1, Math.min(ds.startCol + ds.startW - 1, mouseC))
    w = ds.startCol + ds.startW - newC
    c = newC
  }
  if (right) {
    const desiredW = Math.max(1, mouseC - ds.startCol + 1)
    if (ds.startCol + desiredW - 1 > cols) {
      editColumns.value = Math.min(12, ds.startCol + desiredW - 1)
    }
    cols = editColumns.value
    w = Math.max(1, Math.min(cols - ds.startCol + 1, desiredW))
  }
  if (top) {
    const newR = Math.max(1, Math.min(ds.startRow + ds.startH - 1, mouseR))
    h = ds.startRow + ds.startH - newR
    r = newR
  }
  if (bottom) {
    const desiredH = Math.max(1, mouseR - ds.startRow + 1)
    if (ds.startRow + desiredH - 1 > rows) {
      editRows.value = Math.min(12, ds.startRow + desiredH - 1)
    }
    rows = editRows.value
    h = Math.max(1, Math.min(rows - ds.startRow + 1, desiredH))
  }
  w = Math.max(1, Math.min(cols, w))
  h = Math.max(1, Math.min(rows, h))
  c = Math.max(1, Math.min(cols - w + 1, c))
  r = Math.max(1, Math.min(rows - h + 1, r))
  item.colStart = c
  item.rowStart = r
  item.colSpan = w
  item.rowSpan = h
  autoGridSize()
}

function onEditMouseUp(e: MouseEvent) {
  const ds = dragState.value
  if (ds && ds.mode === 'move') {
    const item = editLayout.value[ds.index]
    const rect = viewGridRef.value?.getBoundingClientRect()
    let targetIndex = -1
    if (rect) {
      const cols = editColumns.value
      const rows = editRows.value
      const mouseCol = Math.round(((e.clientX - rect.left) / rect.width) * cols)
      const mouseRow = Math.round(((e.clientY - rect.top) / rect.height) * rows)
      targetIndex = editLayout.value.findIndex((other, i) => {
        if (i === ds.index) return false
        const oc = other.colStart || 1
        const or = other.rowStart || 1
        const ow = other.colSpan || 1
        const oh = other.rowSpan || 1
        return mouseCol >= oc && mouseCol < oc + ow && mouseRow >= or && mouseRow < or + oh
      })
    }
    if (targetIndex < 0) {
      targetIndex = editLayout.value.findIndex((other, i) => i !== ds.index && overlaps(item as any, other as any))
    }
    if (targetIndex >= 0) {
      const other = editLayout.value[targetIndex]
      const tmp = { colStart: item.colStart, rowStart: item.rowStart, colSpan: item.colSpan, rowSpan: item.rowSpan }
      item.colStart = other.colStart
      item.rowStart = other.rowStart
      item.colSpan = other.colSpan
      item.rowSpan = other.rowSpan
      other.colStart = tmp.colStart
      other.rowStart = tmp.rowStart
      other.colSpan = tmp.colSpan
      other.rowSpan = tmp.rowSpan
    }
  }
  resolveOverlaps()
  autoGridSize()
  void persistViewLayout()
  dragState.value = null
  window.removeEventListener('mousemove', onEditMouseMove)
  window.removeEventListener('mouseup', onEditMouseUp)
}

function toggleEdit() {
  editMode.value = !editMode.value
}

function addWidgetToView() {
  if (!widgetToAdd.value) return
  const [widgetId, part] = widgetToAdd.value.split(':')
  let pos = findEmpty(editLayout.value, editColumns.value, editRows.value, 1, 1)
  if (!pos) {
    editRows.value = Math.min(12, editRows.value + 1)
    pos = findEmpty(editLayout.value, editColumns.value, editRows.value, 1, 1)
  }
  if (!pos) return
  editLayout.value.push({ widget: widgetId as WidgetId, part: part || undefined, colSpan: 1, rowSpan: 1, colStart: pos.c, rowStart: pos.r })
  autoGridSize()
  widgetToAdd.value = ''
  void persistViewLayout()
}

function removeLayoutItem(i: number) {
  editLayout.value.splice(i, 1)
  autoGridSize()
  void persistViewLayout()
}

function metaFor(id: string) {
  return state.widgets.find((w: any) => w.id === id) || { id, title: id, enabled: true }
}

function titleFor(id: string) {
  const titles: Record<string, string> = {
    gmail: 'Gmail',
    calendar: 'Agenda',
    github_issues: 'Issues & PR',
    github_actions: 'GitHub Actions',
    github_repos: 'GitHub — Dépôts (issues/PR)',
    github_stars: 'GitHub — Stars',
    github_releases: 'GitHub — Releases',
    github_commits: 'GitHub — Commits récents',
    github_security: 'GitHub — Security advisories',
    github_dependabot: 'GitHub — Dependabot alerts',
    github_code_scanning: 'GitHub — Code scanning',
    github_secret_scanning: 'GitHub — Secret scanning',
    github_tags_branches: 'GitHub — Tags & branches',
    weather: 'Météo',
    jellyfin: 'Jellyfin',
    jellyfin_last: 'Jellyfin — Dernier visionnage',
    librariesio: 'Libraries.io',
    free_games: 'Jeux gratuits',
    steam: 'Steam — Bibliothèque',
    roblox: 'Roblox — Compte & amis',
    retroachievements: 'RetroAchievements',
    calendar_full: 'Calendrier',
  }
  return titles[id] || id
}

async function persistViewLayout() {
  if (!currentView.value) return
  savingLayout.value = true
  try {
    const cols = editColumns.value
    const rows = editRows.value
    const clampedLayout = editLayout.value.map((i) => {
      const colSpan = Math.max(1, Math.min(cols, i.colSpan || 1))
      const rowSpan = Math.max(1, Math.min(rows, i.rowSpan || 1))
      const colStart = Math.max(1, Math.min(cols - colSpan + 1, i.colStart || 1))
      const rowStart = Math.max(1, Math.min(rows - rowSpan + 1, i.rowStart || 1))
      const entry: any = { widget: i.widget, colSpan, rowSpan, colStart, rowStart }
      if ((i as any).part) entry.part = (i as any).part
      return entry
    })
    const updatedView = {
      ...currentView.value,
      columns: cols,
      rows: rows,
      layout: clampedLayout,
      widgets: clampedLayout.map((i) => i.widget),
    }
    if (props.slug) {
      const views = viewsState.views.map((v) => (v.id === currentView.value!.id ? updatedView : v))
      await apiSend('PUT', '/api/settings', { views })
      const s = await apiGet<any>('/api/settings')
      viewsState.views = Array.isArray(s.views) ? s.views : viewsState.views
    } else {
      await apiSend('PUT', '/api/settings', { dashboard: updatedView })
      state.dashboardLayout = {
        columns: updatedView.columns,
        rows: updatedView.rows,
        layout: updatedView.layout,
        widgets: updatedView.widgets,
      }
    }
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
  } finally {
    savingLayout.value = false
  }
}

async function saveViewLayout() {
  await persistViewLayout()
  editMode.value = false
}

const map: Record<string, any> = {
  gmail: GmailWidget,
  calendar: CalendarWidget,
  github_issues: GithubIssuesWidget,
  github_actions: GithubActionsWidget,
  github_repos: GithubRepoCountsWidget,
  github_stars: GithubStarsWidget,
  github_releases: GithubReleasesWidget,
  github_commits: GithubCommitsWidget,
  github_security: GithubSecurityWidget,
  github_dependabot: GithubDependabotWidget,
  github_code_scanning: GithubCodeScanningWidget,
  github_secret_scanning: GithubSecretScanningWidget,
  github_tags_branches: GithubTagsBranchesWidget,
  weather: WeatherWidget,
  jellyfin: JellyfinWidget,
  librariesio: LibrariesIoWidget,
  free_games: FreeGamesWidget,
  steam: SteamWidget,
  roblox: RobloxWidget,
  retroachievements: RetroAchievementsWidget,
  jellyfin_last: JellyfinLastWatchedWidget,
  contacts: ContactsWidget,
  contacts_list: ContactsListWidget,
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

function componentForItem(item: { widgetId: string; part?: string }) {
  if (item.widgetId === 'jellyfin' && item.part) {
    const partMap: Record<string, any> = {
      counts: JellyfinCountsWidget,
      playing: JellyfinPlayingWidget,
      movies: JellyfinMoviesWidget,
      episodes: JellyfinEpisodesWidget,
      series: JellyfinSeriesWidget,
      recent: JellyfinRecentWidget,
      stats: JellyfinStatsWidget,
      collections: JellyfinCollectionsWidget,
      server: JellyfinServerWidget,
    }
    return partMap[item.part] || null
  }
  if (item.widgetId === 'free_games' && item.part) {
    const partMap: Record<string, any> = {
      free: FreeGamesOnlyWidget,
      promos: PcPromosWidget,
    }
    return partMap[item.part] || null
  }
  if (item.widgetId === 'steam' && item.part) {
    const partMap: Record<string, any> = {
      account: SteamAccountWidget,
    }
    return partMap[item.part] || null
  }
  if (item.widgetId === 'calendar_full') {
    return CalendarFullWidget
  }
  return componentFor(item.widgetId)
}

function componentFor(id: string) {
  return map[id]
}

function onRefresh(id: string) {
  void syncWidget(id as any)
}
</script>
<style scoped>
.widget-group { cursor: default; position: relative; }
.widget-group.editing { cursor: move; }
.widget-group.editing > * { pointer-events: none; }
.widget-group.editing .edit-remove,
.widget-group.editing .resize-handle { pointer-events: auto; }
.widget-group.dragging { opacity: 0.5; }
.widget-group.dragover { outline: 2px dashed var(--accent); border-radius: 8px; }
</style>