<script setup lang="ts">
import { computed } from 'vue'
import { Deferred, Head, Link } from '@inertiajs/vue3'
import type { SearchPage, SearchReport } from '../model'
import { chances, clickRate, count, position } from '../search'
import FiguresTable from '../components/FiguresTable.vue'
import IndexCard from '../components/IndexCard.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** What Google Search Console says about the site. The figures come in after the page: Google takes a few seconds. */
const props = defineProps<{
  connectPath: string
  indexPath: string
  /** Where the area is set. */
  areaPath: string
  connected: boolean
  /** The property at Google, "sc-domain:aquatechservice.nl" for example. */
  site: string
  /** When the index was last asked for. */
  checked: string | null
  report?: SearchReport | { error: string } | null
  pages: SearchPage[]
}>()

const report = computed(() => (props.report && 'now' in props.report ? props.report : null))
const error = computed(() => (props.report && 'error' in props.report ? props.report.error : ''))
/** Nobody saw the site in eight weeks: for this site that means that Google has not filled the property yet. */
const empty = computed(
  () => report.value?.now.impressions === 0 && report.value.before.impressions === 0,
)
const tiles = computed(() => {
  if (!report.value) return []
  const { now, before } = report.value
  return [
    { label: 'Klikken', now: count(now.clicks), before: count(before.clicks) },
    { label: 'Vertoningen', now: count(now.impressions), before: count(before.impressions) },
    {
      label: 'Klikt door',
      now: clickRate(now.clicks, now.impressions),
      before: clickRate(before.clicks, before.impressions),
    },
    {
      label: 'Gemiddelde positie',
      now: position(now.position),
      before: position(before.position),
    },
  ]
})
const promising = computed(() => chances(report.value?.queries ?? []))
</script>

<template>
  <Head title="Google-cijfers" />
  <UiPageHeader
    title="Google-cijfers"
    :subtitle="
      report
        ? `Uit Google Search Console, ${report.from} tot en met ${report.until}.`
        : 'Uit Google Search Console.'
    "
  />
  <UiAlert v-if="!connected"
    >Search Console is nog niet gekoppeld. <Link :href="connectPath">Nu koppelen</Link></UiAlert
  >
  <Deferred v-else data="report">
    <template #fallback><p role="status">Cijfers ophalen bij Google…</p></template>
    <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
    <UiAlert v-if="empty"
      >Google geeft nog geen cijfers voor {{ site }}. Bij een nieuwe koppeling duurt dat volgens
      Google een paar dagen. Je hoeft niets te doen: ze komen hier vanzelf.</UiAlert
    >
    <template v-if="report && !empty">
      <div class="area">
        <p v-if="report.area">
          Werkgebied: {{ report.area }}. Zoekopdrachten over plaatsen daarbuiten tellen niet mee.
          <Link :href="areaPath">Aanpassen</Link>
        </p>
        <p v-else>
          Alle plaatsen tellen mee, ook waar je niet werkt.
          <Link :href="areaPath">Werkgebied instellen</Link>
        </p>
        <details v-if="report.outside.length > 0">
          <summary>
            {{ count(report.outside.length) }}
            {{ report.outside.length === 1 ? 'zoekopdracht telt' : 'zoekopdrachten tellen' }} niet
            mee
          </summary>
          <ul>
            <li v-for="search in report.outside" :key="search">{{ search }}</li>
          </ul>
        </details>
      </div>
      <dl class="tiles">
        <div v-for="tile in tiles" :key="tile.label" class="tile">
          <dt>{{ tile.label }}</dt>
          <dd>{{ tile.now }}</dd>
          <dd class="hint">{{ tile.before }} in de vier weken ervoor</dd>
        </div>
      </dl>
      <UiCard v-if="promising.length > 0" title="Kansen">
        <p class="hint">
          Zoekopdrachten waarbij je vaak in beeld komt, maar te laag staat voor veel klikken
          (positie 4 tot 20). Een betere tekst op de pagina erbij kan hier het meest opleveren. De
          grenzen zijn een vuistregel van ons.
        </p>
        <FiguresTable label="Kansen" name="Zoekopdracht" :queries="promising" :pages="pages" />
      </UiCard>
      <UiCard title="Waarop ze je vinden">
        <p class="hint">
          Zoekopdrachten van maar een paar mensen laat Google weg. De optelsom is daarom lager dan
          hierboven. Verbeteren opent de pagina van die plaats, en bij een zoekopdracht zonder
          plaats een algemene pagina of dienst. Een streepje betekent dat er geen pagina bij past.
        </p>
        <FiguresTable
          label="Zoekopdrachten"
          name="Zoekopdracht"
          :queries="report.queries"
          :pages="pages"
        />
      </UiCard>
      <UiCard title="Pagina's in Google">
        <FiguresTable label="Pagina's" name="Pagina" :rows="report.pages" :pages="pages" />
      </UiCard>
    </template>
    <template v-if="report">
      <UiCard title="Sitemap">
        <p class="hint">
          De website dient de sitemap zelf in, en opnieuw als er pagina's bijkomen of verdwijnen.
        </p>
        <p v-if="report.sitemaps.length === 0">
          Nog niet ingediend. Dat gebeurt vanzelf, meestal binnen een kwartier.
        </p>
        <ul v-else class="sitemaps">
          <li v-for="sitemap in report.sitemaps" :key="sitemap.path">
            {{ sitemap.path }}:
            {{
              sitemap.pending || !sitemap.read
                ? 'nog niet verwerkt'
                : `gelezen op ${sitemap.read}, ${sitemap.errors} fouten en ${sitemap.warnings} waarschuwingen`
            }}
          </li>
        </ul>
      </UiCard>
    </template>
  </Deferred>
  <IndexCard v-if="connected" :path="indexPath" :pages="pages" :checked="checked" />
</template>

<style scoped>
.area p {
  margin: 0;
}

.area summary {
  padding: 8px 0;
  cursor: pointer;
}

.area ul {
  max-height: 240px;
  margin: 0;
  padding-left: 18px;
  overflow: auto;
  overflow-wrap: anywhere;
}

.tiles {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: 16px;
  margin: 0;
}

.tile {
  padding: 14px 16px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.tile dd {
  margin: 0;
}

.tile dd:not(.hint) {
  color: var(--at-navy);
  font-size: 26px;
  font-weight: 700;
}

.sitemaps {
  padding-left: 18px;
  overflow-wrap: anywhere;
}
</style>
