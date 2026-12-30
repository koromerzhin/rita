<template>
  <WidgetCard :widget="widget" title="Jellyfin — Derniers films" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else-if="!items.length" class="empty">Aucun film récent.</div>
    <div v-else>
      <JellyfinRecentSlider :items="items" :server-url="data?.serverUrl" />
    </div>
  </WidgetCard>
</template>
<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import JellyfinRecentSlider from './JellyfinRecentSlider.vue'
import type { WidgetMeta } from '../types'
const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
const items = computed(() => (data.value?.recentMovies || (data.value?.recent || []).filter((r: any) => r.type === 'Movie')).slice(0, 8))
</script>
