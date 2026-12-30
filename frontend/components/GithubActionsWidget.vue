<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="row-sub" style="margin-bottom:0.4rem">
      {{ failingCount }} en échec · {{ runningCount }} en cours · {{ successCount }} OK
    </div>
    <label class="field-row" style="margin-bottom:0.5rem">
      <input type="checkbox" v-model="onlyFailing" />
      <span>Échecs uniquement</span>
    </label>
    <div class="slider-wrap" v-if="filteredRepos.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="r in filteredRepos" :key="r.fullName" class="slide">
          <div class="list-row" style="height:100%">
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
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucun dépôt.</div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { filterCiRepos } from '../utils/widgets'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const sliderRef = ref<HTMLElement | null>(null)
function prev() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollTop <= 1) el.scrollTo({ top: el.scrollHeight - el.clientHeight, behavior: 'smooth' })
  else el.scrollBy({ top: -el.clientHeight, behavior: 'smooth' })
}
function next() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollTop + el.clientHeight >= el.scrollHeight - 1) el.scrollTo({ top: 0, behavior: 'smooth' })
  else el.scrollBy({ top: el.clientHeight, behavior: 'smooth' })
}
const data = computed(() => (props.widget.data as any) || null)
const onlyFailing = ref(false)
const repos = computed(() => (data.value?.repos || []) as any[])
const filteredRepos = computed(() => filterCiRepos(repos.value, onlyFailing.value))
const failingCount = computed(() => repos.value.filter((r: any) => r.status === 'failure').length)
const runningCount = computed(() => repos.value.filter((r: any) => r.status === 'in_progress').length)
const successCount = computed(() => repos.value.filter((r: any) => r.status === 'success').length)
</script>
<style scoped>
.slider { display:flex; flex-direction:column; gap:0.6rem; overflow-y:auto; scroll-snap-type:y mandatory; padding-right:0.4rem; flex:1 1 auto; min-height:0; width:100%; max-height:16rem; }
.slider::-webkit-scrollbar { width:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 4rem; max-height:4rem; scroll-snap-align:start; width:100%; overflow:hidden; }
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
</style>