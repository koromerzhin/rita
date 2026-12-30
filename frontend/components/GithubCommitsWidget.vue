<template>
  <div class="widget-body">
    <div v-if="!data?.configured" class="empty">Token GitHub non configuré.</div>
    <div v-else-if="!items.length" class="empty">Aucun commit récent.</div>
    <ul v-else class="list">
      <li v-for="(c, i) in items" :key="i" class="list-item">
        <a :href="c.htmlUrl" target="_blank" rel="noopener" class="title">{{ c.message || '(sans message)' }}</a>
        <span class="meta">{{ c.repoFullName }} · {{ c.sha }} · {{ c.author }}</span>
        <span class="meta">{{ formatIso(c.dateIso) }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
const props = defineProps<{ widget: any }>()
const data = computed(() => (props.widget?.data ?? {}) as any)
const items = computed(() => (Array.isArray(data.value?.items) ? data.value.items : []))
function formatIso(iso: string | null) {
  if (!iso) return ''
  try { return new Date(iso).toLocaleString('fr-FR') } catch { return iso }
}
</script>

<style scoped>
.widget-body { display: flex; flex-direction: column; gap: 8px; }
.empty { opacity: .7; font-size: 13px; }
.list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.list-item { display: flex; flex-direction: column; gap: 2px; padding: 6px 8px; border-radius: 8px; background: rgba(255,255,255,.04); }
.title { font-weight: 600; font-size: 13px; color: var(--accent, #6ea8fe); text-decoration: none; }
.meta { font-size: 11px; opacity: .7; }
</style>
