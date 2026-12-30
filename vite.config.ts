import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [vue()],
  root: 'frontend',
  publicDir: false,
  server: {
    proxy: {
      '/api': { target: 'https://rita.traefik.me', secure: false, changeOrigin: true },
      '/auth': { target: 'https://rita.traefik.me', secure: false, changeOrigin: true },
    },
  },
  build: {
    outDir: '../apps/public/build',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: { input: new URL('./frontend/main.ts', import.meta.url).pathname },
  },
})