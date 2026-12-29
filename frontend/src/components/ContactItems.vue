<script setup lang="ts">
import { useEdit } from '../site/edit-context'
import type { RichText } from '../site/model'
import RichHtml from './RichHtml.vue'

/** A row of short facts with an icon: address, phone, opening hours. */
defineProps<{
  items: {
    icon: string
    title: string
    text?: RichText
    wide?: boolean
    /** Field of the text, or else of the title, in the page builder. */
    path?: string
  }[]
}>()
const edit = useEdit()
</script>

<template>
  <div class="contact_items">
    <div class="contact_items_inner">
      <div
        v-for="item in items"
        :key="item.title"
        class="contact_items_inner_item"
        v-bind="item.wide ? { style: 'width: 100%' } : {}"
      >
        <h5>
          <i :class="item.icon"></i
          ><span v-if="edit.on && !item.text" v-bind="edit.text(item.path ?? '', 'Kop')">{{
            item.title
          }}</span
          ><template v-else>{{ item.title }}</template>
        </h5>
        <RichHtml v-if="item.text" :text="item.text" :path="item.path" />
      </div>
    </div>
  </div>
</template>
