<template>
  <WidgetCard :widget="props.widget" :title="title" @refresh="$emit('refresh')" :syncing="syncing">
    <div v-if="!contactData" class="empty">Aucun contact récupéré.</div>
    <div v-else-if="!contactData.connected" class="empty">Google non connecté — configurez dans Réglages.</div>
    <div v-else-if="!(contactData.birthdays?.length)" class="empty">Aucun anniversaire trouvé.</div>
    <div v-else class="birthdays-list">
      <div v-for="b in contactData.birthdays" :key="b.name + b.nextDate" class="birthday-row">
        <img v-if="b.photo" :src="b.photo" class="avatar" alt="" />
        <div class="birthday-info">
          <div class="birthday-name">{{ b.name }}</div>
          <div class="birthday-date">
            {{ formatDayMonth(b.day, b.month) }}
            <span v-if="b.year" class="birthday-age">({{ b.age }} ans)</span>
          </div>
        </div>
        <div class="birthday-countdown">
          <span v-if="b.daysUntil === 0" class="today">Aujourd'hui 🎉</span>
          <span v-else-if="b.daysUntil === 1" class="soon">Demain</span>
          <span v-else class="days">{{ b.daysUntil }} j</span>
        </div>
      </div>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import type { WidgetMeta } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean; title?: string }>()
defineEmits<{ (e: 'refresh'): void }>()

interface ContactBirthday {
  name: string
  photo: string | null
  account: string
  month: number
  day: number
  year: number | null
  age: number | null
  nextDate: string | null
  daysUntil: number | null
}

interface ContactsData {
  connected: boolean
  count: number
  birthdays: ContactBirthday[]
  accounts: string[]
}

const contactData = computed<ContactsData | null>(() => (props.widget.data as ContactsData) || null)

function formatDayMonth(day: number, month: number): string {
  const months = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.']
  return `${day} ${months[month - 1]}`
}
</script>

<style scoped>
.birthdays-list { display: flex; flex-direction: column; gap: 0.5rem; }
.birthday-row { display: flex; align-items: center; gap: 0.6rem; padding: 0.4rem; border-radius: 0.4rem; background: var(--card-bg, rgba(255,255,255,0.04)); }
.avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; }
.birthday-info { flex: 1; }
.birthday-name { font-weight: 600; font-size: 0.9rem; }
.birthday-date { font-size: 0.8rem; color: var(--text-muted, #aaa); }
.birthday-age { margin-left: 0.3rem; }
.birthday-countdown { font-size: 0.85rem; font-weight: 600; }
.today { color: #f59e0b; }
.soon { color: #10b981; }
.days { color: var(--text-muted, #aaa); }
</style>