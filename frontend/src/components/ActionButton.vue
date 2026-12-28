<script setup lang="ts">
/** The green button that leads to another page. */
const { animation = '' } = defineProps<{
  to: string
  /** Name of the entrance animation, for example animate__fadeIn. */
  animation?: string
}>()
</script>

<template>
  <a :href="to" class="button" :class="animation === '' ? [] : ['animate__animated', animation]"
    ><slot
  /></a>
</template>
