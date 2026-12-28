<script setup lang="ts">
/** A direct way to get in touch, with an icon. */
defineProps<{ to: string; icon: string; label: string; value: string }>()
</script>

<template>
  <a :href="to" class="contact_blocks_inner_item">
    <i :class="icon"></i>
    <div>
      {{ label }}<br />
      {{ value }}
    </div>
  </a>
</template>
