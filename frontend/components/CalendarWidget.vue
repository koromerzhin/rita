<template>
  <WidgetCard :widget="widget" :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="data?.holidaysToday?.length" class="banner banner-info">
      Aujourd'hui férié : {{ data.holidaysToday.map((h: any) => h.localName).join(', ') }}
    </div>
    <div v-else-if="data?.nextHoliday" class="banner banner-info">
      Prochain férié : {{ data.nextHoliday.localName }} (dans {{ data.nextHoliday.daysUntil }} j)
    </div>
    <div v-if="!data?.googleConnected" class="cta-block">
      Agenda non connecté — <a href="/auth/google/connect">Connecter Google</a> pour voir l'agenda.
    </div>
    <ul class="list">
      <li v-for="e in data?.events || []" :key="e.id" class="list-row">
        <div class="row-main">
          <div class="row-title">
            <a class="row-link" :href="e.htmlLink" target="_blank" rel="noopener noreferrer">{{ e.summary }}</a>
          </div>
          <div class="row-sub">
            <span v-if="e.allDay" class="pill pill-issue">Journée entière</span>
            <span v-else>{{ formatTime(e.startIso) }}–{{ formatTime(e.endIso) }}</span>
            <span v-if="e.location"> · {{ e.location }}</span>
          </div>
          <div v-if="e.meetLink" class="row-sub">
            <a :href="e.meetLink" target="_blank" rel="noopener noreferrer">Rejoindre Meet</a>
          </div>
        </div>
      </li>
      <li v-if="!(data?.events?.length)" class="empty">Aucun événement aujourd'hui.</li>
    </ul>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)

function formatTime(iso: string): string {
  if (!iso) return ''
  try {
    return new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' }).format(new Date(iso))
  } catch {
    return iso
  }
}
</script>