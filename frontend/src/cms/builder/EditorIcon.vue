<script setup lang="ts">
import { ICONS, type IconName } from './icons'

/** A line icon of the page editor; the button around it carries the name. */
defineProps<{ name: IconName }>()
</script>

<template>
  <svg
    class="edit-icon"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    :class="{ bold: name === 'grip' }"
    viewBox="0 0 24 24"
    aria-hidden="true"
  >
    <path :d="ICONS[name].join(' ')" />
  </svg>
</template>
