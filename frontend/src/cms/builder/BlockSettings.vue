<script setup lang="ts">
import CheckField from './CheckField.vue'
import BlockFields from './BlockFields.vue'
import { kindOf, type EditorBlock, type EditorLook } from './editor-blocks'
import EditorIcon from './EditorIcon.vue'

/** Panel "Instellingen": the fields of the selected block and its look (background, space, where it shows). */
defineProps<{ block: EditorBlock | undefined; open?: string }>()
const emit = defineEmits<{
  change: [path: string, value: unknown]
  look: [look: Partial<EditorLook>]
}>()

const BACKGROUNDS: [EditorLook['bg'], string][] = [
  ['', 'Geen'],
  ['wit', 'Wit'],
  ['grijs', 'Grijs'],
  ['groen', 'Groen'],
  ['blauw', 'Blauw'],
]
const SPACES: [EditorLook['space'], string][] = [
  ['klein', 'Klein'],
  ['', 'Normaal'],
  ['ruim', 'Ruim'],
]

/** Says where a hidden block still shows: the page shows only one screen at a time. */
function hiddenNote({ pc, phone }: EditorLook): string {
  if (!pc && !phone) return 'Bezoekers zien dit blok nergens.'
  return pc
    ? 'Bezoekers zien dit blok niet op een telefoon.'
    : 'Bezoekers zien dit blok alleen op een telefoon.'
}
</script>

<template>
  <div class="live-pane">
    <template v-if="block">
      <h2><EditorIcon :name="kindOf(block.type).icon" />{{ kindOf(block.type).label }}</h2>
      <BlockFields
        :key="block.uid"
        :fields="kindOf(block.type).fields"
        :data="block.data"
        :open="open"
        @change="(path, value) => emit('change', path, value)"
      />
      <h3>Opmaak</h3>
      <div v-if="kindOf(block.type).band" class="live-field" role="group" aria-label="Achtergrond">
        <span class="live-label">Achtergrond</span>
        <span class="live-swatches">
          <button
            v-for="[value, label] in BACKGROUNDS"
            :key="value"
            type="button"
            :aria-pressed="block.look.bg === value"
            @click="emit('look', { bg: value })"
          >
            <i :class="`tint-${value || 'geen'}`" />{{ label }}
          </button>
        </span>
      </div>
      <div
        v-if="block.type !== 'space'"
        class="live-field"
        role="group"
        aria-label="Ruimte boven en onder"
      >
        <span class="live-label">Ruimte boven en onder</span>
        <span class="live-choice">
          <button
            v-for="[value, label] in SPACES"
            :key="value"
            type="button"
            :aria-pressed="block.look.space === value"
            @click="emit('look', { space: value })"
          >
            {{ label }}
          </button>
        </span>
      </div>
      <CheckField
        label="Tonen op pc"
        :model-value="block.look.pc"
        @update:model-value="emit('look', { pc: $event })"
      />
      <CheckField
        label="Tonen op telefoon"
        :model-value="block.look.phone"
        @update:model-value="emit('look', { phone: $event })"
      />
      <p v-if="!block.look.pc || !block.look.phone" class="live-note">
        {{ hiddenNote(block.look) }}
      </p>
    </template>
    <template v-else>
      <h2>Instellingen</h2>
      <p class="live-note">Klik op een blok in de pagina.</p>
    </template>
  </div>
</template>
