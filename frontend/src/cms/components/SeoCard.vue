<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import type { SeoFinding, SeoOffer } from '../model'
import { byCheck } from '../seo'
import SeoSuggest from './SeoSuggest.vue'
import SeoTip from './SeoTip.vue'
import UiCard from './ui/UiCard.vue'

/** The SEO tips for the item of a form. They are about what is saved, so they follow after every save. */
const { tips } = defineProps<{ tips: SeoFinding[]; ai: SeoOffer | null }>()
const emit = defineEmits<{ fill: [field: string, text: string] }>()
const groups = computed(() => byCheck(tips))
</script>

<template>
  <UiCard :title="`SEO-tips (${tips.length})`" folds :start-open="tips.length > 0">
    <p v-if="tips.length === 0">Geen tips: alle controles zijn in orde.</p>
    <p v-else class="hint">Gemeten in wat is opgeslagen. Na opslaan wordt opnieuw gemeten.</p>
    <SeoTip v-for="group in groups" :key="group[0].check" :check="group[0]">
      <ul>
        <li v-for="tip in group" :key="tip.place + tip.detail">
          <strong v-if="tip.place">{{ tip.place }}: </strong>{{ tip.detail }}
        </li>
      </ul>
      <p v-if="group[0].check === 'missing-alt'">
        <Link href="/project/cms/images?toon=zonder-alt"
          >Alt-teksten invullen bij Afbeeldingen</Link
        >
      </p>
      <p v-if="group[0].check === 'large-image'">
        <Link href="/project/cms/images?toon=zwaar">Lichter maken bij Afbeeldingen</Link>
      </p>
    </SeoTip>
    <SeoSuggest v-if="ai" :offer="ai" @fill="(field, text) => emit('fill', field, text)"
      >Stuurt de opgeslagen tekst van deze pagina, en de foto's zonder alt-tekst, naar
      Anthropic.</SeoSuggest
    >
  </UiCard>
</template>

<style scoped>
p {
  margin: 0;
}

ul {
  margin: 0;
  padding-left: 18px;
}

li {
  overflow-wrap: anywhere;
}
</style>
