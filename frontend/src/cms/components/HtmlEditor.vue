<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import type { Editor } from 'tinymce'

/**
 * The editor of the old CMS (TinyMCE) with the same buttons. The model changes only when the user changes something, so
 * a text that is not touched is saved exactly as it was.
 */
const props = defineProps<{ id: string; label: string }>()
const model = defineModel<string>({ required: true })

const box = useTemplateRef<HTMLTextAreaElement>('box')
const loading = ref(true)
let editor: Editor | undefined
let gone = false
const isGone = (): boolean => gone

onMounted(async () => {
  const { default: tinymce } = await import('../tinymce')
  if (isGone() || !box.value) return
  const [created] = await tinymce.init({
    target: box.value,
    license_key: 'gpl',
    language: 'nl',
    skin: 'oxide',
    content_css: 'default',
    promotion: false,
    branding: false,
    height: 360,
    plugins: 'advlist autolink lists link image charmap preview anchor pagebreak code',
    toolbar:
      'undo redo | styles | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image | code',
    toolbar_mode: 'floating',
    iframe_aria_text: props.label,
    // Addresses stay as they were typed.
    convert_urls: false,
    init_instance_callback: (instance) => {
      // Not on "init": then the editor has only tidied the HTML.
      instance.on('change input undo redo', () => {
        model.value = instance.getContent()
      })
    },
  })
  // The user may have left the screen while the editor was loading.
  if (isGone()) created?.remove()
  editor = created
  loading.value = false
})

onBeforeUnmount(() => {
  gone = true
  editor?.remove()
})
</script>

<template>
  <div>
    <textarea :id="id" ref="box" :value="model" rows="12" :aria-label="label" :hidden="loading" />
    <p v-if="loading" class="hint">Editor laden…</p>
  </div>
</template>
