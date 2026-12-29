<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import type { ClarityRow } from '../model'
import { minutes, pageName, rate } from '../kpi'
import { count } from '../search'
import DataTable from '../components/DataTable.vue'
import KpiTiles from '../components/KpiTiles.vue'
import PeriodPicker from '../components/PeriodPicker.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** Where visitors get stuck, from the figures of Microsoft Clarity that the website keeps every night. */
const props = defineProps<{
  connectPath: string
  connected: boolean
  /** What was wrong last night. */
  error: string | null
  /** The project at Clarity, with the recordings and heatmaps. */
  clarityUrl: string
  periods: number[]
  days: number
  /** First day that was kept. */
  since: string | null
  site: ClarityRow | null
  pages: ClarityRow[]
}>()

const tiles = computed(() => {
  const { site } = props
  if (site === null) return []
  const share = (visits: number) =>
    `Bezoeken, ${rate(site.sessions > 0 ? visits / site.sessions : null)} van het totaal`
  return [
    {
      label: 'Opgenomen bezoeken',
      value: count(site.sessions),
      hint: 'Alleen wie cookies accepteert',
    },
    {
      label: 'Actieve tijd',
      value: minutes(site.seconds),
      hint: 'Minuten per bezoek, gemiddeld',
    },
    { label: 'Kliks zonder effect', value: count(site.deadClicks), hint: share(site.deadClicks) },
    { label: 'Geïrriteerde kliks', value: count(site.rageClicks), hint: share(site.rageClicks) },
    { label: 'Meteen terug', value: count(site.quickBacks), hint: share(site.quickBacks) },
    { label: 'Fout op de pagina', value: count(site.errors), hint: share(site.errors) },
  ]
})
const rows = computed(() =>
  props.pages.map((page, id) => ({
    id,
    cells: {
      name: pageName(page.path),
      sessions: count(page.sessions),
      seconds: minutes(page.seconds),
      scroll: rate(page.scroll),
      deadClicks: count(page.deadClicks),
      rageClicks: count(page.rageClicks),
      quickBacks: count(page.quickBacks),
      errors: count(page.errors),
    },
    editPath: null,
    destroyPath: null,
  })),
)
</script>

<template>
  <Head title="Clarity-cijfers" />
  <UiPageHeader
    title="Clarity-cijfers"
    subtitle="Waar bezoekers vastlopen, uit Microsoft Clarity."
  />
  <UiAlert v-if="!connected"
    >Clarity is nog niet gekoppeld. <Link :href="connectPath">Nu koppelen</Link></UiAlert
  >
  <UiAlert v-else-if="error" tone="error">{{ error }}</UiAlert>
  <UiAlert v-else-if="since === null"
    >Clarity is gekoppeld. De eerste cijfers staan er na middernacht.</UiAlert
  >
  <template v-if="since !== null">
    <PeriodPicker path="/clarity-cijfers" :periods="periods" :days="days"
      >Tot en met gisteren, bewaard sinds {{ since }}</PeriodPicker
    >
    <KpiTiles :tiles="tiles" />
    <UiCard title="Per pagina">
      <DataTable
        label="Clarity-cijfers per pagina"
        :columns="[
          { key: 'name', label: 'Pagina' },
          { key: 'sessions', label: 'Bezoeken' },
          { key: 'seconds', label: 'Actieve tijd' },
          { key: 'scroll', label: 'Gescrold' },
          { key: 'deadClicks', label: 'Klik zonder effect' },
          { key: 'rageClicks', label: 'Geïrriteerd' },
          { key: 'quickBacks', label: 'Meteen terug' },
          { key: 'errors', label: 'Fout' },
        ]"
        :rows="rows"
      />
      <p class="hint">
        De laatste vier kolommen zijn het aantal bezoeken waarin dat gebeurde. Een bezoek aan
        meerdere pagina's staat bij elke pagina.
      </p>
    </UiCard>
  </template>
  <UiCard title="Opnames en heatmaps">
    <p>
      Clarity geeft opnames en heatmaps niet door aan andere systemen. Die bekijk je
      <a :href="clarityUrl" target="_blank" rel="noopener noreferrer">in Clarity zelf</a>.
    </p>
  </UiCard>
</template>
