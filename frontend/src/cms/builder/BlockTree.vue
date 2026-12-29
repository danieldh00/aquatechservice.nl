<script setup lang="ts">
import { kindOf, blockName, type EditorBlock } from './editor-blocks'
import EditorIcon from './EditorIcon.vue'

/** The blocks of the page as a list ("Opbouw"): choose one, or change the order. On a phone this replaces dragging. */
defineProps<{ blocks: EditorBlock[]; selected: number | null }>()
const emit = defineEmits<{ choose: [uid: number]; move: [uid: number, place: number] }>()
</script>

<template>
  <div class="live-pane">
    <h2>Opbouw</h2>
    <p v-if="!blocks.length" class="live-note">Deze pagina heeft nog geen blokken.</p>
    <ol class="live-tree">
      <li v-for="(block, index) in blocks" :key="block.uid" :class="{ on: block.uid === selected }">
        <button
          type="button"
          class="live-pick"
          :aria-current="block.uid === selected ? 'true' : undefined"
          @click="emit('choose', block.uid)"
        >
          <EditorIcon :name="kindOf(block.type).icon" /><span>{{ blockName(block) }}</span>
        </button>
        <button
          type="button"
          class="live-mini"
          :disabled="index === 0"
          :aria-label="`${blockName(block)} omhoog`"
          @click="emit('move', block.uid, index - 1)"
        >
          <EditorIcon name="up" />
        </button>
        <button
          type="button"
          class="live-mini"
          :disabled="index === blocks.length - 1"
          :aria-label="`${blockName(block)} omlaag`"
          @click="emit('move', block.uid, index + 2)"
        >
          <EditorIcon name="down" />
        </button>
      </li>
    </ol>
  </div>
</template>
