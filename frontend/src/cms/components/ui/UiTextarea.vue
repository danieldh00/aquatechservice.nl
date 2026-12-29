<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from 'vue'

/**
 * Multi-line text with v-model, styled like UiInput. Pair with UiField, which supplies id, describedBy and invalid.
 * With `grow` the box gets as high as its text (also when it opens with a long text), so nothing needs scrolling.
 */
const props = withDefaults(
  defineProps<{
    id?: string
    describedBy?: string
    invalid?: boolean
    disabled?: boolean
    placeholder?: string
    rows?: number
    maxlength?: number
    grow?: boolean
  }>(),
  {
    id: undefined,
    describedBy: undefined,
    invalid: false,
    disabled: false,
    placeholder: undefined,
    rows: 6,
    maxlength: undefined,
    grow: false,
  },
)

const model = defineModel<string>({ default: '' })
const box = ref<HTMLTextAreaElement | null>(null)

/** Sets the height to the content: first back to the minimum, then to what the text needs. */
function fit(): void {
  const element = box.value
  if (!props.grow || element === null) return
  element.style.height = 'auto'
  element.style.height = `${String(element.scrollHeight)}px`
}

onMounted(() => {
  void nextTick(fit)
})
watch(model, () => {
  void nextTick(fit)
})
</script>

<template>
  <textarea
    :id="id"
    ref="box"
    v-model="model"
    class="ui-textarea"
    :class="{ 'ui-textarea--grow': grow }"
    :rows="rows"
    :maxlength="maxlength"
    :aria-describedby="describedBy"
    :aria-invalid="invalid ? 'true' : undefined"
    :disabled="disabled"
    :placeholder="placeholder"
  />
</template>

<style scoped>
.ui-textarea {
  width: 100%;
  min-width: 0;
  min-height: var(--target-min);
  padding: 7px 10px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  line-height: 1.5;
  resize: vertical;
}

.ui-textarea--grow {
  overflow-y: hidden;
  resize: none;
}

.ui-textarea[aria-invalid='true'] {
  border-color: var(--color-danger);
}

.ui-textarea:disabled {
  background: var(--color-column);
  color: var(--color-text-muted);
}
</style>
