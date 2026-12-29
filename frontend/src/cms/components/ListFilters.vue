<script setup lang="ts">
import type { Option } from '../model'
import UiButton from './ui/UiButton.vue'
import UiInput from './ui/UiInput.vue'
import UiSelect from './ui/UiSelect.vue'

/** The search field and the choice above a list. */
defineProps<{ title: string; searchable: boolean; options?: Option[] }>()
const text = defineModel<string>('text', { required: true })
const chosen = defineModel<string>('chosen', { required: true })
const emit = defineEmits<{ submit: [] }>()
</script>

<template>
  <form class="filters" role="search" @submit.prevent="emit('submit')">
    <template v-if="searchable">
      <UiInput
        v-model="text"
        type="search"
        placeholder="Zoeken…"
        :aria-label="`Zoeken: ${title}`"
      />
      <UiButton type="submit">Zoeken</UiButton>
    </template>
    <UiSelect
      v-if="options"
      v-model="chosen"
      :options="options"
      :aria-label="options[0]?.label"
      @update:model-value="emit('submit')"
    />
  </form>
</template>

<style scoped>
.filters {
  display: flex;
  gap: 8px;
  max-width: 480px;
}

.filters > :deep(button) {
  flex: none;
}
</style>
