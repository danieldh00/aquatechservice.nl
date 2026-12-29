<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3'
import type { CmsProps, Kpis } from '../model'
import KpiOverview from '../components/KpiOverview.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

defineProps<{
  periods: number[]
  kpis: Kpis
  tiles: { label: string; path: string; count: number }[]
}>()
const page = usePage<CmsProps>()
</script>

<template>
  <Head title="Dashboard" />
  <UiPageHeader
    :title="`Welkom, ${page.props.user?.name ?? ''}`"
    subtitle="Beheer hier de inhoud van aquatechservice.nl."
  />
  <KpiOverview :kpis="kpis" :periods="periods" />
  <h2>Inhoud</h2>
  <div class="tiles">
    <Link v-for="tile in tiles" :key="tile.path" :href="tile.path" class="card">
      <strong>{{ tile.count }}</strong>
      <span>{{ tile.label }}</span>
    </Link>
  </div>
</template>

<style scoped>
h2 {
  margin: 28px 0 12px;
  color: var(--at-navy);
  font-size: 18px;
}

.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 16px;
}

.card {
  display: flex;
  flex-direction: column;
  gap: 4px;
  color: var(--color-text);
  text-decoration: none;
}

.card:hover {
  border-color: var(--at-green);
}

strong {
  color: var(--at-navy);
  font-size: 26px;
}
</style>
