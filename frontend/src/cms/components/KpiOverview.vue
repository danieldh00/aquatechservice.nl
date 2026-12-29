<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import type { Kpis, Row } from '../model'
import { barName, kpiTiles, periodName, rate } from '../kpi'
import { count } from '../search'
import BarChart from './BarChart.vue'
import DataTable from './DataTable.vue'
import UiCard from './ui/UiCard.vue'

/** New requests and visits in one period, with where the visitors came from and what they looked at. */
const props = defineProps<{ kpis: Kpis; periods: number[] }>()

const tiles = computed(() => kpiTiles(props.kpis))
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
      name: page.path === '' ? 'Overige adressen' : page.path === '/' ? 'Homepage' : page.path,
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
      share: rate(source.visits / props.kpis.now.visits),
    }),
  ),
)
</script>

<template>
  <section class="stack" aria-label="Aanvragen en bezoeken">
    <nav class="periods" aria-label="Periode">
      <Link
        v-for="period in periods"
        :key="period"
        :href="`/dashboard?periode=${period}`"
        :only="['kpis']"
        :aria-current="period === kpis.days ? 'true' : undefined"
        preserve-scroll
        preserve-state
        replace
        >{{ periodName(period) }}</Link
      >
      <span class="hint">{{ kpis.from }} tot en met vandaag</span>
    </nav>
    <div class="tiles">
      <component
        :is="tile.path ? Link : 'div'"
        v-for="tile in tiles"
        :key="tile.label"
        :href="tile.path"
        class="tile"
      >
        <span>{{ tile.label }}</span>
        <strong>{{ tile.value }}</strong>
        <span class="hint">{{ tile.hint }}</span>
      </component>
    </div>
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
          ]"
          :rows="sources"
        />
        <p class="hint">
          Waarop ze in Google zoeken, staat bij
          <Link href="/google-cijfers">Google-cijfers</Link>.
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
        Bekende zoekrobots tellen niet mee. Een browser waarmee je net in dit beheer was ook niet.
        Aanvragen uit het oude CMS hebben geen datum en staan hier daarom niet bij.
      </p>
    </UiCard>
  </section>
</template>

<style scoped>
.periods {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
}

.periods a {
  padding: 6px 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text);
  font-size: 14px;
  text-decoration: none;
}

.periods a:hover {
  border-color: var(--at-green);
}

.periods a[aria-current] {
  border-color: var(--at-navy);
  background: var(--at-navy);
  color: var(--color-inverse-text);
}

.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
}

.tile {
  display: flex;
  flex-direction: column;
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
}

a.tile:hover {
  border-color: var(--at-green);
}

.tile strong {
  color: var(--at-navy);
  font-size: 30px;
}

.pair {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr));
  gap: 16px;
  align-items: start;
}
</style>
