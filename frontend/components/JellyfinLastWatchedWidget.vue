<template>
  <WidgetCard :widget="widget" title="Jellyfin — Dernier visionnage" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else-if="!users.length" class="empty">Aucun visionnage récent.</div>
    <div v-else class="session-list">
      <div v-for="(u, i) in users" :key="u.userName + i" class="session-row">
        <img v-if="u.itemId" class="session-thumb" :src="`/api/jellyfin/image/${u.itemId}?width=200`" loading="lazy" alt="" />
        <div v-else class="session-thumb session-placeholder">{{ (u.userName || '?').charAt(0).toUpperCase() }}</div>
        <div class="row-main">
          <div class="row-title">{{ u.itemName || '—' }}</div>
          <div class="row-sub" v-if="u.type === 'Episode' && (u.seriesName || u.seasonNumber || u.episodeNumber)">
            {{ u.seriesName }}<template v-if="u.seasonNumber || u.episodeNumber"> · S{{ u.seasonNumber ?? '?' }}E{{ u.episodeNumber ?? '?' }}</template>
          </div>
          <div class="row-sub">{{ u.userName }}<template v-if="u.playedAt"> · {{ formatDateTime(u.playedAt) }}</template></div>
        </div>
      </div>
    </div>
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
const users = computed(() => data.value?.users || [])
</script>
