<template>
  <WidgetCard :widget="widget" title="Jeux gratuits PC" :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="data?.giveaways?.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="g in data.giveaways" :key="g.id" class="slide game-card">
        <img class="game-thumb" :src="g.thumbnail" loading="lazy" referrerpolicy="no-referrer" alt="" />
        <div class="game-body">
          <div class="game-title">{{ g.title }}</div>
          <span class="worth-badge">{{ g.worth }}</span>
          <div class="game-desc">{{ g.description }}</div>
          <div class="row-sub" v-if="g.endDateIso">Jusqu'au {{ formatDateTime(g.endDateIso) }}</div>
          <div style="margin-top:0.3rem">
            <a class="btn btn-primary" :href="g.url" target="_blank" rel="noopener noreferrer">Récupérer</a>
          </div>
        </div>
      </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucun jeu gratuit.</div>
  </WidgetCard>
</template>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 100%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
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
</script>
