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
    <div class="calendar-wrap">
      <FullCalendar :options="calendarOptions" />
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import timeGridPlugin from '@fullcalendar/timegrid'
import interactionPlugin from '@fullcalendar/interaction'
import listPlugin from '@fullcalendar/list'
import frLocale from '@fullcalendar/core/locales/fr'
import WidgetCard from './WidgetCard.vue'
import { apiGet } from '../api'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)
const settings = ref<any>(null)
onMounted(async () => {
  try {
    settings.value = await apiGet('/api/settings')
  } catch {
    settings.value = {}
  }
})

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, listPlugin],
  initialView: settings.value?.calendarDefaultView || 'dayGridMonth',
  firstDay: settings.value?.calendarFirstDay ?? 1,
  locale: frLocale,
  height: 'auto',
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek',
  },
  weekends: true,
  nowIndicator: true,
  events: (fetchInfo: any, successCallback: any, failureCallback: any) => {
    const country = settings.value?.calendarCountry || 'FR'
    const url = `/api/calendar/events?start=${encodeURIComponent(fetchInfo.startStr)}&end=${encodeURIComponent(fetchInfo.endStr)}&country=${encodeURIComponent(country)}`
    apiGet(url)
      .then((d: any) => successCallback(d.events || []))
      .catch((e: any) => failureCallback(e))
  },
  eventClick: (info: any) => {
    if (info.event.url) {
      window.open(info.event.url, '_blank', 'noopener')
      info.jsEvent.preventDefault()
    }
  },
}))

function formatTime(iso: string): string {
  if (!iso) return ''
  try {
    return new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' }).format(new Date(iso))
  } catch {
    return iso
  }
}
</script>

<style scoped>
.calendar-wrap { margin-top: 0.75rem; min-height: 16rem; }
.calendar-wrap :deep(.fc) { height: 100%; }
</style>