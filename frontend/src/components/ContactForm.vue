<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { visitOrigin } from '../site/count-visit'
import { sendForm } from '../site/send-form'
import type { FormErrors } from '../site/send-form'
import { shrinkPhoto } from '../site/shrink-photo'
import { createTurnstile, siteKey } from '../site/turnstile'
import AddressFields from './AddressFields.vue'
import FileInput from './FileInput.vue'
import FormError from './FormError.vue'
import FormField from './FormField.vue'

const errors = ref<FormErrors>({})
const sending = ref(false)
/** Only in the browser and after somebody began to fill in the form. */
const checking = ref(false)
const place = ref<HTMLElement>()
const asked = ref(false)
const turnstile = createTurnstile((visible) => {
  asked.value = visible
})
onBeforeUnmount(() => {
  turnstile.stop()
})

async function onStart(): Promise<void> {
  checking.value = true
  await nextTick()
  if (place.value) void turnstile.start(place.value, siteKey())
}

function onPhoto(event: Event): void {
  void shrinkPhoto(event.target as HTMLInputElement)
}

async function onSubmit(event: Event): Promise<void> {
  if (sending.value) return
  const form = event.target as HTMLFormElement
  sending.value = true
  await onStart()
  const result = await sendForm(form, {
    ...visitOrigin(),
    'cf-turnstile-response': await turnstile.token(),
  })
  if (result.redirect !== undefined) {
    router.visit(result.redirect)
    return
  }
  sending.value = false
  turnstile.again()
  errors.value = result.errors
  await nextTick()
  // The button lost the focus while the form was being sent.
  const wrong = form.querySelector<HTMLElement>('[aria-invalid="true"], [type="submit"]')
  wrong?.focus({ preventScroll: true })
  form.querySelector('[role="alert"]')?.scrollIntoView({ block: 'center', behavior: 'smooth' })
}
</script>

<template>
  <form
    method="POST"
    action="/contact/vraag/indienen"
    class="contact_form"
    enctype="multipart/form-data"
    data-clarity-mask="true"
    @focusin.once="onStart"
    @submit.prevent="onSubmit"
  >
    <!-- For spam programs only: people do not see it. -->
    <div id="my_name_field_wrap" style="display: none" aria-hidden="true">
      <input type="text" name="my_name" value="" tabindex="-1" autocomplete="off" />
    </div>
    <div class="contact_form_inner">
      <FormField
        name="first_name"
        label="Voornaam"
        required
        autocomplete="given-name"
        :error="errors.first_name"
      />
      <FormField
        name="last_name"
        label="Achternaam"
        required
        autocomplete="family-name"
        :error="errors.last_name"
      />
      <FormField
        name="email"
        label="E-mailadres"
        type="email"
        required
        autocomplete="email"
        :error="errors.email"
      />
      <FormField
        name="phone"
        label="Telefoon"
        type="tel"
        autocomplete="tel"
        :error="errors.phone"
      />
      <AddressFields :error="errors.address" />
      <FormField
        v-slot="{ field }"
        name="photo"
        label="Foto van tuin/project"
        :error="errors.photo"
      >
        <FileInput v-bind="field" accept="image/*" @change="onPhoto" />
      </FormField>
      <FormField
        v-slot="{ field }"
        name="message"
        label="Uw bericht"
        required
        style="width: 100%"
        :error="errors.message"
      >
        <textarea v-bind="field"></textarea>
      </FormField>

      <div class="item" style="width: 100%; margin-top: 15px">
        <FormError v-if="errors.form" :text="errors.form" />
        <div v-if="checking" ref="place"></div>
        <p v-if="asked && sending" role="status" style="margin: 6px 0; font-size: 14px">
          Vink hierboven aan dat u een mens bent. Daarna wordt uw bericht vanzelf verstuurd.
        </p>
        <button class="btn_site" type="submit" :disabled="sending || undefined">Verzenden</button>
      </div>
    </div>
  </form>
</template>
