<template>
  <div class="slider-wrap" v-if="items.length">
    <button class="slider-btn" type="button" @click="prev">‹</button>
    <div class="slider" ref="sliderRef">
      <div v-for="r in items" :key="r.id" class="slide recent-cell-wrap">
        <a v-if="r.id && serverUrl" class="recent-cell recent-link" :href="`${serverUrl}/web/#/details?id=${r.id}`" target="_blank" rel="noopener noreferrer" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
          <div class="recent-overlay">{{ r.type === 'Episode' && (r.seriesName || r.seasonNumber || r.episodeNumber) ? (r.seriesName + (r.seasonNumber || r.episodeNumber ? ' · S' + (r.seasonNumber ?? '?') + 'E' + (r.episodeNumber ?? '?') : '')) : r.name }}<template v-if="r.dateCreatedIso"> · {{ formatDateTime(r.dateCreatedIso) }}</template></div>
        </a>
        <div v-else class="recent-cell" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
          <div class="recent-overlay">{{ r.type === 'Episode' && (r.seriesName || r.seasonNumber || r.episodeNumber) ? (r.seriesName + (r.seasonNumber || r.episodeNumber ? ' · S' + (r.seasonNumber ?? '?') + 'E' + (r.episodeNumber ?? '?') : '')) : r.name }}<template v-if="r.dateCreatedIso"> · {{ formatDateTime(r.dateCreatedIso) }}</template></div>
        </div>
      </div>
    </div>
    <button class="slider-btn" type="button" @click="next">›</button>
  </div>
</template>
<script setup lang="ts">
import { ref } from 'vue'
import { formatDateTime } from '../format'
const props = defineProps<{ items: any[]; serverUrl?: string }>()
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
</script>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 25%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
.recent-cell { display:block; }
.recent-cell img { width:100%; aspect-ratio:2/3; object-fit:cover; border-radius:6px; background:var(--surface-2); }
.recent-placeholder { aspect-ratio:2/3; display:flex; align-items:center; justify-content:center; background:var(--surface-2); border-radius:6px; }
.recent-link { display:block; }
.recent-cell { position:relative; }
.recent-overlay { position:absolute; left:0; right:0; bottom:0; padding:0.3rem 0.4rem; font-size:0.72rem; color:#fff; background:linear-gradient(transparent, rgba(0,0,0,0.75)); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; border-bottom-left-radius:6px; border-bottom-right-radius:6px; }
.recent-placeholder { position:relative; }
</style>
