<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <ul class="list">
      <li v-for="it in data?.items || []" :key="it.htmlUrl" class="list-row">
        <span class="pill" :class="it.type === 'pr' ? (it.draft ? 'pill-draft' : 'pill-pr') : 'pill-issue'">
          {{ it.type === 'pr' ? 'PR' : 'Issue' }}
        </span>
        <div class="row-main">
          <a class="row-link" :href="it.htmlUrl" target="_blank" rel="noopener noreferrer">
            <span class="row-title">{{ it.title }}</span>
          </a>
          <div class="row-sub">
            <span class="muted">{{ it.repoFullName }}</span>
            <span v-if="it.isReviewRequested" class="pill pill-review" style="margin-left:0.3rem">Revue demandée</span>
            · {{ relativeTime(it.updatedAtIso) }}
          </div>
          <div v-if="it.labels?.length" style="margin-top:0.2rem">
            <span v-for="l in it.labels" :key="l.name" class="label-pill" :style="{ borderColor: '#' + l.color, color: '#' + l.color }">{{ l.name }}</span>
          </div>
        </div>
      </li>
      <li v-if="!(data?.items?.length)" class="empty">Aucune issue/PR.</li>
    </ul>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { relativeTime } from '../format'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
</script>