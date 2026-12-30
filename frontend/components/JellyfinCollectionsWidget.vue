<template>
  <WidgetCard :widget="widget" title="Jellyfin — Collections" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="collections.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(c, i) in collections" :key="i" class="slide">
          <a class="slide-link" :href="collectionUrl(c.id)" target="_blank" rel="noopener noreferrer">
            <img v-if="c.hasPrimaryImage" :src="imageUrl(c.id)" :alt="c.name" class="slide-img" />
            <div v-else class="slide-img slide-placeholder">{{ c.type === 'collection' ? '📁' : '🎵' }}</div>
            <div class="slide-title">{{ c.name }}</div>
            <div class="slide-sub">{{ c.type === 'collection' ? 'Collection' : 'Playlist' }}{{ c.childCount != null ? ' · ' + c.childCount + ' éléments' : '' }}</div>
          </a>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucune collection ni playlist.</div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const sliderRef = ref<HTMLElement | null>(null)
function prev() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollLeft <= 1) el.scrollTo({ left: el.scrollWidth - el.clientWidth, behavior: 'smooth' })
  else el.scrollBy({ left: -el.clientWidth, behavior: 'smooth' })
}
function next() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollLeft + el.clientWidth >= el.scrollWidth - 1) el.scrollTo({ left: 0, behavior: 'smooth' })
  else el.scrollBy({ left: el.clientWidth, behavior: 'smooth' })
}
const data = computed(() => (props.widget.data as any) || null)
const collections = computed(() => (Array.isArray(data.value?.collections) ? data.value.collections : []))
function imageUrl(id: string) {
  return `/api/jellyfin/image/${encodeURIComponent(id)}?width=200`
}
function collectionUrl(id: string) {
  const base = data.value?.serverUrl || ''
  return `${base}/web/#/details?id=${encodeURIComponent(id)}`
}
</script>

<style scoped>
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider { display:flex; flex-direction:row; gap:0.8rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; align-items:stretch; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 140px; scroll-snap-align:start; overflow:hidden; }
.slide-link { display:flex; flex-direction:column; gap:0.4rem; text-decoration:none; color:inherit; height:100%; }
.slide-img { width:100%; height:100px; object-fit:cover; border-radius:8px; background:rgba(255,255,255,0.06); }
.slide-placeholder { display:flex; align-items:center; justify-content:center; font-size:2rem; }
.slide-title { font-size:0.85rem; font-weight:600; line-height:1.2; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.slide-sub { font-size:0.72rem; color:var(--muted); }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
</style>