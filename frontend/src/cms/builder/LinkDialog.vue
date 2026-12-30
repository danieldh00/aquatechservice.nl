<script setup lang="ts">
import { inject, ref, useId } from 'vue'
import UiButton from '../components/ui/UiButton.vue'
import UiDialog from '../components/ui/UiDialog.vue'
import { isLink } from './editor-blocks'
import { EDITOR_KEY } from './editor-key'

/** Asks the address of a link in a text. */
const props = defineProps<{ start: string }>()
const emit = defineEmits<{ choose: [link: string]; close: [] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('LinkDialog stands outside the page builder')
const { linkChoices } = editor

const id = useId()
const link = ref(props.start)
const wrong = ref(false)

function done(): void {
  const address = link.value.trim()
  wrong.value = address === '' || !isLink(address)
  if (!wrong.value) emit('choose', address)
}
</script>

<template>
  <UiDialog open title="Link toevoegen" @update:open="emit('close')">
    <form class="sc-field" @submit.prevent="done">
      <label :for="id">Kies een pagina of plak een adres</label>
      <input :id="id" v-model="link" :list="`${id}-list`" autocomplete="off" autofocus />
      <datalist :id="`${id}-list`">
        <option v-for="choice in linkChoices" :key="choice.path" :value="choice.path">
          {{ choice.label }}
        </option>
      </datalist>
      <span v-if="wrong" class="field-error" role="alert"
        >Gebruik een adres dat begint met /, https://, mailto: of tel:</span
      >
    </form>
    <template #actions>
      <UiButton @click="emit('close')">Annuleren</UiButton>
      <UiButton variant="primary" @click="done">Link toevoegen</UiButton>
    </template>
  </UiDialog>
</template>
