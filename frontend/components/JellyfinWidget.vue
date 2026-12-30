<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">
      Configurez Jellyfin dans les Réglages.
    </div>
    <div v-else>
      <div class="row-sub">{{ data.server?.name }} · v{{ data.server?.version }}</div>
      <div class="counts-grid" style="margin-top:0.5rem">
        <div v-if="counts.movies" class="count-cell"><div class="n">{{ data.counts?.movies ?? 0 }}</div><div class="l">Films</div></div>
        <div v-if="counts.series" class="count-cell"><div class="n">{{ data.counts?.series ?? 0 }}</div><div class="l">Séries</div></div>
        <div v-if="counts.episodes" class="count-cell"><div class="n">{{ data.counts?.episodes ?? 0 }}</div><div class="l">Épisodes</div></div>
        <div v-if="counts.songs" class="count-cell"><div class="n">{{ data.counts?.songs ?? 0 }}</div><div class="l">Morceaux</div></div>
        <div v-if="counts.collections" class="count-cell"><div class="n">{{ data.counts?.collections ?? 0 }}</div><div class="l">Collections</div></div>
      </div>
      <div v-if="data.sessions?.length" style="margin-top:0.7rem">
        <div class="row-title" style="margin-bottom:0.3rem">Sessions Jellyfin</div>
        <div v-for="(s, i) in data.sessions" :key="s.sessionId || i" class="session-row">
          <img v-if="s.itemId" class="session-thumb" :src="`/api/jellyfin/image/${s.itemId}?width=200`" loading="lazy" alt="" />
          <div v-else class="session-thumb session-placeholder">{{ (s.userName || '?').charAt(0).toUpperCase() }}</div>
          <div class="row-main">
            <div class="row-title">{{ s.itemName || 'Aucune lecture en cours' }}</div>
            <div class="row-sub">{{ s.userName }} · {{ s.deviceName || s.client }}</div>
            <template v-if="s.playState !== 'idle'">
              <div class="progress-bar"><span :style="{ width: s.progressPercent + '%' }"></span></div>
              <div class="row-sub">{{ s.playState === 'paused' ? 'Pause' : 'Lecture' }} · {{ s.progressPercent }}%</div>
            </template>
            <div v-else class="row-sub">Inactif</div>
          </div>
        </div>
      </div>
      <div v-if="data.recent?.length" style="margin-top:0.7rem">
        <div class="row-title" style="margin-bottom:0.3rem">Derniers ajouts</div>
        <div class="recent-grid">
          <div v-for="r in data.recent" :key="r.id" class="recent-cell">
            <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" alt="" />
            <div v-else class="recent-placeholder">{{ r.type }}</div>
            <a v-if="r.id && data.serverUrl" :href="`${data.serverUrl}/web/#/details?id=${r.id}`" target="_blank" rel="noopener noreferrer">{{ r.name }}</a>
            <div v-else>{{ r.name }}</div>
          </div>
        </div>
      </div>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { state } from '../stores/dashboard'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
const counts = computed(() => state.settings?.jellyfinCounts ?? { movies: true, series: true, episodes: true, songs: false })
</script>