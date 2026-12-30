<template>
  <WidgetCard :widget="widget" title="Jellyfin — Derniers ajouts" :configured="data?.configured !== false" config-hint="Jellyfin non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Jellyfin dans les Réglages.</div>
    <div v-else-if="!recent.length" class="empty">Aucun ajout récent.</div>
    <div v-else>
      <JellyfinRecentSlider :items="recent" :server-url="data?.serverUrl" />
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
const recent = computed(() => (data.value?.recent || []).slice(0, 8))
</script>
