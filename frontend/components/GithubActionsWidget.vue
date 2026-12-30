<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="row-sub" style="margin-bottom:0.4rem">
      {{ failingCount }} en échec · {{ runningCount }} en cours · {{ successCount }} OK
    </div>
    <label class="field-row" style="margin-bottom:0.5rem">
      <input type="checkbox" v-model="onlyFailing" />
      <span>Échecs uniquement</span>
    </label>
    <ul class="list">
      <li v-for="r in filteredRepos" :key="r.fullName" class="list-row">
        <span style="font-size:1.1rem">
          <span v-if="r.status === 'failure'" style="color:var(--danger)">✗</span>
          <span v-else-if="r.status === 'in_progress'" style="color:var(--warning)">⟳</span>
          <span v-else-if="r.status === 'success'" style="color:var(--success)">✓</span>
          <span v-else style="color:var(--muted)">—</span>
        </span>
        <div class="row-main">
          <a class="row-link" :href="r.runsUrl" target="_blank" rel="noopener noreferrer">
            <span class="row-title">{{ r.fullName }}</span>
          </a>
          <div v-if="r.failingWorkflowName" class="row-sub">{{ r.failingWorkflowName }}</div>
          <ul class="list" style="margin-top:0.3rem">
            <li v-for="run in r.runs" :key="run.htmlUrl" class="row-sub">
              <a :href="run.htmlUrl" target="_blank" rel="noopener noreferrer">{{ run.name }}</a>
              <span v-if="run.conclusion" class="pill" style="margin-left:0.3rem">{{ run.conclusion }}</span>
            </li>
          </ul>
        </div>
      </li>
      <li v-if="!filteredRepos.length" class="empty">Aucun dépôt.</li>
    </ul>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { filterCiRepos } from '../utils/widgets'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
const onlyFailing = ref(false)
const repos = computed(() => (data.value?.repos || []) as any[])
const filteredRepos = computed(() => filterCiRepos(repos.value, onlyFailing.value))
const failingCount = computed(() => repos.value.filter((r: any) => r.status === 'failure').length)
const runningCount = computed(() => repos.value.filter((r: any) => r.status === 'in_progress').length)
const successCount = computed(() => repos.value.filter((r: any) => r.status === 'success').length)
</script>