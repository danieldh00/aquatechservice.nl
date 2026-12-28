<script setup lang="ts">
import type { Step } from '../site/model'

defineProps<{ steps: Step[] }>()
</script>

<template>
  <div class="steps">
    <div class="steps_inner">
      <div v-for="(step, index) in steps" :key="index" class="step">
        <div class="left">
          <div class="count">{{ index + 1 }}</div>
          <div class="title">{{ step.title }}</div>
        </div>
        <div class="desc">{{ step.text }}</div>
      </div>
    </div>
  </div>
</template>
