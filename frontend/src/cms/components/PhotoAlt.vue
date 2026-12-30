<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { useForm, useHttp } from '@inertiajs/vue3'
import type { PhotoPage, SeoOffer } from '../model'
import UiButton from './ui/UiButton.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** The alt text of a photo in the texts of one page. */
const props = defineProps<{
  path: string
  page: PhotoPage
  savePath: string
  ai: SeoOffer
}>()
/** Whether AI is writing for any photo on the screen: one at a time. */
const writing = defineModel<boolean>('writing', { required: true })
const form = useForm({ key: props.page.key, path: props.path, alt: props.page.alt ?? '' })
/** The screen asks once, for all photos, before unsaved texts are lost. */
const emit = defineEmits<{ dirty: [dirty: boolean] }>()
watch(
  () => form.isDirty,
  (dirty) => {
    emit('dirty', dirty)
  },
)
onBeforeUnmount(() => {
  emit('dirty', false)
})

const ask = useHttp<
  { key: string; path: string; again: boolean },
  { alt?: string; error?: string }
>({ key: props.page.key, path: props.path, again: false })
/** The last proposal; '' when there is none. */
const proposal = ref('')
const failed = ref('')

async function suggest(): Promise<void> {
  failed.value = ''
  ask.again = proposal.value !== ''
  writing.value = true
  try {
    const answer = await ask.post(props.ai.path)
    if (answer.alt === undefined) failed.value = answer.error ?? ''
    else form.alt = proposal.value = answer.alt
  } catch {
    failed.value = 'Het voorstel is niet gelukt. Probeer het opnieuw.'
  } finally {
    writing.value = false
  }
}

function save(): void {
  form.post(props.savePath, {
    preserveScroll: true,
    onSuccess: () => {
      form.defaults()
    },
  })
}
</script>

<template>
  <form @submit.prevent="save">
    <UiField
      v-slot="{ id, describedBy, invalid }"
      label="Alt-tekst"
      :error="form.errors.alt ?? form.errors.path ?? form.errors.key"
    >
      <UiInput
        :id="id"
        v-model="form.alt"
        placeholder="Beschrijf kort wat je ziet"
        :described-by="describedBy"
        :invalid="invalid"
      />
    </UiField>
    <p v-if="proposal !== '' && form.alt === proposal && form.isDirty" class="hint" role="status">
      Voorstel van AI, nog niet opgeslagen. Klopt het met de foto?
    </p>
    <p v-if="failed" class="failed" role="alert">{{ failed }}</p>
    <div class="buttons">
      <UiButton
        v-if="form.isDirty"
        type="submit"
        variant="primary"
        :busy="form.processing"
        :aria-label="`Alt-tekst opslaan voor ${page.label}`"
        >Opslaan</UiButton
      >
      <UiButton
        v-if="ai.ready && (form.alt.trim() === '' || form.alt === proposal)"
        :busy="ask.processing"
        :disabled="writing"
        :aria-label="`AI-voorstel voor de alt-tekst bij ${page.label}`"
        @click="suggest"
        >{{
          ask.processing ? 'AI schrijft…' : proposal === '' ? 'AI-voorstel' : 'Ander voorstel'
        }}</UiButton
      >
    </div>
  </form>
</template>

<style scoped>
form {
  display: grid;
  gap: 6px;
  justify-items: start;
}

p {
  margin: 0;
}

.failed {
  color: var(--color-danger);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

form > :first-child {
  width: 100%;
}
</style>
