<script setup lang="ts">
import { provide } from 'vue'
import type { BuiltBlock } from '../../site/blocks'
import { EDIT_KEY } from '../../site/edit-context'
import type { SharedProps } from '../../site/model'
import PageBlocks from '../../components/PageBlocks.vue'
import SiteFooter from '../../components/SiteFooter.vue'
import SiteHeader from '../../components/SiteHeader.vue'

/**
 * The page itself, drawn by the components of the site. While editing it gives them the marks by which the editor finds
 * the texts and pictures; for the example (`editing` off) they draw what a visitor gets.
 */
const props = defineProps<{
  blocks: BuiltBlock[]
  path: string
  footer: SharedProps['footer']
  editing: boolean
}>()

const line = { contenteditable: 'plaintext-only', spellcheck: 'false' }

provide(EDIT_KEY, {
  on: props.editing,
  text: (path, placeholder) => ({ ...line, 'data-text': path, 'data-placeholder': placeholder }),
  rich: (path) => ({
    contenteditable: 'true',
    spellcheck: 'false',
    'data-rich': path,
    'data-placeholder': 'Typ hier je tekst',
  }),
  picture: (path) => ({ 'data-picture': path }),
})
</script>

<template>
  <div class="edit-around"><SiteHeader :path="path" /></div>
  <PageBlocks :blocks="blocks" />
  <div class="edit-around"><SiteFooter :footer="footer" /></div>
</template>
