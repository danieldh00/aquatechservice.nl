<script setup lang="ts">
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import type { LayoutState } from './model'

/** Panel "Pagina": where the page is, whether visitors see it, and its versions. */
const { state } = defineProps<{ address: string; formPath: string; state: LayoutState }>()
const emit = defineEmits<{ act: [action: 'discard' | 'revert' | 'off' | 'open'] }>()

const published = computed(() =>
  state.publishedAt === null
    ? ''
    : new Date(state.publishedAt).toLocaleString('nl-NL', {
        dateStyle: 'long',
        timeStyle: 'short',
      }),
)
</script>

<template>
  <div class="live-pane">
    <h2>Pagina</h2>
    <UiAlert v-if="state.live" tone="success">
      Bezoekers zien deze pagina uit de paginabouwer. Gepubliceerd op {{ published }}.
      {{ state.hasDraft ? 'Er zijn wijzigingen die nog niet live staan.' : '' }}
    </UiAlert>
    <UiAlert v-else>
      Bezoekers zien nog de gewone pagina. Dat verandert pas als je op Publiceren drukt.
    </UiAlert>
    <p class="live-note">
      Adres: <a :href="`/${address}`" target="_blank" rel="noopener">/{{ address }}</a>
    </p>
    <UiButton @click="emit('act', 'open')">Concept bekijken als bezoeker</UiButton>

    <h3>Zoekmachines en titel</h3>
    <p class="live-note">
      De titel in de voet en op de sitemap en de teksten voor Google vul je in bij
      <Link :href="formPath">de gewone bewerker</Link>.
    </p>

    <h3>Versies</h3>
    <UiButton v-if="state.canRevert" @click="emit('act', 'revert')"
      >Vorige versie terugzetten</UiButton
    >
    <UiButton v-if="state.hasDraft" variant="danger" @click="emit('act', 'discard')"
      >Concept weggooien</UiButton
    >
    <UiButton v-if="state.live" @click="emit('act', 'off')">Terug naar de gewone pagina</UiButton>
    <p v-if="!state.canRevert && !state.hasDraft && !state.live" class="live-note">
      Er is nog niets opgeslagen.
    </p>
  </div>
</template>
