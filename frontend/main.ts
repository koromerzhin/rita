import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import { loadViews } from './stores/views'
import './styles.css'

loadViews().finally(() => {
  createApp(App).use(router).mount('#app')
})