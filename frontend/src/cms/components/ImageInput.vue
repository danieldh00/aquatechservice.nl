<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import FileInput from '../../components/FileInput.vue'
import { smallPhoto } from '../../site/shrink-photo'

/** Picks an image, makes it fit for the site and shows it: the new one, or else the one that is there. */
defineProps<{ id: string; current: string | null; describedBy?: string; invalid?: boolean }>()
const file = defineModel<File | null>({ required: true })

const preview = ref<string | null>(null)
function clear(): void {
  if (preview.value !== null) URL.revokeObjectURL(preview.value)
  preview.value = null
}
watch(file, (value) => {
  clear()
  if (value) preview.value = URL.createObjectURL(value)
})
onBeforeUnmount(clear)

async function onPick(event: Event): Promise<void> {
  const picked = (event.target as HTMLInputElement).files?.[0] ?? null
  file.value = picked
  if (picked === null) return
  const small = await smallPhoto(picked, true)
  // Meanwhile somebody can choose another one.
  if (file.value === picked) file.value = small
}
</script>

<template>
  <div class="image-input">
    <img v-if="preview ?? current" :src="preview ?? current ?? ''" alt="" />
    <!-- A new element after saving, so that the name of the file that was sent goes away. -->
    <FileInput
      :id="id"
      :key="file === null ? 'empty' : 'chosen'"
      accept="image/jpeg,image/png,image/webp,image/gif"
      :aria-describedby="describedBy"
      :aria-invalid="invalid ? 'true' : undefined"
      @change="onPick"
    />
    <span v-if="file" class="hint">{{ file.name }}</span>
  </div>
</template>

<style scoped>
.image-input {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
}

.image-input input {
  flex: 1 1 260px;
  height: 38px;
  border-color: var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
}

.image-input input::file-selector-button {
  height: 36px;
}

.image-input input[aria-invalid='true'] {
  border-color: var(--color-danger);
}

img {
  width: 120px;
  height: 90px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  object-fit: cover;
}
</style>
