<template>
  <div class="widget-body">
    <div v-if="!data?.configured" class="empty">Token GitHub non configuré.</div>
    <div v-else-if="!items.length" class="empty">Aucune release.</div>
    <ul v-else class="list">
      <li v-for="(r, i) in items" :key="i" class="list-item">
        <a :href="r.htmlUrl" target="_blank" rel="noopener" class="title">{{ r.name || r.tagName }}</a>
        <span class="meta">{{ r.repoFullName }} · {{ r.tagName }}{{ r.prerelease ? ' · pre-release' : '' }}{{ r.draft ? ' · draft' : '' }}</span>
        <span class="meta">{{ formatIso(r.publishedAtIso) }}</span>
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
  try { return new Date(iso).toLocaleDateString('fr-FR') } catch { return iso }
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
