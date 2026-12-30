<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="data?._partialError" class="banner banner-warn" style="margin-bottom:0.4rem">{{ data._partialError }}</div>
    <ul class="list">
      <li v-for="r in data?.repos || []" :key="r.fullName" class="list-row">
        <div class="row-main">
          <a class="row-link" :href="r.htmlUrl" target="_blank" rel="noopener noreferrer">
            <span class="row-title">{{ r.fullName }}</span>
            <span v-if="r.private" class="pill" style="margin-left:0.3rem">privé</span>
          </a>
          <div class="row-sub">
            <span>Issues ouvertes : {{ r.openIssues }}</span>
            ·
            <span>PR ouvertes : {{ r.openPulls }}</span>
            <span v-if="r.openTotal > 0" class="muted"> (total {{ r.openTotal }})</span>
          </div>
        </div>
      </li>
      <li v-if="!(data?.repos?.length)" class="empty">Aucun dépôt.</li>
    </ul>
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