<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { ref } from 'vue'
import type { ContactInfo } from '../model'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'

/** The photo of a sent contact form, and whether the mail about it went out. */
const { resendPath } = defineProps<ContactInfo>()
const busy = ref(false)

function resend(): void {
  router.post(
    resendPath,
    {},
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
</script>

<template>
  <UiCard :title="`Mail: ${status.toLowerCase()}`">
    <template #actions>
      <UiButton :busy="busy" @click="resend">Opnieuw mailen</UiButton>
    </template>
    <p>Herkomst: {{ origin ?? 'niet bekend' }}</p>
    <p v-if="error">{{ error }}</p>
    <p v-if="hub">{{ hub }}</p>
    <a v-if="photo" :href="photo" target="_blank" rel="noopener"
      ><img :src="photo" alt="Foto van de bezoeker"
    /></a>
    <p v-else class="hint">Zonder foto.</p>
  </UiCard>
</template>

<style scoped>
img {
  display: block;
  max-width: 100%;
  max-height: 360px;
  border-radius: var(--radius-sm);
}
</style>
