<script lang="ts">
/** A text in which the place name was; `kept` still has the name of the example. */
export interface PreviewText {
  label: string
  segments: { text: string; kind: 'new' | 'kept' | '' }[]
}
</script>

<script setup lang="ts">
import { computed } from 'vue'
import UiButton from './ui/UiButton.vue'
import UiDialog from './ui/UiDialog.vue'

/** What a copy of the example gets for one place, with every replaced name marked. */
const { texts } = defineProps<{ place: string; old: string; texts: PreviewText[] }>()
defineEmits<{ close: [] }>()

const count = (kind: string): number =>
  texts.reduce((sum, text) => sum + text.segments.filter((part) => part.kind === kind).length, 0)
const replaced = computed(() => count('new'))
const kept = computed(() => count('kept'))
</script>

<template>
  <UiDialog open wide :title="`Voorbeeld: ${place}`" @update:open="$emit('close')">
    <p>
      <mark class="new">{{ replaced }} keer aangepast</mark>
      <template v-if="kept > 0">
        en <mark class="kept">{{ kept }} keer blijft de naam {{ old }} staan</mark>, zoals in ‘uit
        Nunspeet’ en in ons adres. Klopt een plek niet? Pas hem aan in het concept.</template
      >
      <template v-else>.</template> Al het andere is gelijk aan de voorbeeldpagina.
    </p>
    <dl>
      <template v-for="(text, index) in texts" :key="index">
        <dt>{{ text.label }}</dt>
        <dd>
          <template v-for="(part, number) in text.segments" :key="number"
            ><mark v-if="part.kind" :class="part.kind">{{ part.text }}</mark
            ><template v-else>{{ part.text }}</template></template
          >
        </dd>
      </template>
    </dl>
    <template #actions>
      <UiButton variant="primary" @click="$emit('close')">Sluiten</UiButton>
    </template>
  </UiDialog>
</template>

<style scoped>
dl {
  max-height: 60vh;
  margin-block-end: 0;
  overflow-y: auto;
}

dt {
  font-weight: 600;
}

dd {
  margin: 0 0 12px;
  overflow-wrap: anywhere;
  white-space: pre-line;
}

mark {
  padding: 0 3px;
  border-radius: 3px;
  color: inherit;
}

.new {
  background: color-mix(in srgb, var(--at-green) 25%, transparent);
}

.kept {
  background: color-mix(in srgb, var(--color-warning) 30%, transparent);
}
</style>
