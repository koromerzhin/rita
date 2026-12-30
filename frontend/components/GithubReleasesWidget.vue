<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="GitHub non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="items.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(r, i) in items" :key="i" class="slide">
          <div class="list-row" style="height:100%">
            <span style="font-size:1.2rem">📦</span>
            <div class="row-main">
              <a class="row-link" :href="r.htmlUrl" target="_blank" rel="noopener noreferrer">
                <span class="row-title">{{ r.name || r.tagName }}</span>
              </a>
              <div class="row-sub">{{ r.repoFullName }} · {{ r.tagName }}{{ r.prerelease ? ' · pre-release' : '' }}{{ r.draft ? ' · draft' : '' }}</div>
              <div class="row-sub">{{ formatIso(r.publishedAtIso) }}</div>
            </div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Aucune release.</div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue'
import WidgetCard from './WidgetCard.vue'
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
const items = computed(() => (Array.isArray(data.value?.items) ? data.value.items : []))
function formatIso(iso: string | null) {
  if (!iso) return ''
  try { return new Date(iso).toLocaleDateString('fr-FR') } catch { return iso }
}
</script>

<style scoped>
.slider { display:flex; flex-direction:column; gap:0.6rem; overflow-y:auto; scroll-snap-type:y mandatory; padding-right:0.4rem; flex:1 1 auto; min-height:0; width:100%; max-height:16rem; }
.slider::-webkit-scrollbar { width:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 4rem; max-height:4rem; scroll-snap-align:start; width:100%; overflow:hidden; }
.slider-wrap { display:flex; align-items:stretch; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; align-self:center; }
</style>
