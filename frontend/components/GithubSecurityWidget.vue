<template>
  <div class="widget-body">
    <div v-if="!data?.configured" class="empty">Token GitHub non configuré.</div>
    <div v-else-if="!items.length" class="empty">Aucune advisory.</div>
    <ul v-else class="list">
      <li v-for="(a, i) in items" :key="i" class="list-item">
        <a :href="a.htmlUrl" target="_blank" rel="noopener" class="title">{{ a.summary || a.ghsaId }}</a>
        <span class="meta">{{ a.repoFullName }} · {{ (a.severity || 'unknown').toUpperCase() }}{{ a.cveId ? ' · ' + a.cveId : '' }}</span>
        <span class="meta" v-if="a.vulnerabilities?.length">{{ a.vulnerabilities.map((v:any) => v.package).join(', ') }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
const props = defineProps<{ widget: any }>()
const data = computed(() => (props.widget?.data ?? {}) as any)
const items = computed(() => (Array.isArray(data.value?.items) ? data.value.items : []))
</script>

<style scoped>
.widget-body { display: flex; flex-direction: column; gap: 8px; }
.empty { opacity: .7; font-size: 13px; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.list-item { display: flex; flex-direction: column; gap: 2px; padding: 6px 8px; border-radius: 8px; background: rgba(255,255,255,.04); }
.title { font-weight: 600; font-size: 13px; color: var(--accent, #6ea8fe); text-decoration: none; }
.meta { font-size: 11px; opacity: .7; }
</style>
