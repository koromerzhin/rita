<template>
  <div class="card">
    <div class="card-header">
      <span class="status-dot" :class="`status-${widget.status}`"></span>
      <span class="card-title">{{ title || widget.title }}</span>
      <span class="card-meta" :title="widget.lastSyncAt || ''">
        {{ widget.lastSyncAt ? relativeTime(widget.lastSyncAt) : 'jamais synchronisé' }}
      </span>
      <button class="refresh-btn" type="button" :disabled="syncing" @click="$emit('refresh')" :title="'Rafraîchir'">
        <span :class="{ spinning }">↻</span>
      </button>
    </div>

    <div v-if="widget.status === 'error' && widget.data" class="banner banner-error">
      Dernière synchro en échec — données du {{ widget.lastSyncAt ? formatDateTime(widget.lastSyncAt) : '—' }}.
      <div v-if="widget.errorMessage" class="row-sub">{{ widget.errorMessage }}</div>
    </div>
    <div v-else-if="widget.status === 'error'" class="banner banner-error">
      {{ widget.errorMessage || 'Erreur de synchronisation' }}
      <div v-if="!configured && configHint" class="cta-block" style="margin-top:0.4rem">
        {{ configHint }} <RouterLink to="/reglages">Configurer dans Réglages</RouterLink>
      </div>
    </div>
    <div v-else-if="widget.status === 'partial'" class="banner banner-warn">
      {{ widget.errorMessage || 'Synchronisation partielle' }}
    </div>

    <div v-if="widget.status === 'never_synced' && !widget.data" class="empty">
      En attente de la première synchronisation…
      <div style="margin-top:0.4rem">
        <button class="btn" type="button" @click="$emit('refresh')">Synchroniser maintenant</button>
      </div>
    </div>

    <div v-if="!configured && configHint && widget.status !== 'error'" class="cta-block">
      {{ configHint }} <RouterLink to="/reglages">Configurer dans Réglages</RouterLink>
    </div>

    <slot />
    <slot name="actions" />
  </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { relativeTime, formatDateTime } from '../format'
import type { WidgetMeta } from '../types'

const props = defineProps<{
  widget: WidgetMeta
  title?: string
  configured?: boolean
  configHint?: string
  syncing?: boolean
}>()

defineEmits<{ (e: 'refresh'): void }>()

const syncing = computed(() => props.syncing ?? false)
const spinning = computed(() => props.syncing ?? false)
</script>