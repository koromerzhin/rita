<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Steam non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Steam (clé API + SteamID) dans les Réglages.</div>
    <div v-else>
      <div class="row-sub">{{ data.gameCount }} jeux · {{ Math.round((data.totalPlaytimeMinutes || 0) / 60) }} h de jeu</div>
      <div v-if="data._partialError" class="banner banner-warn" style="margin-top:0.4rem">{{ data._partialError }}</div>
      <div class="slider" v-if="data.games?.length">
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
      <div v-if="!(data.games?.length)" class="empty">Aucun jeu.</div>
    </div>
  </WidgetCard>
</template>
<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'
const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
</script>
<style scoped>
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 220px; scroll-snap-align:start; }
</style>
