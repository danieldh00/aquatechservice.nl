<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import type { CmsProps, KpiSummary, Row } from '../model'
import { kpiTiles, periodName } from '../kpi'
import DataTable from '../components/DataTable.vue'
import KpiTiles from '../components/KpiTiles.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

const props = defineProps<{
  kpis: KpiSummary
  figuresPath: string
  requestsPath: string
  /** The newest requests. */
  latest: Row[]
  /** Requests of which the mail did not go out. */
  failedMails: number
  /** Why new requests are not mailed, or soon will not be. */
  mailWarning: { text: string; path: string } | null
}>()
const page = usePage<CmsProps>()

const tiles = computed(() => {
  const all = kpiTiles(props.kpis)
  return [
    { ...all.requests, path: props.requestsPath },
    { ...all.visits, path: props.figuresPath },
    { ...all.rate, path: props.figuresPath },
  ]
})
</script>

<template>
  <Head title="Dashboard" />
  <UiPageHeader
    :title="`Welkom, ${page.props.user?.name ?? ''}`"
    :subtitle="`De afgelopen ${periodName(kpis.days)} op aquatechservice.nl.`"
  />
  <UiAlert v-if="failedMails > 0" tone="error"
    >{{
      failedMails === 1
        ? 'Van 1 aanvraag is de mail niet verstuurd.'
        : `Van ${String(failedMails)} aanvragen is de mail niet verstuurd.`
    }}
    <Link :href="requestsPath">Bekijk de aanvragen</Link></UiAlert
  >
  <UiAlert v-if="mailWarning" tone="warning"
    >{{ mailWarning.text }} <Link :href="mailWarning.path">Naar de instellingen</Link></UiAlert
  >
  <KpiTiles :tiles="tiles" />
  <UiCard title="Laatste aanvragen">
    <template #actions><Link :href="requestsPath">Alle aanvragen</Link></template>
    <DataTable
      label="Laatste aanvragen"
      :columns="[
        { key: 'date', label: 'Datum', short: true },
        { key: 'name', label: 'Naam' },
      ]"
      :rows="latest"
    >
      <template #actions="{ row }">
        <Link v-if="row.editPath" :href="row.editPath">Bekijken</Link>
      </template>
    </DataTable>
  </UiCard>
</template>
