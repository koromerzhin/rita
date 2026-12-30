<template>
  <WidgetCard :widget="widget" title="Steam — Compte" :configured="data?.configured !== false" config-hint="Steam non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Steam (clé API + SteamID) dans les Réglages.</div>
    <div v-else-if="!data.account" class="empty">Profil Steam indisponible.</div>
    <div v-else class="steam-account">
      <img v-if="data.account.avatarUrl" class="steam-avatar" :src="data.account.avatarUrl" alt="" />
      <div class="steam-info">
        <div class="row-title">{{ data.account.personaName || '—' }}</div>
        <div class="row-sub" v-if="data.account.steamLevel !== null">Niveau Steam : {{ data.account.steamLevel }}</div>
        <div class="row-sub">Statut : {{ statusLabel(data.account.personaState) }}</div>
        <div class="row-sub" v-if="data.account.countryCode">Pays : {{ data.account.countryCode }}</div>
        <div class="row-sub" v-if="data.account.timeCreated">Membre depuis : {{ formatDateTime(data.account.timeCreated) }}</div>
        <div v-if="data.account.profileUrl" style="margin-top:0.4rem">
          <a class="btn" :href="data.account.profileUrl" target="_blank" rel="noopener noreferrer">Voir le profil Steam</a>
        </div>
      </div>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { formatDateTime } from '../format'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()

const data = computed(() => (props.widget.data as any) || null)

function statusLabel(state: number): string {
  switch (state) {
    case 1: return 'En ligne'
    case 2: return 'Occupé'
    case 3: return 'Absent'
    case 4: return 'Hors ligne (veille)'
    case 5: return 'Cherche à échanger'
    case 6: return 'Cherche à jouer'
    default: return 'Hors ligne'
  }
}
</script>

<style scoped>
.steam-account { display: flex; gap: 0.8rem; align-items: center; }
.steam-avatar { width: 64px; height: 64px; border-radius: 8px; object-fit: cover; }
.steam-info { display: flex; flex-direction: column; gap: 0.2rem; }
</style>
