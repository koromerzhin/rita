<template>
  <WidgetCard :widget="widget" :configured="data?.configured !== false" config-hint="Roblox non configuré." :syncing="syncing" @refresh="$emit('refresh')">
    <div v-if="!data?.configured" class="empty">Configurez Roblox (pseudo + cookie optionnel) dans les Réglages.</div>
    <div v-else>
      <div class="roblox-profile">
        <img v-if="data.avatarUrl" class="roblox-avatar" :src="data.avatarUrl" alt="" />
        <div class="roblox-info">
          <div class="row-title">{{ data.user?.displayName || data.user?.name }}</div>
          <div class="row-sub">@{{ data.user?.name }}</div>
          <div class="row-sub" v-if="data.user?.created">Créé le {{ formatDate(data.user.created) }}</div>
          <div class="row-sub" v-if="data.user?.hasVerifiedBadge">✔ Badge vérifié</div>
        </div>
      </div>
      <div class="roblox-stats">
        <div class="stat"><span class="stat-value">{{ data.stats?.friends ?? 0 }}</span><span class="stat-label">Amis</span></div>
        <div class="stat"><span class="stat-value">{{ data.stats?.followers ?? 0 }}</span><span class="stat-label">Followers</span></div>
        <div class="stat"><span class="stat-value">{{ data.stats?.following ?? 0 }}</span><span class="stat-label">Following</span></div>
        <div class="stat" v-if="data.cookieConfigured"><span class="stat-value">{{ data.onlineCount ?? 0 }}</span><span class="stat-label">En ligne</span></div>
      </div>
      <div v-if="data._partialError" class="banner banner-warn" style="margin-top:0.4rem">{{ data._partialError }}</div>
      <div v-if="data.cookieConfigured && data.friends?.length" class="roblox-friends">
        <div class="row-sub" style="margin-top:0.6rem;font-weight:600">Amis ({{ data.friends.length }})</div>
        <div v-for="f in data.friends" :key="f.id" class="friend-row">
          <img v-if="f.avatarUrl" class="friend-avatar" :src="f.avatarUrl" alt="" />
          <div class="friend-avatar placeholder" v-else>👤</div>
          <div class="friend-body">
            <div class="row-title">{{ f.displayName || f.name }}</div>
            <div class="row-sub">@{{ f.name }}</div>
          </div>
          <span class="status-badge" :class="'status-' + (f.presence?.type ?? 0)">{{ f.presence?.label }}</span>
        </div>
        <div v-if="!data.friends?.length" class="empty">Aucun ami.</div>
      </div>
      <div v-else-if="data.cookieConfigured" class="empty" style="margin-top:0.4rem">Aucun ami récupéré (profil peut être privé).</div>
      <div v-else class="cta-block" style="margin-top:0.4rem">
        Ajoutez le cookie <code>.ROBLOSECURITY</code> dans les Réglages pour voir le statut de vos amis.
      </div>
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

function formatDate(iso: string): string {
  if (!iso) return ''
  try {
    return new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' }).format(new Date(iso))
  } catch {
    return iso
  }
}
</script>

<style scoped>
.roblox-profile { display: flex; gap: 0.75rem; align-items: center; margin-bottom: 0.6rem; }
.roblox-avatar { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; flex: 0 0 auto; }
.roblox-info { flex: 1 1 auto; min-width: 0; }
.roblox-stats { display: flex; gap: 0.5rem; flex-wrap: wrap; margin: 0.5rem 0; }
.stat { display: flex; flex-direction: column; align-items: center; padding: 0.4rem 0.6rem; border-radius: 8px; background: rgba(255,255,255,0.04); min-width: 60px; }
.stat-value { font-size: 1.1rem; font-weight: 700; }
.stat-label { font-size: 0.72rem; opacity: 0.7; }
.friend-row { display: flex; align-items: center; gap: 0.5rem; padding: 0.35rem 0; border-bottom: 1px solid rgba(255,255,255,0.06); }
.friend-avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; flex: 0 0 auto; }
.friend-avatar.placeholder { display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.08); }
.friend-body { flex: 1 1 auto; min-width: 0; }
.status-badge { font-size: 0.72rem; padding: 0.15rem 0.45rem; border-radius: 999px; white-space: nowrap; }
.status-0 { background: rgba(255,255,255,0.08); opacity: 0.6; }
.status-1 { background: rgba(34,197,94,0.2); color: #4ade80; }
.status-2 { background: rgba(59,130,246,0.2); color: #60a5fa; }
.status-3 { background: rgba(168,85,247,0.2); color: #c084fc; }
</style>