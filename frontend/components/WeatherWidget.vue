<template>
  <WidgetCard :widget="widget" :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="data?.current">
      <div class="weather-row">
        <div>
          <div class="big-temp">{{ data.current.temperature }}°</div>
          <div class="row-sub">{{ data.current.label }}</div>
          <div class="row-sub">Ressenti {{ data.current.apparentTemperature }}° · Humidité {{ data.current.humidity }}% · Vent {{ data.current.windSpeed }} km/h</div>
        </div>
      </div>
      <div v-if="data.airQuality" style="margin-top:0.6rem">
        <span class="air-pill" :class="airClass(data.airQuality.category)">
          EAQI {{ data.airQuality.europeanAqi }} · {{ data.airQuality.category }}
        </span>
        <span class="row-sub" style="margin-left:0.5rem">
          PM2.5 {{ data.airQuality.pm25 }} · PM10 {{ data.airQuality.pm10 }} · O₃ {{ data.airQuality.ozone }}
        </span>
      </div>
      <div class="daily-row">
        <div v-for="d in data.daily" :key="d.date" class="daily-cell">
          <div class="dow">{{ dayName(d.date) }}</div>
          <div>{{ d.icon }}</div>
          <div class="range">{{ d.min }}° / {{ d.max }}°</div>
          <div class="row-sub">{{ d.precipitationProbability }}%</div>
        </div>
      </div>
    </div>
    <div v-else class="empty">Pas de données météo.</div>
    <div style="margin-top:0.6rem" class="row-sub">
      <RouterLink to="/reglages">Changer de ville</RouterLink>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as any) || null)

function dayName(iso: string): string {
  try {
    return new Intl.DateTimeFormat('fr-FR', { weekday: 'short', timeZone: data.value?.city?.timezone }).format(new Date(iso))
  } catch {
    return iso
  }
}

function airClass(cat: string): string {
  const c = (cat || '').toLowerCase()
  if (c.includes('bon') || c.includes('good') || c.includes('faible')) return 'air-good'
  if (c.includes('moyen') || c.includes('moderate') || c.includes('moyenne')) return 'air-fair'
  return 'air-poor'
}
</script>