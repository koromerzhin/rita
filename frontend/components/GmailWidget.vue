<template>
  <WidgetCard :widget="widget" :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.connected" class="empty">
      Google non connecté.
      <div style="margin-top:0.4rem"><a class="btn" href="/auth/google/connect">Connecter Google</a></div>
    </div>
    <div v-else>
      <div class="row-sub" style="margin-bottom:0.4rem">{{ data.unreadCount }} non lus affichés</div>
      <ul class="list">
        <li v-for="m in data.messages" :key="m.id" class="list-row">
          <div class="row-main">
            <a class="row-link" :href="m.url" target="_blank" rel="noopener noreferrer">
              <div class="row-title">{{ m.subject || '(sans objet)' }}</div>
            </a>
            <div class="row-sub">{{ m.fromName }} · {{ relativeTime(m.receivedAtIso) }}</div>
            <div class="row-sub" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">{{ m.snippet }}</div>
          </div>
        </li>
        <li v-if="!data.messages?.length" class="empty">Aucun message non lu.</li>
      </ul>
    </div>
  </WidgetCard>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import WidgetCard from './WidgetCard.vue'
import { relativeTime } from '../format'
import type { WidgetMeta, GmailMessage } from '../types'

const props = defineProps<{ widget: WidgetMeta; syncing?: boolean }>()
defineEmits<{ (e: 'refresh'): void }>()
const data = computed(() => (props.widget.data as { connected: boolean; unreadCount: number; messages: GmailMessage[] } | null) || null)
</script>