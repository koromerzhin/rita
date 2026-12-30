<template>
  <WidgetCard :widget="widget" title="Jellyfin — Serveur" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="list-row" style="margin-bottom:0.3rem">
      <span style="font-size:1.2rem">🖥️</span>
      <div class="row-main">
        <div class="row-title">{{ data?.server?.name || 'Jellyfin' }}</div>
        <div class="row-sub">v{{ data?.server?.version || '—' }} · {{ data?.server?.os || '—' }}</div>
        <div class="row-sub" v-if="data?.server?.localAddress">Local : {{ data.server.localAddress }}</div>
        <div class="row-sub" v-if="data?.server?.hasPendingRestart" style="color:var(--warning)">Redémarrage en attente</div>
        <div class="row-sub" v-if="data?.server?.isShuttingDown" style="color:var(--danger)">Arrêt en cours</div>
      </div>
    </div>
    <div class="row-sub" style="margin-top:0.4rem">
      Films {{ data?.counts?.movies || 0 }} · Séries {{ data?.counts?.series || 0 }} · Épisodes {{ data?.counts?.episodes || 0 }} · Morceaux {{ data?.counts?.songs || 0 }}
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
