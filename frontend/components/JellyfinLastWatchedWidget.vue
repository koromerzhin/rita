<template>
  <WidgetCard :widget="widget" title="Jellyfin — Dernier visionnage" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else-if="!users.length" class="empty">Aucun visionnage récent.</div>
    <div v-else class="slider-wrap">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(u, i) in users" :key="u.userName + i" class="slide session-row">
          <img v-if="u.itemId" class="session-thumb" :src="`/api/jellyfin/image/${u.itemId}?width=200`" loading="lazy" alt="" />
          <div v-else class="session-thumb session-placeholder">{{ (u.userName || '?').charAt(0).toUpperCase() }}</div>
          <div class="row-main">
            <div class="row-title">{{ u.itemName || '—' }}</div>
            <div class="row-sub" v-if="u.type === 'Episode' && (u.seriesName || u.seasonNumber || u.episodeNumber)">
              {{ u.seriesName }}<template v-if="u.seasonNumber || u.episodeNumber"> · S{{ u.seasonNumber ?? '?' }}E{{ u.episodeNumber ?? '?' }}</template>
            </div>
            <div class="row-sub">{{ u.userName }}<template v-if="u.playedAt"> · {{ formatDateTime(u.playedAt) }}</template></div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
  </WidgetCard>
</template>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 100%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
.session-thumb { width:96px; height:54px; object-fit:cover; border-radius:6px; background:var(--surface-2); flex-shrink:0; }
.session-placeholder { width:96px; height:54px; display:flex; align-items:center; justify-content:center; background:var(--surface-2); border-radius:6px; flex-shrink:0; }
</style>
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
const users = computed(() => data.value?.users || [])
</script>
