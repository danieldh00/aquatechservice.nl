<script setup lang="ts">
import type { Link } from '../site/model'

defineProps<{ links: Link[] }>()
</script>

<template>
  <a v-for="link in links" :key="link.path" :href="link.path" class="item_click">{{
    link.label
  }}</a>
</template>
