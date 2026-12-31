<template>
  <WidgetCard :widget="widget" title="Calendrier" :configured="data?.configured !== false" config-hint="Google non connecté." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!settings" class="empty">Chargement…</div>
    <div v-else class="calendar-wrap">
      <div v-if="!googleConnected" class="banner banner-info" style="margin-bottom:0.5rem">
        Google non connecté — seuls les jours fériés s'affichent. Connectez Google dans les Réglages pour l'agenda.
      </div>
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

const settings = ref<any>(null)
const googleConnected = ref(false)
const data = computed(() => (props.widget.data as any) || null)
onMounted(async () => {
  try {
    settings.value = await apiGet('/api/settings')
  } catch {
    settings.value = {}
  }
  try {
    const st = await apiGet<any>('/api/integrations/status')
    googleConnected.value = !!st?.google?.connected
  } catch {
    googleConnected.value = false
  }
})

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, timeGridPlugin, interactionPlugin, listPlugin],
  initialView: settings.value?.calendarDefaultView || 'dayGridMonth',
  firstDay: settings.value?.calendarFirstDay ?? 1,
   locale: frLocale,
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
      .then((d: any) => successCallback((d.events || []).map((e: any) => ({
        ...e,
        backgroundColor: e.color || e.backgroundColor,
        extendedProps: { calendar: e.calendar, account: e.account, color: e.color },
      }))))
      .catch((e: any) => failureCallback(e))
  },
  eventClick: (info: any) => {
    if (info.event.url) {
      window.open(info.event.url, '_blank', 'noopener')
      info.jsEvent.preventDefault()
    }
  },
}))
</script>

<style scoped>
.calendar-wrap { height: 100%; min-height: 16rem; }
:deep(.fc) { height: 100%; }
</style>