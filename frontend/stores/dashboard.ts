import { reactive } from 'vue'
import type { DashboardResponse, WidgetId, WidgetMeta, Settings } from '../types'
import { apiGet, apiSend } from '../api'

export const state = reactive<{
  theme: 'dark' | 'light'
  settings: { jellyfinCounts: { movies: boolean; series: boolean; episodes: boolean; songs: boolean; collections: boolean } }
  dashboardLayout: { columns: number; rows: number; layout: { widget: WidgetId; part?: string; colSpan: number; rowSpan: number; colStart?: number; rowStart?: number }[]; widgets: WidgetId[] } | null
  widgets: WidgetMeta[]
  loading: boolean
  syncingIds: Record<string, boolean>
  syncAllPending: boolean
  lastError: string | null
  lastMercureReceivedAt: Record<string, number>
  mercureConnected: boolean
}>({
  theme: 'dark',
  settings: { jellyfinCounts: { movies: true, series: true, episodes: true, songs: false, collections: true } },
  dashboardLayout: null,
  widgets: [],
  loading: false,
  syncingIds: {},
  syncAllPending: false,
  lastError: null,
  lastMercureReceivedAt: {},
  mercureConnected: false,
})

function applyThemeDom(theme: 'dark' | 'light') {
  document.documentElement.dataset.theme = theme
}

export async function loadDashboard(): Promise<void> {
  state.loading = true
  try {
    const data = await apiGet<DashboardResponse>('/api/dashboard')
    state.widgets = (data.widgets || []).slice().sort((a, b) => a.order - b.order)
    state.theme = data.theme || 'dark'
    if (data.settings?.jellyfinCounts) state.settings.jellyfinCounts = data.settings.jellyfinCounts
    state.dashboardLayout = (data as any).dashboard || null
    applyThemeDom(state.theme)
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
  } finally {
    state.loading = false
  }
}

export async function applyTheme(theme: 'dark' | 'light'): Promise<void> {
  const prev = state.theme
  state.theme = theme
  applyThemeDom(theme)
  try {
    await apiSend('PUT', '/api/settings', { theme })
  } catch {
    state.theme = prev
    applyThemeDom(prev)
  }
}

export async function refreshSingleWidget(id: string): Promise<void> {
  try {
    const w = await apiGet<WidgetMeta>(`/api/widgets/${id}`)
    const idx = state.widgets.findIndex((x) => x.id === id)
    if (idx >= 0) {
      const order = state.widgets[idx].order
      state.widgets[idx] = { ...w, order: w.order ?? order }
      state.widgets.sort((a, b) => a.order - b.order)
    } else {
      state.widgets.push(w)
      state.widgets.sort((a, b) => a.order - b.order)
    }
    state.lastMercureReceivedAt[id] = Date.now()
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
  }
}

export async function syncWidget(id: WidgetId): Promise<void> {
  state.syncingIds[id] = true
  const receivedBefore = state.lastMercureReceivedAt[id] || 0
  let apiFailed = false
  try {
    await apiSend('POST', `/api/widgets/${id}/sync`, {})
  } catch (e) {
    apiFailed = true
    state.lastError = e instanceof Error ? e.message : String(e)
    state.syncingIds[id] = false
  }
  if (apiFailed) return
  window.setTimeout(async () => {
    if ((state.lastMercureReceivedAt[id] || 0) === receivedBefore) {
      await refreshSingleWidget(id)
    }
    state.syncingIds[id] = false
  }, 5000)
}

export async function syncAll(): Promise<void> {
  state.syncAllPending = true
  const before = Date.now()
  const receivedSnapshot = Object.keys(state.lastMercureReceivedAt).length
  try {
    await apiSend('POST', '/api/widgets/sync-all', {})
  } catch (e) {
    state.lastError = e instanceof Error ? e.message : String(e)
    state.syncAllPending = false
    return
  }
  window.setTimeout(async () => {
    if (Object.keys(state.lastMercureReceivedAt).length === receivedSnapshot) {
      await loadDashboard()
    }
    state.syncAllPending = false
  }, 5000)
}

export { applyThemeDom }