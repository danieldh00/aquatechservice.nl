<script setup lang="ts">
/** Why the form was not sent, or what is wrong with a field. */
defineProps<{ text: string }>()
</script>

<template>
  <p role="alert" style="margin: 6px 0; color: #c0392b; font-size: 14px">{{ text }}</p>
</template>
