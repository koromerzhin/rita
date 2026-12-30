<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Steam non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Steam (clé API + SteamID) dans les Réglages.</div>
    <div v-else>
      <div class="row-sub">{{ data.gameCount }} jeux · {{ Math.round((data.totalPlaytimeMinutes || 0) / 60) }} h de jeu</div>
      <div v-if="data._partialError" class="banner banner-warn" style="margin-top:0.4rem">{{ data._partialError }}</div>
      <div v-for="g in data.games || []" :key="g.appid" class="deal-row" style="margin-bottom:0.5rem">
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
