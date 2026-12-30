<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Libraries.io non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured || !(data?.trackedPackages?.length)" class="empty">
      Configurez la clé API Libraries.io et les packages suivis dans les Réglages.
    </div>
    <ul v-else class="list">
      <li v-for="p in data.packages" :key="p.platform + '/' + p.name" class="list-row">
        <div class="row-main">
          <a class="row-link" :href="p.packageManagerUrl" target="_blank" rel="noopener noreferrer">
            <span class="row-title">{{ p.platform }}/{{ p.name }}</span>
          </a>
          <div class="row-sub">
            <span class="pill pill-pr">{{ p.latestVersion }}</span>
            <span v-if="p.changedSinceLastCheck" class="pill" style="background:rgba(52,211,153,0.18);color:var(--success);margin-left:0.3rem">Nouveau !</span>
            <span style="margin-left:0.4rem">★ {{ p.stars }}</span>
            <span v-if="p.latestReleaseAtIso" style="margin-left:0.4rem">· {{ relativeTime(p.latestReleaseAtIso) }}</span>
          </div>
          <div class="row-sub" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">{{ p.description }}</div>
        </div>
      </li>
      <li v-if="!(data?.packages?.length)" class="empty">Aucun package suivi.</li>
    </ul>
    <div style="margin-top:0.5rem" class="row-sub">
      <RouterLink to="/reglages">Gérer les packages</RouterLink>
    </div>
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