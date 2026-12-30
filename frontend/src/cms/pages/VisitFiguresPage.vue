<script setup lang="ts">
import { computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import type { ContactTotals, CookieTotals, DayFigures, Kpis, Row } from '../model'
import { barName, contactTiles, cookieShares, cookieTiles, kpiTiles, pageName, rate } from '../kpi'
import { count } from '../search'
import BarChart from '../components/BarChart.vue'
import DataTable from '../components/DataTable.vue'
import KpiTiles from '../components/KpiTiles.vue'
import PeriodPicker from '../components/PeriodPicker.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** New requests and visits in one period, with where the visitors came from and what they looked at. */
const props = defineProps<{
  kpis: Kpis
  contact: DayFigures<ContactTotals>
  cookies: DayFigures<CookieTotals>
  periods: number[]
}>()

const tiles = computed(() => Object.values(kpiTiles(props.kpis)))
const charts = computed(() => [
  {
    title: 'Aanvragen',
    color: 'var(--at-green)',
    bars: props.kpis.bars.map((bar) => ({ name: barName(bar), value: bar.requests })),
  },
  {
    title: 'Bezoeken',
    color: 'var(--at-navy)',
    bars: props.kpis.bars.map((bar) => ({ name: barName(bar), value: bar.visits })),
  },
])
const row = (id: number, cells: Row['cells']): Row => ({
  id,
  cells,
  editPath: null,
  destroyPath: null,
})
const days = computed(() =>
  props.kpis.bars.map((bar, id) =>
    row(id, {
      name: barName(bar),
      requests: bar.requests ?? 'Niet geteld',
      visits: bar.visits ?? 'Niet geteld',
    }),
  ),
)
const pages = computed(() =>
  props.kpis.pages.map((page, id) =>
    row(id, {
      name: pageName(page.path),
      views: count(page.views),
      visits: count(page.visits),
    }),
  ),
)
const sources = computed(() =>
  props.kpis.sources.map((source, id) =>
    row(id, {
      name: source.label,
      visits: count(source.visits),
      share: rate(props.kpis.now.visits > 0 ? source.visits / props.kpis.now.visits : null),
      requests: count(source.requests),
    }),
  ),
)
const contact = computed(() =>
  props.contact.bars.map((bar, id) =>
    row(id, { name: barName(bar), phone: count(bar.phone), whatsapp: count(bar.whatsapp) }),
  ),
)
const cookies = computed(() =>
  props.cookies.bars.map((bar, id) =>
    row(id, {
      name: barName(bar),
      shown: count(bar.shown),
      agreed: count(bar.agreed),
      refused: count(bar.refused),
      share: rate(cookieShares(bar).agreed),
    }),
  ),
)
</script>

<template>
  <Head title="Bezoekcijfers" />
  <UiPageHeader
    title="Bezoekcijfers"
    subtitle="Aanvragen en bezoeken op aquatechservice.nl, geteld door de website zelf."
  />
  <section class="stack" aria-label="Aanvragen en bezoeken">
    <PeriodPicker
      path="/bezoekcijfers"
      :periods="periods"
      :days="kpis.days"
      :only="['kpis', 'contact', 'cookies']"
      >{{ kpis.from }} tot en met vandaag</PeriodPicker
    >
    <KpiTiles :tiles="tiles" />
    <div class="pair">
      <UiCard v-for="chart in charts" :key="chart.title" :title="chart.title">
        <BarChart :label="chart.title" :bars="chart.bars" :color="chart.color" />
      </UiCard>
    </div>
    <div class="pair">
      <UiCard title="Best bekeken pagina's">
        <DataTable
          label="Best bekeken pagina's"
          :columns="[
            { key: 'name', label: 'Pagina' },
            { key: 'views', label: 'Bekeken' },
            { key: 'visits', label: 'Hier binnengekomen' },
          ]"
          :rows="pages"
        />
      </UiCard>
      <UiCard title="Waar bezoekers vandaan komen">
        <DataTable
          label="Waar bezoekers vandaan komen"
          :columns="[
            { key: 'name', label: 'Herkomst' },
            { key: 'visits', label: 'Bezoeken' },
            { key: 'share', label: 'Aandeel' },
            { key: 'requests', label: 'Aanvragen' },
          ]"
          :rows="sources"
        />
        <p class="hint">
          Waarop ze in Google zoeken, staat bij
          <Link href="/google-cijfers">Google-cijfers</Link>, en waar ze vastlopen bij
          <Link href="/clarity-cijfers">Clarity-cijfers</Link>.
        </p>
      </UiCard>
    </div>
    <UiCard title="Aanvragen en bezoeken als tabel" folds>
      <DataTable
        label="Aanvragen en bezoeken per periode"
        :columns="[
          { key: 'name', label: 'Datum' },
          { key: 'requests', label: 'Aanvragen' },
          { key: 'visits', label: 'Bezoeken' },
        ]"
        :rows="days"
      />
    </UiCard>
    <UiCard title="Bellen en WhatsApp">
      <KpiTiles :tiles="contactTiles(props.contact, kpis.days)" />
      <DataTable
        v-if="contact.length > 0"
        label="Klikken op bellen en WhatsApp per periode"
        :columns="[
          { key: 'name', label: 'Datum' },
          { key: 'phone', label: 'Bellen' },
          { key: 'whatsapp', label: 'WhatsApp' },
        ]"
        :rows="contact"
      />
      <p class="hint">
        Dit zijn klikken op het telefoonnummer en op WhatsApp, geen gevoerde gesprekken. Wie het
        nummer overtypt, telt niet mee. Meer keren klikken in hetzelfde bezoek telt meestal één
        keer. Ook hiervan bewaart de website alleen aantallen per dag.
      </p>
    </UiCard>
    <UiCard title="Cookiemelding">
      <KpiTiles :tiles="cookieTiles(props.cookies, kpis.days)" />
      <DataTable
        v-if="cookies.length > 0"
        label="Keuzes bij de cookiemelding per periode"
        :columns="[
          { key: 'name', label: 'Datum' },
          { key: 'shown', label: 'Getoond' },
          { key: 'agreed', label: 'Geaccepteerd' },
          { key: 'refused', label: 'Geweigerd' },
          { key: 'share', label: 'Deel akkoord' },
        ]"
        :rows="cookies"
      />
      <p class="hint">
        Getoond telt één keer per bezoek, voor wie nog niet gekozen heeft. Ook hiervan bewaart de
        website alleen aantallen per dag.
      </p>
    </UiCard>
    <UiCard title="Hoe dit geteld wordt" folds>
      <p>
        Een bezoek is één keer binnenkomen op de website, via een link of rechtstreeks. Wie later
        terugkomt, telt opnieuw. Het zijn dus bezoeken en geen unieke bezoekers.
      </p>
      <p>
        De website telt zelf, zonder cookies, en bewaart alleen aantallen per dag. Van een bezoeker
        wordt bij de telling niets bewaard, ook geen IP-adres. Daarom telt ook mee wie cookies
        weigert, en wijken de aantallen af van Google Analytics.
      </p>
      <p>
        Bekende zoekrobots tellen niet mee. Een browser waarmee je net in dit beheer was ook niet,
        net als bezoek vanaf jullie
        <Link href="/instellingen/metingen">eigen internetadressen</Link>. Of een bezoek of aanvraag
        via een advertentie kwam, ziet de website aan het adres waarop iemand binnenkwam. Aanvragen
        uit het oude CMS hebben geen datum en staan hier daarom niet bij.
      </p>
    </UiCard>
  </section>
</template>

<style scoped>
.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: 16px;
  align-items: start;
}
</style>
