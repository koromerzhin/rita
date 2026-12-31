<template>
  <div class="settings-layout">
    <aside class="settings-nav">
      <a href="#general">Général</a>
      <a href="#google">Google</a>
      <a href="#github">GitHub</a>
      <a href="#weather">Météo</a>
      <a href="#jellyfin">Jellyfin</a>
      <a href="#steam">Steam</a>
      <a href="#roblox">Roblox</a>
      <a href="#retroachievements">RetroAchievements</a>
      <a href="#calendar">Calendrier</a>
      <a href="#librariesio">Libraries.io</a>
      <a href="#widgets">Cartes</a>
      <a href="#views">Vues</a>
    </aside>
    <div>
      <div v-if="message" class="banner" :class="messageOk ? 'banner-info' : 'banner-error'" style="margin-bottom:1rem">
        {{ message }}
      </div>
      <div v-if="googleStatusParam" class="banner banner-info" style="margin-bottom:1rem">
        {{ googleStatusParam }}
      </div>

      <section id="general" class="settings-section">
        <h2>Général</h2>
        <div class="field">
          <label>Thème</label>
          <div class="field-row">
            <label><input type="radio" value="dark" v-model="form.theme" /> Sombre</label>
            <label><input type="radio" value="light" v-model="form.theme" /> Clair</label>
          </div>
        </div>
        <div class="field">
          <label><input type="checkbox" v-model="form.excludeArchived" /> Exclure les dépôts archivés</label>
        </div>
      </section>

      <section id="google" class="settings-section">
        <h2>Google (Gmail + Agenda)</h2>
        <div class="hint">Client OAuth de type Application Web obligatoire. Si votre projet Google Cloud est en mode Test, ajoutez votre adresse Gmail dans Utilisateurs test.</div>
        <div class="hint" style="margin-top:0.5rem">
          <strong>Étapes pour récupérer client_secret.json :</strong>
          <ol style="margin:0.4rem 0 0 1.2rem; padding:0">
            <li>Ouvrez <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">Google Cloud Console → Identifiants</a>.</li>
            <li>Créez un projet (ou sélectionnez-en un), activez les API <em>Gmail</em> et <em>Google Calendar</em>.</li>
            <li>Cliquez « Créer des identifiants » → « ID client OAuth » → type <em>Application Web</em>.</li>
            <li>Dans « Origines JavaScript autorisées » et « URI de redirection autorisés », ajoutez l'URI ci-dessous.</li>
            <li>Téléchargez le fichier JSON (bouton « Télécharger JSON ») puis importez-le ici.</li>
          </ol>
        </div>
        <div class="code-block">
          <span>https://rita.traefik.me/auth/google/callback</span>
          <button class="btn" type="button" @click="copyUri">Copier</button>
        </div>
        <div class="field">
          <label>Importer client_secret.json</label>
          <input type="file" accept=".json,application/json" @change="onGoogleFile" />
          <div v-if="googleClientId" class="status-line status-ok-text">Client ID enregistré : {{ googleClientId }}</div>
        </div>
        <div class="field">
          <label>Comptes Google connectés</label>
          <div v-if="googleAccounts.length" class="repo-list" style="margin-top:0.4rem">
            <div v-for="acc in googleAccounts" :key="acc.email" class="repo-item">
              <span class="status-line" :class="acc.connected ? 'status-ok-text' : 'status-err-text'">
                {{ acc.email }} — {{ acc.connected ? 'Connecté' : 'Non connecté' }}
              </span>
              <button class="btn btn-danger" type="button" style="margin-left:auto" @click="disconnectGoogleAccount(acc.email)">Déconnecter</button>
            </div>
          </div>
          <div v-else class="status-line status-err-text">Aucun compte connecté.</div>
          <div class="field-row" style="margin-top:0.5rem">
            <a class="btn btn-primary" href="/auth/google/connect">Ajouter un compte Google</a>
          </div>
        </div>
      </section>

      <section id="github" class="settings-section">
        <h2>GitHub</h2>
        <div class="field">
          <label>Token personnel (PAT)</label>
          <input type="password" autocomplete="off" v-model="githubTokenInput" :placeholder="form.secrets?.github_token?.configured ? 'Non modifié' : 'ghp_...'" />
          <div class="field-row">
            <button class="btn" type="button" @click="clearGithubToken">Effacer</button>
            <button class="btn" type="button" @click="testGithub" :disabled="testing">Tester la connexion</button>
          </div>
          <div v-if="testResult.github" class="status-line" :class="testResult.github.ok ? 'status-ok-text' : 'status-err-text'">{{ testResult.github.message }}</div>
          <div class="hint">Scopes requis : repo (dépôts privés), read:org (organisations), workflow (Actions privés).</div>
        </div>

        <div class="field">
          <label>Dépôts affichés dans la carte Issues &amp; PR</label>
          <div class="field-row">
            <label><input type="radio" value="all" v-model="form.issuesRepoFilter.mode" /> Tous mes dépôts et ceux de mes orgs</label>
            <label><input type="radio" value="selected" v-model="form.issuesRepoFilter.mode" /> Sélectionner des dépôts</label>
          </div>
          <div v-if="form.issuesRepoFilter.mode === 'selected'" class="repo-list" style="margin-top:0.5rem">
            <input class="repo-filter" type="text" v-model="repoFilterIssues" placeholder="Filtrer…" />
            <div v-for="r in filteredRepos(repoFilterIssues)" :key="r.fullName" class="repo-item">
              <input type="checkbox" :value="r.fullName" v-model="form.issuesRepoFilter.repos" />
              <span>{{ r.fullName }}</span>
            </div>
          </div>
        </div>

        <div class="field">
          <label>Dépôts affichés dans la carte CI (GitHub Actions)</label>
          <div class="field-row">
            <label><input type="radio" value="all" v-model="form.ciRepoFilter.mode" /> Tous mes dépôts et ceux de mes orgs</label>
            <label><input type="radio" value="selected" v-model="form.ciRepoFilter.mode" /> Sélectionner des dépôts</label>
          </div>
          <label style="margin-top:0.4rem; display:block">
            <input type="checkbox" v-model="form.ciIncludeForks" /> Inclure mes forks dans l'analyse CI
          </label>
          <div v-if="form.ciRepoFilter.mode === 'selected'" class="repo-list" style="margin-top:0.5rem">
            <input class="repo-filter" type="text" v-model="repoFilterCi" placeholder="Filtrer…" />
            <div v-for="r in filteredRepos(repoFilterCi)" :key="r.fullName" class="repo-item">
              <input type="checkbox" :value="r.fullName" v-model="form.ciRepoFilter.repos" />
              <span>{{ r.fullName }}</span>
            </div>
          </div>
          <div class="field-row" style="margin-top:0.5rem">
            <button class="btn" type="button" @click="loadRepos">Charger mes dépôts</button>
          </div>
          <div v-if="reposError" class="status-line status-err-text">{{ reposError }}</div>
        </div>
      </section>

      <section id="weather" class="settings-section">
        <h2>Météo</h2>
        <div class="field autocomplete">
          <label>Ville</label>
          <input type="text" v-model="cityQuery" @input="onCityInput" placeholder="Rechercher une ville…" />
          <div v-if="cityResults.length" class="autocomplete-list">
            <div v-for="c in cityResults" :key="c.latitude + ',' + c.longitude" class="autocomplete-item" @click="selectCity(c)">
              {{ c.name }}<span v-if="c.admin1">, {{ c.admin1 }}</span><span v-if="c.country"> — {{ c.country }}</span>
            </div>
          </div>
          <div v-if="form.weatherCities.length" class="status-line status-ok-text" style="margin-top:0.4rem">
            Villes : <span v-for="(c,i) in form.weatherCities" :key="i" style="margin-right:0.4rem">{{ c.name }}<button type="button" class="btn" style="padding:0 0.35rem;margin-left:0.25rem" @click="removeCity(i)">×</button></span>
          </div>
        </div>
      </section>

      <section id="jellyfin" class="settings-section">
        <h2>Jellyfin</h2>
        <div class="field">
          <label>URL du serveur</label>
          <input type="text" v-model="form.jellyfinUrl" placeholder="http://host.docker.internal:8096" />
          <div class="hint">L'URL doit être accessible depuis les conteneurs Docker. Si Jellyfin tourne sur ce PC : http://host.docker.internal:8096 (configuré via extra_hosts) ou l'IP LAN.</div>
        </div>
        <div class="field">
          <label>Clé API</label>
          <input type="password" autocomplete="off" v-model="jellyfinKeyInput" :placeholder="form.secrets?.jellyfin_api_key?.configured ? 'Non modifié' : 'clé API'" />
        </div>
        <div class="field-row">
          <button class="btn" type="button" @click="testJellyfin" :disabled="testing">Tester la connexion</button>
        </div>
        <div v-if="testResult.jellyfin" class="status-line" :class="testResult.jellyfin.ok ? 'status-ok-text' : 'status-err-text'">{{ testResult.jellyfin.message }}</div>
        <div class="field">
          <label>Compteurs à afficher</label>
          <div class="checkbox-row">
            <label><input type="checkbox" v-model="form.jellyfinCounts.movies" /> Films</label>
            <label><input type="checkbox" v-model="form.jellyfinCounts.series" /> Séries</label>
            <label><input type="checkbox" v-model="form.jellyfinCounts.episodes" /> Épisodes</label>
            <label><input type="checkbox" v-model="form.jellyfinCounts.songs" /> Morceaux</label>
            <label><input type="checkbox" v-model="form.jellyfinCounts.collections" /> Collections</label>
          </div>
        </div>
      </section>

      <section id="steam" class="settings-section">
        <h2>Steam</h2>
        <div class="field">
          <label>SteamID (64 bits)</label>
          <input type="text" v-model="form.steamId" placeholder="76561198xxxxxxxxx" />
        </div>
        <div class="field">
          <label>Clé API Steam</label>
          <input type="password" autocomplete="off" v-model="steamKeyInput" :placeholder="form.secrets?.steam_api_key?.configured ? 'Non modifié' : 'clé API Steam'" />
        </div>
        <div class="hint">Clé API : https://steamcommunity.com/dev/apikey — SteamID : https://steamid.io</div>
      </section>

      <section id="roblox" class="settings-section">
        <h2>Roblox</h2>
        <div class="field">
          <label>Pseudo Roblox</label>
          <input type="text" v-model="form.robloxUsername" placeholder="pseudo ou ID numérique (ex. 655722252)" />
        </div>
        <div class="field">
          <label>Cookie .ROBLOSECURITY (optionnel, pour les amis)</label>
          <input type="password" autocomplete="off" v-model="robloxCookieInput" :placeholder="form.secrets?.roblox_cookie?.configured ? 'Non modifié' : 'cookie .ROBLOSECURITY'" />
        </div>
        <div class="hint">Le cookie permet de récupérer la liste de vos amis et leur statut en ligne. Il est stocké chiffré et n'est jamais renvoyé. Attention : ce cookie donne accès à votre compte Roblox — à utiliser avec précaution.</div>
        <div class="field">
          <button type="button" class="btn" @click="testRoblox" :disabled="testing">Tester</button>
          <span v-if="testResult?.roblox" class="test-result" :class="testResult.roblox.ok ? 'ok' : 'err'">{{ testResult.roblox.message }}</span>
        </div>
      </section>

      <section id="retroachievements" class="settings-section">
        <h2>RetroAchievements</h2>
        <div class="field">
          <label>Pseudo RetroAchievements</label>
          <input type="text" v-model="form.retroachievementsUsername" placeholder="votre pseudo RA" />
        </div>
        <div class="field">
          <label>Clé API Web</label>
          <input type="password" autocomplete="off" v-model="raKeyInput" :placeholder="form.secrets?.retroachievements_api_key?.configured ? 'Non modifié' : 'clé API Web'" />
        </div>
        <div class="field">
          <button type="button" class="btn" @click="testRetroAchievements" :disabled="testing">Tester</button>
          <span v-if="testResult?.retroachievements" class="test-result" :class="testResult.retroachievements.ok ? 'ok' : 'err'">{{ testResult.retroachievements.message }}</span>
        </div>
      </section>

      <section id="calendar" class="settings-section">
        <h2>Calendrier</h2>
        <div class="field">
          <label>Pays des jours fériés</label>
          <input type="text" v-model="form.calendarCountry" placeholder="FR" maxlength="2" />
          <div class="hint">Code pays ISO 2 lettres (ex. FR, BE, CH, CA). Les jours fériés de ce pays s'affichent dans le calendrier.</div>
        </div>
        <div class="field">
          <label>Vue par défaut</label>
          <select v-model="form.calendarDefaultView">
            <option value="dayGridMonth">Mois</option>
            <option value="timeGridWeek">Semaine</option>
            <option value="timeGridDay">Jour</option>
            <option value="listWeek">Liste</option>
          </select>
        </div>
        <div class="field">
          <label>Premier jour de la semaine</label>
          <select v-model.number="form.calendarFirstDay">
            <option :value="0">Dimanche</option>
            <option :value="1">Lundi</option>
            <option :value="2">Mardi</option>
            <option :value="3">Mercredi</option>
            <option :value="4">Jeudi</option>
            <option :value="5">Vendredi</option>
            <option :value="6">Samedi</option>
          </select>
        </div>
      </section>

      <section id="librariesio" class="settings-section">
        <h2>Libraries.io</h2>
        <div class="field">
          <label>Clé API</label>
          <input type="password" autocomplete="off" v-model="librariesKeyInput" :placeholder="form.secrets?.librariesio_api_key?.configured ? 'Non modifié' : 'clé API'" />
        </div>
        <div class="field-row">
          <button class="btn" type="button" @click="testLibraries" :disabled="testing">Tester la connexion</button>
        </div>
        <div v-if="testResult.librariesio" class="status-line" :class="testResult.librariesio.ok ? 'status-ok-text' : 'status-err-text'">{{ testResult.librariesio.message }}</div>

        <div class="field autocomplete">
          <label>Ajouter un package</label>
          <input type="text" v-model="pkgQuery" @input="onPkgInput" placeholder="react, symfony/…" />
          <div v-if="pkgResults.length" class="autocomplete-list">
            <div v-for="r in pkgResults" :key="r.platform + '/' + r.name" class="autocomplete-item" @click="addPackage(r)">
              {{ r.platform }}/{{ r.name }} <span class="row-sub">— {{ r.description }}</span>
            </div>
          </div>
        </div>
        <table class="table">
          <thead><tr><th>Plateforme</th><th>Nom</th><th></th></tr></thead>
          <tbody>
            <tr v-for="(p, i) in form.trackedPackages" :key="p.platform + '/' + p.name + i">
              <td>{{ p.platform }}</td>
              <td>{{ p.name }}</td>
              <td><button class="btn" type="button" @click="removePackage(i)">Supprimer</button></td>
            </tr>
            <tr v-if="!form.trackedPackages.length"><td colspan="3" class="empty">Aucun package suivi.</td></tr>
          </tbody>
        </table>
      </section>

      <section id="views" class="settings-section">
        <h2>Vues</h2>
        <div class="hint">Créez des pages personnalisées qui n'affichent qu'une sélection de cartes. Le nom et le slug (URL) sont modifiables.</div>
        <div v-for="(v, i) in form.views" :key="v.id || i" class="settings-section" style="margin-top:0.75rem">
          <div class="field-row">
            <div class="field">
              <label>Nom</label>
              <input type="text" v-model="v.name" />
            </div>
            <div class="field">
              <label>Slug (URL)</label>
              <input type="text" v-model="v.slug" placeholder="ma-vue" />
            </div>
            <button class="btn btn-danger" type="button" @click="removeView(i)">Supprimer</button>
          </div>
        </div>
        <div class="field-row" style="margin-top:0.75rem">
          <button class="btn" type="button" @click="addView">Ajouter une vue</button>
        </div>
      </section>

      <section id="widgets" class="settings-section">
        <h2>Cartes du tableau de bord</h2>
        <table class="table">
          <thead><tr><th>Carte</th><th>Activé</th><th>Intervalle (s)</th><th>Ordre</th></tr></thead>
          <tbody>
            <tr v-for="w in sortedWidgets" :key="w.id">
              <td>{{ widgetTitle(w.id) }}</td>
              <td><input type="checkbox" v-model="form.widgets[w.id as WidgetId].enabled" /></td>
              <td>
                <input type="number" min="60" max="86400" v-model.number="form.widgets[w.id as WidgetId].intervalSeconds" />
                <div class="row-sub">60 à 86 400 s</div>
              </td>
              <td>
                <button class="btn" type="button" @click="moveWidget(w.id, -1)">↑</button>
                <button class="btn" type="button" @click="moveWidget(w.id, 1)">↓</button>
              </td>
            </tr>
          </tbody>
        </table>
      </section>

      <div class="field-row" style="margin-bottom:1rem">
        <button class="btn btn-primary" type="button" @click="save" :disabled="saving">
          <span v-if="saving" class="spinner"></span>
          Enregistrer les réglages
        </button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import type { Settings, RepoFilter, TrackedPackage, WeatherCity, WidgetId } from '../types'
import { apiGet, apiSend, apiUploadGoogleJson, testService, searchCities, searchLibraries, listGithubRepos } from '../api'
import { loadViews, viewsState } from '../stores/views'

const route = useRoute()

const message = ref('')
const messageOk = ref(true)
const saving = ref(false)
const testing = ref(false)
const testResult = reactive<Record<string, { ok: boolean; message: string }>>({})

const githubTokenInput = ref('')
const clearGithub = ref(false)
const jellyfinKeyInput = ref('')
const steamKeyInput = ref('')
const robloxCookieInput = ref('')
const raKeyInput = ref('')
const librariesKeyInput = ref('')
const googleClientId = ref<string | null>(null)
const googleConnected = ref(false)
const googleEmail = ref<string | null>(null)
const googleAccounts = ref<{ email: string; connected: boolean }[]>([])

const repos = ref<{ fullName: string; private: boolean; archived: boolean; fork: boolean }[]>([])
const reposError = ref('')
const repoFilterIssues = ref('')
const repoFilterCi = ref('')

const cityQuery = ref('')
const cityResults = ref<WeatherCity[]>([])
let cityTimer: any = null

const pkgQuery = ref('')
const pkgResults = ref<{ platform: string; name: string; description: string }[]>([])
let pkgTimer: any = null

const form = reactive<Settings>({
  theme: 'dark',
  weatherCities: [{ name: 'Paris', latitude: 48.8566, longitude: 2.3522, timezone: 'Europe/Paris' }],
  jellyfinUrl: '',
  steamId: '',
  robloxUsername: '',
  retroachievementsUsername: '',
  calendarCountry: 'FR',
  calendarDefaultView: 'dayGridMonth',
  calendarFirstDay: 1,
  jellyfinCounts: { movies: true, series: true, episodes: true, songs: false, collections: true },
  googleEmail: null,
  googleAccounts: [],
  issuesRepoFilter: { mode: 'all', repos: [] },
  ciRepoFilter: { mode: 'all', repos: [] },
  ciIncludeForks: false,
  excludeArchived: false,
  trackedPackages: [],
  widgets: {} as any,
  views: [] as any,
  secrets: {},
})

const sortedWidgets = computed(() =>
  Object.keys(form.widgets || {})
    .map((id) => ({ id, ...(form.widgets as any)[id] }))
    .sort((a: any, b: any) => a.order - b.order)
)

const googleStatusParam = computed(() => {
  const g = route.query.google
  const msg = route.query.message
  if (g === 'connected') return 'Google connecté avec succès.'
  if (g === 'missing_client') return 'Client Google non configuré.'
  if (g === 'error') return msg ? String(msg) : 'Erreur Google.'
  return ''
})

function widgetTitle(id: string): string {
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

function filteredRepos(q: string) {
  const needle = q.trim().toLowerCase()
  if (!needle) return repos.value
  return repos.value.filter((r) => r.fullName.toLowerCase().includes(needle))
}

onMounted(async () => {
  try {
    const s = await apiGet<Settings>('/api/settings')
    Object.assign(form, s)
    if (!form.weatherCities || !Array.isArray(form.weatherCities) || !form.weatherCities.length) {
      form.weatherCities = form.weatherCity ? [form.weatherCity] : [{ name: 'Paris', latitude: 48.8566, longitude: 2.3522, timezone: 'Europe/Paris' }]
    }
    if (!form.widgets) form.widgets = {} as any
    googleClientId.value = (s as any).googleClientId ?? null
  } catch (e) {
    message.value = e instanceof Error ? e.message : String(e)
    messageOk.value = false
  }
  try {
    const st = await apiGet<Record<string, { connected: boolean; configured: boolean; email?: string }>>('/api/integrations/status')
    googleConnected.value = !!st.google?.connected
    googleEmail.value = st.google?.email || null
    googleAccounts.value = (st.google as any)?.accounts || []
  } catch {
    // ignore
  }
  await loadRepos().catch(() => {})
})

async function loadRepos() {
  reposError.value = ''
  try {
    repos.value = await listGithubRepos()
  } catch (e) {
    reposError.value = e instanceof Error ? e.message : String(e)
  }
}

async function onGoogleFile(e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  try {
    const res = await apiUploadGoogleJson(file)
    googleClientId.value = res.clientId
    message.value = 'Client Google enregistré.'
    messageOk.value = true
  } catch (err) {
    message.value = err instanceof Error ? err.message : String(err)
    messageOk.value = false
  }
}

async function copyUri() {
  try {
    await navigator.clipboard.writeText('https://rita.traefik.me/auth/google/callback')
    message.value = 'URI copiée.'
    messageOk.value = true
  } catch {
    message.value = 'Copie impossible, sélectionnez manuellement.'
    messageOk.value = false
  }
}

async function disconnectGoogleAccount(email: string) {
  try {
    await apiSend('POST', '/auth/google/disconnect', { email })
    googleAccounts.value = googleAccounts.value.filter((a) => a.email !== email)
    googleConnected.value = googleAccounts.value.length > 0
    googleEmail.value = googleAccounts.value[0]?.email || null
    message.value = 'Compte Google déconnecté.'
    messageOk.value = true
  } catch (e) {
    message.value = e instanceof Error ? e.message : String(e)
    messageOk.value = false
  }
}

async function disconnectGoogle() {
  await disconnectGoogleAccount(googleEmail.value || '')
}

async function testGithub() {
  await preSaveSecret('github_token', githubTokenInput.value)
  testing.value = true
  try {
    testResult.github = await testService('github')
  } catch (e) {
    testResult.github = { ok: false, message: e instanceof Error ? e.message : String(e) }
  } finally {
    testing.value = false
  }
}

async function testJellyfin() {
  await preSaveSecret('jellyfin_api_key', jellyfinKeyInput.value)
  if (form.jellyfinUrl) {
    await apiSend('PUT', '/api/settings', { jellyfinUrl: form.jellyfinUrl }).catch(() => {})
  }
  testing.value = true
  try {
    testResult.jellyfin = await testService('jellyfin')
  } catch (e) {
    testResult.jellyfin = { ok: false, message: e instanceof Error ? e.message : String(e) }
  } finally {
    testing.value = false
  }
}

async function testLibraries() {
  await preSaveSecret('librariesio_api_key', librariesKeyInput.value)
  testing.value = true
  try {
    testResult.librariesio = await testService('librariesio')
  } catch (e) {
    testResult.librariesio = { ok: false, message: e instanceof Error ? e.message : String(e) }
  } finally {
    testing.value = false
  }
}

async function testRoblox() {
  await preSaveSecret('roblox_cookie', robloxCookieInput.value)
  if (form.robloxUsername) {
    await apiSend('PUT', '/api/settings', { robloxUsername: form.robloxUsername }).catch(() => {})
  }
  testing.value = true
  try {
    testResult.roblox = await testService('roblox')
  } catch (e) {
    testResult.roblox = { ok: false, message: e instanceof Error ? e.message : String(e) }
  } finally {
    testing.value = false
  }
}

async function testRetroAchievements() {
  await preSaveSecret('retroachievements_api_key', raKeyInput.value)
  if (form.retroachievementsUsername) {
    await apiSend('PUT', '/api/settings', { retroachievementsUsername: form.retroachievementsUsername }).catch(() => {})
  }
  testing.value = true
  try {
    testResult.retroachievements = await testService('retroachievements')
  } catch (e) {
    testResult.retroachievements = { ok: false, message: e instanceof Error ? e.message : String(e) }
  } finally {
    testing.value = false
  }
}

async function preSaveSecret(name: string, value: string) {
  if (!value.trim()) return
  const secrets: Record<string, string> = {}
  secrets[name] = value
  await apiSend('PUT', '/api/settings', { secrets }).catch(() => {})
}

function clearGithubToken() {
  clearGithub.value = true
  githubTokenInput.value = ''
}

function onCityInput() {
  if (cityTimer) clearTimeout(cityTimer)
  cityTimer = setTimeout(async () => {
    cityResults.value = await searchCities(cityQuery.value).catch(() => [])
  }, 300)
}

function selectCity(c: WeatherCity) {
  const exists = form.weatherCities.some((x: WeatherCity) => x.latitude === c.latitude && x.longitude === c.longitude)
  if (!exists && form.weatherCities.length < 6) form.weatherCities.push(c)
  cityQuery.value = ''
  cityResults.value = []
}

function removeCity(i: number) {
  form.weatherCities.splice(i, 1)
}

function onPkgInput() {
  if (pkgTimer) clearTimeout(pkgTimer)
  pkgTimer = setTimeout(async () => {
    pkgResults.value = await searchLibraries(pkgQuery.value).catch(() => [])
  }, 300)
}

function addPackage(r: { platform: string; name: string }) {
  const exists = form.trackedPackages.some((p) => p.platform === r.platform && p.name === r.name)
  if (!exists) form.trackedPackages.push({ platform: r.platform, name: r.name })
  pkgQuery.value = ''
  pkgResults.value = []
}

function removePackage(i: number) {
  form.trackedPackages.splice(i, 1)
}

function moveWidget(id: string, delta: number) {
  const list = sortedWidgets.value
  const idx = list.findIndex((w: any) => w.id === id)
  const target = idx + delta
  if (target < 0 || target >= list.length) return
  const a = list[idx].id
  const b = list[target].id
  const oa = form.widgets[a as WidgetId].order
  const ob = form.widgets[b as WidgetId].order
  form.widgets[a as WidgetId].order = ob
  form.widgets[b as WidgetId].order = oa
}

function addView() {
  const base = 'nouvelle-vue'
  let slug = base
  let n = 2
  while (form.views.some((v: any) => v.slug === slug)) {
    slug = base + '-' + n++
  }
  form.views.push({
    id: '',
    name: 'Nouvelle vue',
    slug,
    widgets: [],
  })
}

function removeView(i: number) {
  form.views.splice(i, 1)
}

async function save() {
  saving.value = true
  message.value = ''
  try {
    const secrets: Record<string, string> = {}
    if (githubTokenInput.value.trim()) secrets.github_token = githubTokenInput.value.trim()
    if (jellyfinKeyInput.value.trim()) secrets.jellyfin_api_key = jellyfinKeyInput.value.trim()
    if (steamKeyInput.value.trim()) secrets.steam_api_key = steamKeyInput.value.trim()
  if (robloxCookieInput.value.trim()) secrets.roblox_cookie = robloxCookieInput.value.trim()
    if (robloxCookieInput.value.trim()) secrets.roblox_cookie = robloxCookieInput.value.trim()
    if (librariesKeyInput.value.trim()) secrets.librariesio_api_key = librariesKeyInput.value.trim()
    if (raKeyInput.value.trim()) secrets.retroachievements_api_key = raKeyInput.value.trim()
    const clearSecrets: string[] = []
    if (clearGithub.value) clearSecrets.push('github_token')

    const payload: any = {
      theme: form.theme,
      weatherCities: form.weatherCities,
      weatherCity: form.weatherCities[0],
      jellyfinUrl: form.jellyfinUrl,
      steamId: form.steamId,
      robloxUsername: form.robloxUsername,
      retroachievementsUsername: form.retroachievementsUsername,
      jellyfinCounts: form.jellyfinCounts,
      issuesRepoFilter: form.issuesRepoFilter,
      ciRepoFilter: form.ciRepoFilter,
      ciIncludeForks: form.ciIncludeForks,
      excludeArchived: form.excludeArchived,
      trackedPackages: form.trackedPackages,
      widgets: form.widgets,
      views: form.views,
    }
    if (Object.keys(secrets).length) payload.secrets = secrets
    if (clearSecrets.length) payload.clearSecrets = clearSecrets

    await apiSend('PUT', '/api/settings', payload)
    const s = await apiGet<Settings>('/api/settings')
    Object.assign(form, s)
    viewsState.views = Array.isArray(s.views) ? s.views : form.views
    await loadViews()
    githubTokenInput.value = ''
    jellyfinKeyInput.value = ''
    steamKeyInput.value = ''
    robloxCookieInput.value = ''
    librariesKeyInput.value = ''
    raKeyInput.value = ''
    clearGithub.value = false
    message.value = 'Réglages enregistrés.'
    messageOk.value = true
  } catch (e) {
    message.value = e instanceof Error ? e.message : String(e)
    messageOk.value = false
  } finally {
    saving.value = false
  }
}
</script>