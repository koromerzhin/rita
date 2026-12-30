import { reactive } from 'vue'
import type { Settings, ViewConfig, WidgetId } from '../types'
import { apiGet } from '../api'

export const viewsState = reactive<{ views: ViewConfig[]; loading: boolean }>({
  views: [],
  loading: false,
})

export async function loadViews(): Promise<void> {
  viewsState.loading = true
  try {
    const s = await apiGet<Settings>('/api/settings')
    viewsState.views = Array.isArray(s.views) ? s.views : []
  } catch {
    viewsState.views = []
  } finally {
    viewsState.loading = false
  }
}

export function viewBySlug(slug: string | undefined): ViewConfig | undefined {
  if (!slug) return undefined
  return viewsState.views.find((v) => v.slug === slug)
}

export function defaultViewWidgets(): WidgetId[] {
  return []
}