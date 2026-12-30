import { createRouter, createWebHistory } from 'vue-router'
import DashboardView from './views/DashboardView.vue'
import SettingsView from './views/SettingsView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: DashboardView },
    { path: '/reglages', component: SettingsView },
    { path: '/:slug', component: DashboardView, props: (route) => ({ slug: String(route.params.slug) }) },
  ],
})

export default router