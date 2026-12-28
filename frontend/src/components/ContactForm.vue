<script setup lang="ts">
import { shrinkPhoto } from '../site/shrink-photo'
import FormField from './FormField.vue'

// Only the markup and the photo step of the old form. Sending, validation, messages and the spam check follow once the
// old backend is known; until then the address below does not exist here.
function onPhoto(event: Event): void {
  shrinkPhoto(event.target as HTMLInputElement)
}
</script>

<template>
  <form
    method="POST"
    action="/contact/vraag/indienen"
    class="contact_form"
    enctype="multipart/form-data"
  >
    <div class="contact_form_inner">
      <FormField name="first_name" label="Voornaam" required />
      <FormField name="last_name" label="Achternaam" required />
      <FormField name="email" label="E-mailadres" type="email" required />
      <FormField name="phone" label="Telefoon" />
      <FormField name="address" label="Adres" />
      <FormField name="photo" label="Foto van tuin/project">
        <input type="file" name="photo" accept="image/*" @change="onPhoto" />
      </FormField>
      <FormField name="message" label="Uw bericht" style="width: 100%">
        <textarea name="message" required></textarea>
      </FormField>

      <div class="item" style="width: 100%; margin-top: 15px">
        <button class="btn_site" type="submit">Verzenden</button>
      </div>
    </div>
  </form>
</template>
