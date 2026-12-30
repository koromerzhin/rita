<template>
  <div class="slider-wrap" v-if="items.length">
    <button class="slider-btn" type="button" @click="prev">‹</button>
    <div class="slider" ref="sliderRef">
      <div v-for="r in items" :key="r.id" class="slide recent-cell-wrap">
        <a v-if="r.id && serverUrl" class="recent-cell recent-link" :href="`${serverUrl}/web/#/details?id=${r.id}`" target="_blank" rel="noopener noreferrer" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
          <div v-if="r.type === 'Episode' && (r.seriesName || r.seasonNumber || r.episodeNumber)" class="recent-caption">
            {{ r.seriesName }}<template v-if="r.seasonNumber || r.episodeNumber"> · S{{ r.seasonNumber ?? '?' }}E{{ r.episodeNumber ?? '?' }}</template>
          </div>
        </a>
        <div v-else class="recent-cell" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
          <div v-if="r.type === 'Episode' && (r.seriesName || r.seasonNumber || r.episodeNumber)" class="recent-caption">
            {{ r.seriesName }}<template v-if="r.seasonNumber || r.episodeNumber"> · S{{ r.seasonNumber ?? '?' }}E{{ r.episodeNumber ?? '?' }}</template>
          </div>
        </div>
      </div>
    </div>
    <button class="slider-btn" type="button" @click="next">›</button>
  </div>
</template>
<script setup lang="ts">
import { ref } from 'vue'
const props = defineProps<{ items: any[]; serverUrl?: string }>()
const sliderRef = ref<HTMLElement | null>(null)
function prev() { sliderRef.value?.scrollBy({ left: -(sliderRef.value?.clientWidth || 300), behavior: 'smooth' }) }
function next() { sliderRef.value?.scrollBy({ left: (sliderRef.value?.clientWidth || 300), behavior: 'smooth' }) }
</script>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 25%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
.recent-cell { display:block; }
.recent-cell img { width:100%; height:120px; object-fit:cover; border-radius:6px; }
.recent-placeholder { height:120px; display:flex; align-items:center; justify-content:center; background:var(--surface-2); border-radius:6px; }
.recent-link { display:block; }
.recent-caption { font-size:0.72rem; color:var(--muted); margin-top:0.25rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
</style>
