<template>
  <WidgetCard :widget="widget" title="Jellyfin — Statistiques" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="row-sub" style="margin-bottom:0.4rem">
      {{ data?.stats?.playedMovies || 0 }} films · {{ data?.stats?.playedSeries || 0 }} séries · {{ data?.stats?.playedEpisodes || 0 }} épisodes vus
    </div>
    <div class="slider-wrap" v-if="recentlyPlayed.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(r, i) in recentlyPlayed" :key="i" class="slide">
          <div class="list-row" style="height:100%">
            <img v-if="r.hasPrimaryImage" class="thumb" :src="imageUrl(r.itemId, r.imageTag)" loading="lazy" alt="" />
            <span v-else style="font-size:1.2rem">▶</span>
            <div class="row-main">
              <div class="row-title">{{ r.seriesName ? r.seriesName + ' — ' + r.name : r.name }}</div>
              <div class="row-sub">{{ r.type }}{{ r.datePlayedIso ? ' · ' + formatDateTime(r.datePlayedIso) : '' }}</div>
            </div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucun visionnage récent.</div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { formatDateTime } from '../format'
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
const recentlyPlayed = computed(() => (Array.isArray(data.value?.stats?.recentlyPlayed) ? data.value.stats.recentlyPlayed : []))
function imageUrl(itemId: string, tag: string | null) {
  const base = data.value?.serverUrl || ''
  if (!tag) return ''
  return `${base}/Items/${itemId}/Images/Primary?maxHeight=144&tag=${encodeURIComponent(tag)}`
}
</script>

<style scoped>
.slider { display:flex; flex-direction:column; gap:0.6rem; overflow-y:auto; scroll-snap-type:y mandatory; padding-right:0.4rem; flex:1 1 auto; min-height:0; width:100%; max-height:16rem; }
.slider::-webkit-scrollbar { width:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 4rem; max-height:4rem; scroll-snap-align:start; width:100%; overflow:hidden; }
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
.thumb { width:72px; height:108px; object-fit:cover; border-radius:4px; flex:0 0 auto; }
</style>
