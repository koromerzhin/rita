const rtf = new Intl.RelativeTimeFormat('fr', { numeric: 'auto' })

const UNITS: { unit: Intl.RelativeTimeFormatUnit; ms: number }[] = [
  { unit: 'year', ms: 365 * 24 * 60 * 60 * 1000 },
  { unit: 'month', ms: 30 * 24 * 60 * 60 * 1000 },
  { unit: 'week', ms: 7 * 24 * 60 * 60 * 1000 },
  { unit: 'day', ms: 24 * 60 * 60 * 1000 },
  { unit: 'hour', ms: 60 * 60 * 1000 },
  { unit: 'minute', ms: 60 * 1000 },
  { unit: 'second', ms: 1000 },
]

export function relativeTime(iso: string | null): string {
  if (!iso) return '—'
  const diff = new Date(iso).getTime() - Date.now()
  if (Number.isNaN(diff)) return '—'
  const abs = Math.abs(diff)
  if (abs < 45 * 1000) return 'à l’instant'
  for (const { unit, ms } of UNITS) {
    if (abs >= ms) {
      const value = Math.round(diff / ms)
      if (value === 0) return 'à l’instant'
      return rtf.format(value, unit)
    }
  }
  return 'à l’instant'
}

export function formatDateTime(iso: string): string {
  if (!iso) return ''
  try {
    return new Intl.DateTimeFormat('fr-FR', {
      hour: '2-digit',
      minute: '2-digit',
      day: '2-digit',
      month: '2-digit',
    }).format(new Date(iso))
  } catch {
    return iso
  }
}

export function formatUsd(n: number): string {
  if (Number.isNaN(n)) return '0,00 $'
  return n.toFixed(2).replace('.', ',') + ' $'
}