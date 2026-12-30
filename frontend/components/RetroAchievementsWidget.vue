<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="RetroAchievements non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez RetroAchievements (pseudo + clé API) dans les Réglages.</div>
    <div v-else>
      <div class="ra-profile">
        <img v-if="data.profile?.avatarUrl" class="ra-avatar" :src="data.profile.avatarUrl" alt="" />
        <div class="ra-info">
          <div class="row-title">{{ data.profile?.user || data.user }}</div>
          <div class="row-sub">{{ data.points ?? 0 }} points hardcore · {{ data.softcorePoints ?? 0 }} softcore</div>
          <div class="row-sub" v-if="data.profile?.richPresence">{{ data.profile.richPresence }}</div>
        </div>
      </div>

      <div v-if="recentlyPlayed.length" class="ra-section">
        <div class="row-sub" style="font-weight:600;margin-top:0.6rem">Récemment joués</div>
        <div class="slider-wrap">
          <button class="slider-btn" type="button" @click="prev">‹</button>
          <div class="slider" ref="sliderRef">
            <div v-for="g in recentlyPlayed" :key="g.gameId" class="slide">
              <a class="slide-link" :href="gameUrl(g.gameId)" target="_blank" rel="noopener noreferrer" :title="g.title">
                <img v-if="g.imageIcon" :src="g.imageIcon" :alt="g.title" class="slide-img" />
                <div v-else class="slide-img slide-placeholder">🎮</div>
                <div class="slide-title">{{ g.title }}</div>
                <div class="slide-sub">{{ g.consoleName }} · {{ g.numAchieved }}/{{ g.numPossible }}</div>
              </a>
            </div>
          </div>
          <button class="slider-btn" type="button" @click="next">›</button>
        </div>
      </div>

      <div v-if="recentAchievements.length" class="ra-section">
        <div class="row-sub" style="font-weight:600;margin-top:0.6rem">Achievements récents</div>
        <div v-for="a in recentAchievements.slice(0, 8)" :key="a.achievementId" class="ach-row">
          <img v-if="a.badgeUrl" class="ach-badge" :src="a.badgeUrl" :alt="a.title" />
          <div class="ach-body">
            <div class="row-title">{{ a.title }} <span class="ach-pts">{{ a.points }} pts</span></div>
            <div class="row-sub">{{ a.gameTitle }}{{ a.hardcore ? ' · Hardcore' : '' }}</div>
          </div>
        </div>
      </div>

      <div v-if="data._partialError" class="banner banner-warn" style="margin-top:0.4rem">{{ data._partialError }}</div>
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
const recentlyPlayed = computed(() => (Array.isArray(data.value?.recentlyPlayed) ? data.value.recentlyPlayed : []))
const recentAchievements = computed(() => (Array.isArray(data.value?.recentAchievements) ? data.value.recentAchievements : []))
function gameUrl(id: number) {
  return `https://retroachievements.org/game/${id}`
}
</script>

<style scoped>
.ra-profile { display:flex; gap:0.6rem; align-items:center; }
.ra-avatar { width:48px; height:48px; border-radius:50%; object-fit:cover; background:var(--surface-2); }
.ra-info { flex:1; min-width:0; }
.ra-section { margin-top:0.4rem; }
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider { display:flex; flex-direction:row; gap:0.8rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 140px; scroll-snap-align:start; overflow:hidden; }
.slide-link { display:flex; flex-direction:column; gap:0.4rem; text-decoration:none; color:inherit; }
.slide-img { width:100%; aspect-ratio:2/3; object-fit:cover; border-radius:6px; background:var(--surface-2); }
.slide-placeholder { aspect-ratio:2/3; display:flex; align-items:center; justify-content:center; background:var(--surface-2); border-radius:6px; font-size:1.6rem; }
.slide-title { font-size:0.8rem; font-weight:600; line-height:1.2; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.slide-sub { font-size:0.7rem; color:var(--muted); }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
.ach-row { display:flex; gap:0.5rem; align-items:center; padding:0.3rem 0; border-bottom:1px solid rgba(255,255,255,0.06); }
.ach-badge { width:32px; height:32px; object-fit:contain; flex:0 0 auto; }
.ach-body { flex:1; min-width:0; }
.ach-pts { font-size:0.7rem; color:var(--muted); margin-left:0.3rem; }
</style>