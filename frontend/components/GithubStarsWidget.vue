<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="row-sub" style="margin-bottom:0.4rem">
      {{ data?.totalRepos || 0 }} dépôts · {{ data?.totalStars || 0 }} stars au total
    </div>
    <div class="slider-wrap" v-if="data?.repos?.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="r in data.repos" :key="r.fullName" class="slide">
          <div class="list-row" style="height:100%">
            <span style="font-size:1.4rem">⭐</span>
            <div class="row-main">
              <a class="row-link" :href="r.htmlUrl" target="_blank" rel="noopener noreferrer">
                <span class="row-title">{{ r.fullName }}</span>
                <span v-if="r.private" class="pill" style="margin-left:0.3rem">privé</span>
              </a>
              <div class="row-sub">{{ r.stars }} star{{ r.stars > 1 ? 's' : '' }}</div>
            </div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucun dépôt.</div>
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
</script>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 100%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
</style>