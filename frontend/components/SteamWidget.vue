<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Steam non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Steam (clé API + SteamID) dans les Réglages.</div>
    <div v-else>
      <div class="row-sub">{{ data.gameCount }} jeux · {{ Math.round((data.totalPlaytimeMinutes || 0) / 60) }} h de jeu<span v-if="(data.totalPlaytime2WeeksMinutes || 0) > 0"> · {{ (data.totalPlaytime2WeeksMinutes / 60).toFixed(1) }} h (14 j)</span></div>
      <div class="row-sub" v-if="(data.achievementsTotal || 0) > 0">Succès (top 5) : {{ data.achievementsUnlocked || 0 }} / {{ data.achievementsTotal || 0 }}</div>
      <div v-if="data._partialError" class="banner banner-warn" style="margin-top:0.4rem">{{ data._partialError }}</div>
      <div class="slider-wrap" v-if="data.games?.length">
        <button class="slider-btn" type="button" @click="prev">‹</button>
        <div class="slider" ref="sliderRef">
        <div v-for="g in data.games" :key="g.appid" class="slide deal-row">
          <img v-if="g.imgIconUrl" class="deal-thumb" :src="g.imgIconUrl" loading="lazy" alt="" />
          <div v-else class="deal-thumb deal-placeholder">🎮</div>
          <div class="deal-body">
            <div class="row-title">{{ g.name }}</div>
            <div class="row-sub">{{ Math.round((g.playtimeMinutes || 0) / 60) }} h de jeu</div>
            <div v-if="g.achievements" class="row-sub">
              Succès : {{ g.achievements.unlocked }}/{{ g.achievements.total }}
            </div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
      <div v-if="!(data.games?.length)" class="empty">Aucun jeu.</div>
    </div>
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
