import { createRouter, createWebHistory } from 'vue-router'
import DashboardView from './views/DashboardView.vue'
import SettingsView from './views/SettingsView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: DashboardView },
    { path: '/github', component: DashboardView, props: { only: ['github_issues', 'github_actions', 'github_repos', 'github_stars'] } },
    { path: '/medias', component: DashboardView, props: { only: ['jellyfin', 'jellyfin_last'] } },
    { path: '/jeux', component: DashboardView, props: { only: ['free_games', 'steam'] } },
    { path: '/reglages', component: SettingsView },
  ],
})

export default router