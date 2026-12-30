export interface CiRepo {
  fullName: string
  status: 'failure' | 'in_progress' | 'success' | 'cancelled' | 'none'
}

export function filterCiRepos<T extends CiRepo>(repos: T[], onlyFailing: boolean): T[] {
  if (!onlyFailing) return repos
  return repos.filter((r) => r.status === 'failure')
}