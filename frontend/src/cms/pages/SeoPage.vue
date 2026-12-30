<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import type { SeoGroup } from '../model'
import { LEVELS } from '../seo'
import SeoTip from '../components/SeoTip.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The SEO tips of the whole site, by what is wrong; Laravel puts the most important first. */
const props = defineProps<{
  groups: SeoGroup[]
  total: number
  withoutTips: number
  choicePath: string
  chosen: { id: number; label: string; shown: boolean }[]
}>()

const busy = ref(false)

/** What to do with a page that no link leads to. */
function choose(id: number, choice: 'show' | 'ignore' | 'undo'): void {
  router.post(
    props.choicePath,
    { id, choice },
    {
      preserveScroll: true,
      onStart: () => {
        busy.value = true
      },
      onFinish: () => {
        busy.value = false
      },
    },
  )
}

const subtitle = computed(
  () =>
    `${String(props.total)} pagina's gemeten, ${String(props.withoutTips)} zonder tips. Het belangrijkste staat bovenaan.`,
)
</script>

<template>
  <Head title="SEO-tips" />
  <UiPageHeader title="SEO-tips" :subtitle="subtitle" />
  <UiAlert v-if="groups.length === 0" tone="success">Alle controles zijn in orde.</UiAlert>
  <template v-else>
    <p class="hint">
      De tips komen uit de inhoud die nu op de site staat en verdwijnen zodra je die verbetert. Ze
      volgen de uitleg van Google zelf. Een plek in Google kan niemand beloven.
    </p>
    <ul class="hint levels">
      <li v-for="(level, name) in LEVELS" :key="name">
        <strong>{{ level.label }}:</strong> {{ level.hint }}
      </li>
    </ul>
    <UiCard v-for="group in groups" :key="group.check">
      <SeoTip :check="group">
        <p v-if="group.check === 'missing-alt'">
          <Link href="/project/cms/images?toon=zonder-alt"
            >Alt-teksten invullen bij Afbeeldingen</Link
          >
        </p>
        <p v-if="group.check === 'large-image'">
          <Link href="/project/cms/images?toon=zwaar">Lichter maken bij Afbeeldingen</Link>
        </p>
        <details :open="group.pages.length <= 5">
          <summary>
            {{ group.pages.length }} {{ group.pages.length === 1 ? 'pagina' : "pagina's" }}
          </summary>
          <ul class="pages">
            <li v-for="page in group.pages" :key="page.editPath">
              <Link :href="page.editPath">{{ page.label }}</Link>
              <span v-for="tip in page.tips" :key="tip.place + tip.detail" class="detail">
                <template v-if="tip.place">{{ tip.place }}: </template>{{ tip.detail }}
              </span>
              <span v-if="page.choice" class="detail choices">
                <UiButton
                  v-if="page.choice.canShow"
                  variant="primary"
                  :disabled="busy"
                  :aria-label="`Op de sitemap: ${page.label}`"
                  @click="choose(page.choice.id, 'show')"
                  >Op de sitemap</UiButton
                >
                <UiButton
                  :disabled="busy"
                  :aria-label="`Negeren: ${page.label}`"
                  @click="choose(page.choice.id, 'ignore')"
                  >Negeren</UiButton
                >
              </span>
            </li>
          </ul>
        </details>
      </SeoTip>
    </UiCard>
  </template>
  <UiCard v-if="chosen.length > 0" title="Keuzes voor de sitemap" folds>
    <ul class="pages">
      <li v-for="page in chosen" :key="page.id">
        <span>{{ page.label }}</span>
        <span class="detail choices">
          {{ page.shown ? 'Op de sitemap' : 'Genegeerd' }}
          <UiButton
            :disabled="busy"
            :aria-label="`Ongedaan maken: ${page.label}`"
            @click="choose(page.id, 'undo')"
            >Ongedaan maken</UiButton
          >
        </span>
      </li>
    </ul>
  </UiCard>
</template>

<style scoped>
.levels {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 20px;
  padding: 0;
  list-style: none;
}

summary {
  min-height: 32px;
  line-height: 32px;
  cursor: pointer;
}

.pages {
  margin: 0;
  padding: 0;
  list-style: none;
}

.pages li {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
  gap: 2px 16px;
  padding: 7px 0;
  border-top: 1px solid var(--color-border);
  font-size: 14px;
  overflow-wrap: anywhere;
}

.detail {
  grid-column: 2;
}

.choices {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

@media (max-width: 700px) {
  .pages li {
    grid-template-columns: minmax(0, 1fr);
  }

  .detail {
    grid-column: 1;
  }
}
</style>
