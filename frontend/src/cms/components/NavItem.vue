<script setup lang="ts">
import { Link } from '@inertiajs/vue3'

/** One entry of the sidebar. `external` leaves the CMS and loads a new document. */
defineProps<{ label: string; path: string; icon: string; current?: boolean; external?: boolean }>()
</script>

<template>
  <component
    :is="external ? 'a' : Link"
    :href="path"
    class="at-nav-item"
    :title="label"
    :aria-current="current ? 'page' : undefined"
  >
    <span class="at-nav-ico"
      ><svg class="ico" viewBox="0 0 24 24" aria-hidden="true" v-html="icon"
    /></span>
    <span class="at-nav-label">{{ label }}</span>
  </component>
</template>
