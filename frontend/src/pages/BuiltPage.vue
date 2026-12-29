<script setup lang="ts">
import type { BuiltBlock } from '../site/blocks'
import PageBlocks from '../components/PageBlocks.vue'
import SiteLayout from '../components/SiteLayout.vue'

/** A page that is made in the page builder of the admin. */
defineProps<{ blocks: BuiltBlock[] }>()
</script>

<template>
  <SiteLayout>
    <PageBlocks :blocks="blocks" />
  </SiteLayout>
</template>
