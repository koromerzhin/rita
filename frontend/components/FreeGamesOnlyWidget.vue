<template>
  <WidgetCard :widget="widget" title="Jeux gratuits PC" :syncing="syncing" @refresh="$emit('refresh')">
    <div v-for="g in data?.giveaways || []" :key="g.id" class="game-card" style="margin-bottom:0.6rem">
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
    <div v-if="!(data?.giveaways?.length)" class="empty">Aucun jeu gratuit.</div>
  </WidgetCard>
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
