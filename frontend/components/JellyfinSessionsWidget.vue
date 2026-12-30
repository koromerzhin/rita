<template>
  <WidgetCard :widget="widget" title="Jellyfin — En cours" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else>
      <div v-if="data.sessions?.length" class="session-list">
        <div v-for="(s, i) in data.sessions" :key="s.sessionId || i" class="session-row">
          <img v-if="s.itemId" class="session-thumb" :src="`/api/jellyfin/image/${s.itemId}?width=200`" loading="lazy" alt="" />
          <div v-else class="session-thumb session-placeholder">{{ (s.userName || '?').charAt(0).toUpperCase() }}</div>
          <div class="row-main">
            <div class="row-title">{{ s.itemName || 'Aucune lecture en cours' }}</div>
            <div class="row-sub">{{ s.userName }} · {{ s.deviceName || s.client }}</div>
            <template v-if="s.playState !== 'idle'">
              <div class="progress-bar"><span :style="{ width: s.progressPercent + '%' }"></span></div>
              <div class="row-sub">{{ s.playState === 'paused' ? 'Pause' : 'Lecture' }} · {{ s.progressPercent }}% · {{ formatTicks(s.positionTicks) }} / {{ formatTicks(s.runtimeTicks) }}</div>
            </template>
            <div v-else class="row-sub">Inactif</div>
          </div>
        </div>
      </div>
      <div v-else class="empty">Aucune session active.</div>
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
function formatTicks(ticks: number): string {
  const total = Math.floor((ticks || 0) / 10000000)
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60
  if (h > 0) return `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
  return `${m}:${String(s).padStart(2, '0')}`
}
</script>
