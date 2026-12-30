<template>
  <WidgetCard :widget="widget" :syncing="syncing" @refresh="$emit('refresh')">
    <div class="slider-wrap" v-if="cities.length">
      <button class="slider-btn" type="button" @click="prev">‹</button>
      <div class="slider" ref="sliderRef">
        <div v-for="(c, ci) in cities" :key="ci" class="slide">
          <div class="weather-city">
            <div class="row-sub" style="font-weight:600;margin-bottom:0.25rem">{{ c.city?.name }}<span v-if="c.city?.admin1"> · {{ c.city.admin1 }}</span></div>
            <div v-if="c.current" class="weather-row">
              <div class="weather-icon">{{ iconEmoji(c.current.weatherIcon) }}</div>
              <div>
                <div class="big-temp">{{ c.current.temperature }}°</div>
                <div class="row-sub">{{ c.current.weatherLabel }}</div>
                <div class="row-sub">Ressenti {{ c.current.apparentTemperature }}° · Humidité {{ c.current.humidity }}% · Vent {{ c.current.windSpeed }} km/h</div>
              </div>
            </div>
            <div v-if="c.airQuality" style="margin-top:0.6rem">
              <span class="air-pill" :class="airClass(c.airQuality.category)">
                EAQI {{ c.airQuality.europeanAqi }} · {{ c.airQuality.category }}
              </span>
              <span class="row-sub" style="margin-left:0.5rem">
                PM2.5 {{ c.airQuality.pm25 }} · PM10 {{ c.airQuality.pm10 }} · O₃ {{ c.airQuality.ozone }}
              </span>
            </div>
            <div class="daily-row">
              <div v-for="d in c.daily" :key="d.date" class="daily-cell">
                <div class="dow">{{ dayName(d.date, c.city?.timezone) }}</div>
                <div class="daily-icon">{{ iconEmoji(d.weatherIcon) }}</div>
                <div class="range">{{ d.min }}° / {{ d.max }}°</div>
                <div class="row-sub">{{ d.precipitationProbability }}%</div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <button class="slider-btn" type="button" @click="next">›</button>
    </div>
    <div v-else class="empty">Pas de données météo.</div>
    <div v-if="cities.length" class="row-sub" style="margin-top:0.4rem">
      <details>
        <summary>Légende EAQI (European Air Quality Index)</summary>
        <div>EAQI = indice européen de qualité de l'air (0 à 100+). 0–20 Bon · 21–40 Moyen · 41–60 Dégradé · 61–80 Mauvais · 81–100 Très mauvais · &gt;100 Extrêmement mauvais</div>
      </details>
    </div>
    <div style="margin-top:0.6rem" class="row-sub">
      <RouterLink to="/reglages">Gérer les villes</RouterLink>
    </div>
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
  if (el.scrollLeft <= 1) el.scrollTo({ left: el.scrollWidth - el.clientWidth, behavior: 'smooth' })
  else el.scrollBy({ left: -el.clientWidth, behavior: 'smooth' })
}
function next() {
  const el = sliderRef.value
  if (!el) return
  if (el.scrollLeft + el.clientWidth >= el.scrollWidth - 1) el.scrollTo({ left: 0, behavior: 'smooth' })
  else el.scrollBy({ left: el.clientWidth, behavior: 'smooth' })
}
const data = computed(() => (props.widget.data as any) || null)
const cities = computed(() => {
  if (Array.isArray(data.value?.cities) && data.value.cities.length) return data.value.cities
  if (data.value?.current) return [data.value]
  return []
})

const iconMap: Record<string, string> = {
  sun: '☀️', 'cloud-sun': '⛅', cloud: '☁️', fog: '🌫️', drizzle: '🌦️',
  rain: '🌧️', snow: '❄️', storm: '⛈️',
}

function iconEmoji(name: string): string {
  return iconMap[name] || '🌤️'
}

function dayName(iso: string, tz?: string): string {
  try {
    return new Intl.DateTimeFormat('fr-FR', { weekday: 'short', timeZone: tz || 'Europe/Paris' }).format(new Date(iso))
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

<style scoped>
.weather-icon { font-size: 2rem; line-height: 1; margin-bottom: 0.25rem; }
.daily-icon { font-size: 1.2rem; }
.slider { display:flex; gap:0.6rem; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:0.4rem; flex:1 1 auto; min-width:0; height:100%; }
.slider::-webkit-scrollbar { height:6px; }
.slider::-webkit-scrollbar-thumb { background:rgba(255,255,255,0.2); border-radius:3px; }
.slide { flex:0 0 100%; scroll-snap-align:start; height:100%; }
.slider-wrap { display:flex; align-items:center; gap:0.4rem; height:100%; flex:1 1 auto; min-height:0; }
.slider-btn { flex:0 0 auto; border:1px solid rgba(255,255,255,0.15); background:rgba(255,255,255,0.05); color:inherit; border-radius:6px; width:28px; height:28px; cursor:pointer; }
</style>
