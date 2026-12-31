<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import type { Editor } from 'tinymce'
import { fetchImages, uploadImage } from '../builder/api'
import ImageDialog from '../builder/ImageDialog.vue'
import { imageUrl } from '../builder/shown'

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
/** What the editor itself gave last. */
let own = model.value
const isGone = (): boolean => gone

/** Empty until somebody asks for a photo. */
const images = ref<string[]>([])
const uploadPath = ref('')
let insert: ((address: string) => void) | undefined
const choosing = ref(false)

const addressOf = (path: string): string => encodeURI(imageUrl(path))
const messageOf = (problem: unknown): string =>
  problem instanceof Error ? problem.message : 'Uploaden is mislukt.'

async function findImages(): Promise<void> {
  if (uploadPath.value !== '') return
  const found = await fetchImages()
  images.value = found.images
  uploadPath.value = found.uploadPath
}

/** A photo that is pasted or dropped in the text becomes a file of the site at once. */
async function keepPasted(photo: Blob, name: string): Promise<string> {
  await findImages()
  const path = await uploadImage(
    uploadPath.value,
    new File([photo], name.replace(/^mceclip\d+/, 'foto'), { type: photo.type }),
  )
  images.value = [path, ...images.value]
  return addressOf(path)
}

/** The button next to the address in the window of TinyMCE. */
function choose(use: (address: string) => void): void {
  findImages().then(
    () => {
      insert = use
      choosing.value = true
    },
    (problem: unknown) => {
      editor?.notificationManager.open({ text: messageOf(problem), type: 'error', timeout: 8000 })
    },
  )
}

function tell(text: string): void {
  own = text
  model.value = text
}

// The form can put text in too, such as a proposal of AI. While the editor is loading it reads that from the textarea.
watch(model, (text) => {
  if (text === own) return
  own = text
  editor?.setContent(text)
  editor?.undoManager.add()
})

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
    // A photo inside the text itself is loaded again with every visit, so a pasted one is uploaded.
    paste_data_images: true,
    images_file_types: 'jpeg,jpg,png,webp,gif',
    images_upload_handler: async (blob) => {
      try {
        return await keepPasted(blob.blob(), blob.filename())
      } catch (problem) {
        // Without the photo the text can still be saved.
        // eslint-disable-next-line @typescript-eslint/only-throw-error
        throw { message: messageOf(problem), remove: true }
      }
    },
    file_picker_types: 'image',
    file_picker_callback: (use) => {
      choose(use)
    },
    init_instance_callback: (instance) => {
      editor = instance
      // Not on "init": then the editor has only tidied the HTML.
      instance.on('change input undo redo', () => {
        const text = instance.getContent()
        tell(text)
        // The address of the file comes after the upload.
        if (!/<img[^>]+src="(?:data|blob):/i.test(text)) return
        void instance.uploadImages().then(() => {
          if (!isGone()) tell(instance.getContent())
        })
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
    <ImageDialog
      v-if="choosing"
      v-model:images="images"
      title="Foto in de tekst"
      :upload-path="uploadPath"
      @choose="insert?.(addressOf($event))"
      @close="choosing = false"
    />
  </div>
</template>
