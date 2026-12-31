<template>
  <WidgetCard :widget="props.widget" :title="title" @refresh="$emit('refresh')" :syncing="syncing">
    <div v-if="!listData" class="empty">Aucun contact récupéré.</div>
    <div v-else-if="!listData.connected" class="empty">Google non connecté — configurez dans Réglages.</div>
    <div v-else-if="!(listData.contacts?.length)" class="empty">Aucun contact trouvé.</div>
    <div v-else class="contacts-list">
      <div v-for="c in listData.contacts" :key="c.name + (c.emails[0] || '')" class="contact-row">
        <img v-if="c.photo" :src="c.photo" class="avatar" alt="" />
        <div class="contact-info">
          <div class="contact-name">{{ c.name }}</div>
          <div v-if="c.organization" class="contact-org">{{ c.organization }}</div>
          <div v-if="c.emails.length" class="contact-detail">
            <span v-for="e in c.emails" :key="e" class="chip email">{{ e }}</span>
          </div>
          <div v-if="c.phones.length" class="contact-detail">
            <span v-for="p in c.phones" :key="p" class="chip phone">{{ p }}</span>
          </div>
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

interface ContactListItem {
  name: string
  photo: string | null
  emails: string[]
  phones: string[]
  organization: string | null
  account: string
  birthdays: { month: number; day: number; year: number | null }[]
}

interface ContactsListData {
  connected: boolean
  count: number
  contacts: ContactListItem[]
  accounts: string[]
}

const listData = computed<ContactsListData | null>(() => (props.widget.data as ContactsListData) || null)
</script>

<style scoped>
.contacts-list { display: flex; flex-direction: column; gap: 0.5rem; }
.contact-row { display: flex; align-items: flex-start; gap: 0.6rem; padding: 0.4rem; border-radius: 0.4rem; background: var(--card-bg, rgba(255,255,255,0.04)); }
.avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
.contact-info { flex: 1; min-width: 0; }
.contact-name { font-weight: 600; font-size: 0.9rem; }
.contact-org { font-size: 0.8rem; color: var(--text-muted, #aaa); font-style: italic; }
.contact-detail { display: flex; flex-wrap: wrap; gap: 0.3rem; margin-top: 0.2rem; }
.chip { font-size: 0.75rem; padding: 0.1rem 0.4rem; border-radius: 0.3rem; background: rgba(255,255,255,0.06); word-break: break-all; }
.chip.email { color: #60a5fa; }
.chip.phone { color: #34d399; }
</style>
