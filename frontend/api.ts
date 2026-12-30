import type { Settings, WeatherCity } from './types'

async function parseError(res: Response): Promise<string> {
  try {
    const data = await res.json()
    if (data && typeof data.error === 'string') return data.error
  } catch {
    // ignore
  }
  const text = await res.text().catch(() => '')
  return text || `HTTP ${res.status}`
}

export async function apiGet<T>(path: string): Promise<T> {
  const res = await fetch(path, { headers: { Accept: 'application/json' } })
  if (!res.ok) throw new Error(await parseError(res))
  return (await res.json()) as T
}

export async function apiSend<T>(method: 'POST' | 'PUT' | 'DELETE', path: string, body?: unknown): Promise<T> {
  const res = await fetch(path, {
    method,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  })
  if (!res.ok) throw new Error(await parseError(res))
  if (res.status === 204) return undefined as T
  return (await res.json()) as T
}

export async function apiUploadGoogleJson(file: File): Promise<{ clientId: string }> {
  const fd = new FormData()
  fd.append('file', file)
  const res = await fetch('/api/settings/google-client-json', { method: 'POST', body: fd })
  if (!res.ok) throw new Error(await parseError(res))
  return (await res.json()) as { clientId: string }
}

export async function testService(service: 'github' | 'jellyfin' | 'librariesio' | 'roblox' | 'retroachievements'): Promise<{ ok: boolean; message: string }> {
  return apiSend<{ ok: boolean; message: string }>('POST', `/api/settings/test/${service}`, {})
}

export async function searchCities(q: string): Promise<WeatherCity[]> {
  if (!q.trim()) return []
  return apiGet<WeatherCity[]>(`/api/weather/cities?q=${encodeURIComponent(q)}`)
}

export async function searchLibraries(q: string): Promise<{ platform: string; name: string; description: string }[]> {
  if (!q.trim()) return []
  return apiGet<{ platform: string; name: string; description: string }[]>(`/api/librariesio/search?q=${encodeURIComponent(q)}`)
}

export async function listGithubRepos(): Promise<{ fullName: string; private: boolean; archived: boolean; fork: boolean }[]> {
  return apiGet<{ fullName: string; private: boolean; archived: boolean; fork: boolean }[]>('/api/github/repos')
}

export async function getIntegrationStatus(): Promise<Record<string, { connected: boolean; configured: boolean; email?: string }>> {
  return apiGet<Record<string, { connected: boolean; configured: boolean; email?: string }>>('/api/integrations/status')
}

export type { Settings }