<script setup lang="ts">
import type { RichText } from '../site/model'
import RichHtml from './RichHtml.vue'

/** A row of short facts with an icon: address, phone, opening hours. */
defineProps<{ items: { icon: string; title: string; text?: RichText; wide?: boolean }[] }>()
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
        <h5><i :class="item.icon"></i>{{ item.title }}</h5>
        <RichHtml v-if="item.text" :text="item.text" />
      </div>
    </div>
  </div>
</template>
