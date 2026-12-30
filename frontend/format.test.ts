import { describe, it, expect } from 'vitest'
import { formatUsd, relativeTime } from './format'
import { filterCiRepos } from './utils/widgets'

describe('formatUsd', () => {
  it('formate en dollars avec virgule', () => {
    expect(formatUsd(7.99)).toBe('7,99 $')
  })
})

describe('relativeTime', () => {
  it('contient 5 et min pour il y a 5 minutes', () => {
    const iso = new Date(Date.now() - 5 * 60 * 1000).toISOString()
    const out = relativeTime(iso)
    expect(out).toContain('5')
    expect(out).toContain('min')
  })
})

describe('filterCiRepos', () => {
  it('filtre les dépôts en échec quand onlyFailing', () => {
    const repos = [
      { fullName: 'a/b', status: 'failure' as const },
      { fullName: 'c/d', status: 'success' as const },
    ]
    const out = filterCiRepos(repos, true)
    expect(out).toHaveLength(1)
    expect(out[0].fullName).toBe('a/b')
  })
  it('retourne tous les dépôts sinon', () => {
    const repos = [
      { fullName: 'a/b', status: 'failure' as const },
      { fullName: 'c/d', status: 'success' as const },
    ]
    expect(filterCiRepos(repos, false)).toHaveLength(2)
  })
})