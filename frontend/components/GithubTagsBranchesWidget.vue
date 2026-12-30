<template>
  <div class="widget-body">
    <div v-if="!data?.configured" class="empty">Token GitHub non configuré.</div>
    <div v-else-if="!items.length" class="empty">Aucun dépôt.</div>
    <div v-for="(repo, i) in items" :key="i" class="repo-block">
      <div class="repo-name">{{ repo.repoFullName }}</div>
      <div v-if="repo.tags?.length" class="section">
        <span class="section-label">Tags</span>
        <span v-for="(t, j) in repo.tags" :key="'t'+j" class="chip">{{ t.name }}</span>
      </div>
      <div v-if="repo.branches?.length" class="section">
        <span class="section-label">Branches</span>
        <span v-for="(b, j) in repo.branches" :key="'b'+j" class="chip" :class="{ protected: b.protected }">{{ b.name }}</span>
      </div>
    </div>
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
.repo-block { padding: 6px 8px; border-radius: 8px; background: rgba(255,255,255,.04); }
.repo-name { font-weight: 600; font-size: 13px; margin-bottom: 4px; }
.section { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; margin-bottom: 4px; }
.section-label { font-size: 11px; opacity: .6; margin-right: 4px; }
.chip { font-size: 11px; padding: 2px 6px; border-radius: 6px; background: rgba(255,255,255,.08); }
.chip.protected { background: rgba(110,168,254,.2); }
</style>
