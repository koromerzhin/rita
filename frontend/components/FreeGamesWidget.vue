<template>
  <WidgetCard :widget="widget" :syncing="syncing" @refresh="$emit('refresh')">
    <div class="tabs">
      <button class="tab" :class="{ active: tab === 'free' }" @click="tab = 'free'">Jeux gratuits</button>
      <button class="tab" :class="{ active: tab === 'deals' }" @click="tab = 'deals'">Promos Steam</button>
    </div>
    <div v-if="tab === 'free'">
      <div v-for="g in data?.giveaways || []" :key="g.id" class="game-card" style="margin-bottom:0.6rem">
        <img class="game-thumb" :src="g.thumbnail" loading="lazy" referrerpolicy="no-referrer" alt="" />
        <div class="game-body">
          <div class="game-title">{{ g.title }}</div>
          <span class="worth-badge">{{ g.worth }}</span>
          <div class="game-desc">{{ g.description }}</div>
          <div class="row-sub" v-if="g.endDateIso">Jusqu'au {{ formatDateTime(g.endDateIso) }}</div>
          <div style="margin-top:0.3rem">
            <a class="btn btn-primary" :href="g.url" target="_blank" rel="noopener noreferrer">Récupérer</a>
          </div>
        </div>
      </div>
      <div v-if="!(data?.giveaways?.length)" class="empty">Aucun jeu gratuit.</div>
    </div>
    <div v-else>
      <div v-for="d in data?.deals || []" :key="d.steamAppId || d.title" class="deal-row" style="margin-bottom:0.5rem">
        <img class="deal-thumb" :src="d.thumb" loading="lazy" alt="" />
        <div class="deal-body">
          <div class="row-title">{{ d.title }}</div>
          <div class="deal-prices">
            <span class="price-old">{{ formatUsd(d.normalPrice) }}</span>
            <span class="price-new">{{ formatUsd(d.salePrice) }}</span>
            <span class="savings-badge">-{{ d.savingsPercent }}%</span>
          </div>
          <div class="row-sub" v-if="d.steamRatingText || d.metacriticScore">
            Steam: {{ d.steamRatingText }} · Metacritic: {{ d.metacriticScore }}
          </div>
          <div style="margin-top:0.3rem; display:flex; gap:0.4rem">
            <a class="btn btn-primary" :href="d.steamUrl" target="_blank" rel="noopener noreferrer">Voir sur Steam</a>
            <a v-if="d.dealUrl" class="btn" :href="d.dealUrl" target="_blank" rel="noopener noreferrer">Offre</a>
          </div>
        </div>
      </div>
      <div v-if="!(data?.deals?.length)" class="empty">Aucune promo.</div>
      <div class="row-sub" style="margin-top:0.5rem">Prix en USD.</div>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { formatUsd, formatDateTime } from '../format'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const tab = ref<'free' | 'deals'>('free')
const data = computed(() => (props.widget.data as any) || null)
</script>