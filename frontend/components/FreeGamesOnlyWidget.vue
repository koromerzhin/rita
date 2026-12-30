<template>
  <WidgetCard :widget="widget" title="Jeux gratuits PC" :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider" v-if="data?.giveaways?.length">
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
    <div v-else class="empty">Aucun jeu gratuit.</div>
  </WidgetCard>
  <style scoped>
  .slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; }
  .slider::-webkit-scrollbar { height:6px; }
  .slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
  .slide { flex:0 0 240px; scroll-snap-align:start; }
  </style>
</template>
<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { formatDateTime } from '../format'
import type { WidgetMeta } from '../types'
const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
</script>
