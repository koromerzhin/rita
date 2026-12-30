const TOPIC = 'https://rita.traefik.me/topics/widgets'

let current: EventSource | null = null

export function startMercure(onWidgetUpdated: (id: string) => void): EventSource {
  if (current) {
    try { current.close() } catch { /* ignore */ }
    current = null
  }
  const url = '/.well-known/mercure?topic=' + encodeURIComponent(TOPIC)
  const es = new EventSource(url)
  es.onmessage = (event: MessageEvent) => {
    try {
      const payload = JSON.parse(event.data)
      if (payload && payload.type === 'widget.updated' && typeof payload.widget === 'string') {
        onWidgetUpdated(payload.widget)
      }
    } catch {
      // ignore malformed
    }
  }
  current = es
  return es
}

export function stopMercure(): void {
  if (current) {
    try { current.close() } catch { /* ignore */ }
    current = null
  }
}