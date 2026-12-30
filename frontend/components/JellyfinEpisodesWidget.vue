<template>
  <WidgetCard :widget="widget" title="Jellyfin — Derniers épisodes" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else-if="!items.length" class="empty">Aucun épisode récent.</div>
    <div v-else class="recent-grid">
      <template v-for="r in items" :key="r.id">
        <a v-if="r.id && data.serverUrl" class="recent-cell recent-link" :href="`${data.serverUrl}/web/#/details?id=${r.id}`" target="_blank" rel="noopener noreferrer" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
        </a>
        <div v-else class="recent-cell" :title="r.name">
          <img v-if="r.hasPrimaryImage" :src="`/api/jellyfin/image/${r.id}?width=200`" loading="lazy" :alt="r.name" />
          <div v-else class="recent-placeholder">{{ r.type }}</div>
        </div>
      </template>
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
const items = computed(() => (data.value?.recentEpisodes || (data.value?.recent || []).filter((r: any) => r.type === 'Episode')).slice(0, 8))
</script>
