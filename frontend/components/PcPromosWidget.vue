<template>
  <WidgetCard :widget="widget" title="Promos PC (Steam)" :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="data?.deals?.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="d in data.deals" :key="d.steamAppId || d.title" class="slide deal-row">
        <img class="deal-thumb" :src="d.thumb" loading="lazy" alt="" />
        <div class="deal-body">
          <div class="row-title">{{ d.title }}</div>
          <div class="deal-prices">
            <span class="price-old">{{ formatUsd(d.normalPrice) }}</span>
            <span class="price-new">{{ formatUsd(d.salePrice) }}</span>
            <span class="savings-badge">-{{ d.savingsPercent }}%</span>
          </div>
          <div class="row-sub" v-if="d.steamRatingText || d.metacriticScore">
            Steam: {{ d.steamRatingText }} · Metacritic: {{ d.metacriticScore }}
          </div>
          <div style="margin-top:0.3rem; display:flex; gap:0.4rem">
            <a class="btn btn-primary" :href="d.steamUrl" target="_blank" rel="noopener noreferrer">Voir sur Steam</a>
            <a v-if="d.dealUrl" class="btn" :href="d.dealUrl" target="_blank" rel="noopener noreferrer">Offre</a>
          </div>
        </div>
      </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucune promo.</div>
    <div class="row-sub" style="margin-top:0.5rem">Prix en USD.</div>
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
import { formatUsd } from '../format'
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
