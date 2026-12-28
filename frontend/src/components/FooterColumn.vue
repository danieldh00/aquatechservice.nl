<script setup lang="ts">
defineProps<{ title?: string }>()
</script>

<template>
  <div class="item">
    <h5 v-if="title">{{ title }}</h5>
    <slot />
  </div>
</template>
