export type WidgetId =
  | 'gmail'
  | 'calendar'
  | 'github_issues'
  | 'github_actions'
  | 'github_repos'
  | 'github_stars'
  | 'github_releases'
  | 'github_commits'
  | 'github_security'
  | 'github_dependabot'
  | 'github_code_scanning'
  | 'github_secret_scanning'
  | 'github_tags_branches'
  | 'weather'
  | 'jellyfin'
  | 'librariesio'
  | 'free_games'
  | 'jellyfin_last'
  | 'steam'
  | 'calendar_full'
  | 'roblox'

export type WidgetStatus = 'ok' | 'partial' | 'error' | 'never_synced'

export interface WidgetMeta {
  id: WidgetId
  title: string
  enabled: boolean
  order: number
  intervalSeconds: number
  status: WidgetStatus
  lastSyncAt: string | null
  nextSyncAt: string | null
  errorMessage: string | null
  data: unknown
}

export interface DashboardLayout {
  columns: number
  rows: number
  layout: ViewLayoutItem[]
  widgets: WidgetId[]
}

export interface DashboardResponse {
  theme: 'dark' | 'light'
  settings?: { jellyfinCounts?: { movies: boolean; series: boolean; episodes: boolean; songs: boolean; collections: boolean } }
  dashboard?: DashboardLayout | null
  widgets: WidgetMeta[]
}

export interface RepoFilter {
  mode: 'all' | 'selected'
  repos: string[]
}

export interface TrackedPackage {
  platform: string
  name: string
}

export interface WeatherCity {
  name: string
  admin1?: string
  country?: string
  latitude: number
  longitude: number
  timezone: string
}

export interface WidgetSetting {
  enabled: boolean
  order: number
  intervalSeconds: number
}

export interface ViewLayoutItem {
  widget: WidgetId
  part?: string
  colSpan: number
  rowSpan: number
  colStart?: number
  rowStart?: number
}

export interface ViewConfig {
  id: string
  name: string
  slug: string
  widgets: WidgetId[]
  columns?: number
  rows?: number
  layout?: ViewLayoutItem[]
}

export interface Settings {
  theme: 'dark' | 'light'
  weatherCity?: WeatherCity
  weatherCities: WeatherCity[]
  jellyfinUrl: string
  steamId: string
  robloxUsername: string
  retroachievementsUsername: string
  calendarCountry: string
  calendarDefaultView: string
  calendarFirstDay: number
  jellyfinCounts: { movies: boolean; series: boolean; episodes: boolean; songs: boolean; collections: boolean }
  googleEmail: string | null
  googleAccounts: { email: string; connected: boolean }[]
  issuesRepoFilter: RepoFilter
  ciRepoFilter: RepoFilter
  ciIncludeForks: boolean
  excludeArchived: boolean
  trackedPackages: TrackedPackage[]
  widgets: Record<WidgetId, WidgetSetting>
  views: ViewConfig[]
  secrets: Record<string, { configured: boolean }>
}

export interface GithubIssueItem {
  type: 'issue' | 'pr'
  htmlUrl: string
  title: string
  repoFullName: string
  labels: { name: string; color: string }[]
  updatedAtIso: string
  isReviewRequested: boolean
  draft: boolean
  number: number
}

export interface GithubActionsRepo {
  fullName: string
  status: 'failure' | 'in_progress' | 'success' | 'cancelled' | 'none'
  failingCount: number
  runningCount: number
  successCount: number
  runsUrl: string
  failingWorkflowName?: string
  runs: { name: string; conclusion: string | null; htmlUrl: string }[]
}

export interface GmailMessage {
  id: string
  threadId: string
  fromName: string
  fromEmail: string
  subject: string
  snippet: string
  receivedAtIso: string
  url: string
}

export interface CalendarEvent {
  id: string
  summary: string
  startIso: string
  endIso: string
  allDay: boolean
  location: string
  htmlLink: string
  meetLink: string
}

export interface Holiday {
  date: string
  localName: string
  name: string
}

export interface WeatherCurrent {
  temperature: number
  apparentTemperature: number
  humidity: number
  windSpeed: number
  weatherCode: number
  label: string
  icon: string
}

export interface WeatherAirQuality {
  europeanAqi: number
  category: string
  pm25: number
  pm10: number
  ozone: number
}

export interface WeatherDaily {
  date: string
  weatherCode: number
  label: string
  icon: string
  min: number
  max: number
  precipitationProbability: number
}

export interface JellyfinSession {
  sessionId: string
  itemId: string
  itemName: string
  userName: string
  deviceName: string
  progressPercent: number
  isPaused: boolean
}

export interface JellyfinRecent {
  id: string
  name: string
  type: string
  hasPrimaryImage: boolean
}

export interface LibrariesPackage {
  platform: string
  name: string
  latestVersion: string
  latestReleaseAtIso: string | null
  stars: number
  description: string
  packageManagerUrl: string
  changedSinceLastCheck: boolean
}

export interface FreeGame {
  id: number
  title: string
  worth: string
  thumbnail: string
  url: string
  description: string
  endDateIso: string | null
}

export interface SteamDeal {
  title: string
  salePrice: number
  normalPrice: number
  savingsPercent: number
  thumb: string
  steamAppId: string
  dealRating: number
  steamRatingText: string
  metacriticScore: string
  steamUrl: string
  dealUrl: string
}