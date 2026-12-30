<template>
  <WidgetCard :widget="widget" title="Jellyfin — Collections" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="collections.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(c, i) in collections" :key="i" class="slide">
          <div class="list-row" style="height:100%">
            <img v-if="c.hasPrimaryImage" :src="imageUrl(c.id)" :alt="c.name" class="jellyfin-thumb" />
            <span v-else style="font-size:1.2rem">{{ c.type === 'collection' ? '📁' : '🎵' }}</span>
            <div class="row-main">
              <a class="row-link" :href="collectionUrl(c.id)" target="_blank" rel="noopener noreferrer">
                <span class="row-title">{{ c.name }}</span>
              </a>
              <div class="row-sub">{{ c.type === 'collection' ? 'Collection' : 'Playlist' }}{{ c.childCount != null ? ' · ' + c.childCount + ' éléments' : '' }}</div>
            </div>
          </div>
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
  if (el.scrollTop <= 1) el.scrollTo({ top: el.scrollHeight - el.clientHeight, behavior: 'smooth' })
  else el.scrollBy({ top: -el.clientHeight, behavior: 'smooth' })
}
function next() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollTop + el.clientHeight >= el.scrollHeight - 1) el.scrollTo({ top: 0, behavior: 'smooth' })
  else el.scrollBy({ top: el.clientHeight, behavior: 'smooth' })
}
const data = computed(() => (props.widget.data as any) || null)
const collections = computed(() => (Array.isArray(data.value?.collections) ? data.value.collections : []))
function imageUrl(id: string) {
  return `/api/jellyfin/image/${encodeURIComponent(id)}?width=80`
}
function collectionUrl(id: string) {
  const base = data.value?.serverUrl || ''
  return `${base}/web/#/details?id=${encodeURIComponent(id)}`
}
</script>

<style scoped>
.slider { display:flex; flex-direction:column; gap:0.6rem; overflow-y:auto; scroll-snap-type:y mandatory; padding-right:0.4rem; flex:1 1 auto; min-height:0; width:100%; max-height:16rem; }
.slider::-webkit-scrollbar { width:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 4rem; max-height:4rem; scroll-snap-align:start; width:100%; overflow:hidden; }
.jellyfin-thumb { width:36px; height:36px; object-fit:cover; border-radius:6px; flex:0 0 auto; }
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
</style>
