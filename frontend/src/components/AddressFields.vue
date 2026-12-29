<script setup lang="ts">
import { ref } from 'vue'
import { findAddress } from '../site/find-address'
import type { FoundAddress } from '../site/find-address'
import FormField from './FormField.vue'

/**
 * Postcode and house number instead of the address field of the old site; the street and town follow. The server looks the
 * address up again when the form is sent, so nothing here can stop the form. The visitor can also type the address.
 */
defineProps<{ error?: string }>()

const WAIT = 400
const postcode = ref('')
const houseNumber = ref('')
const suffix = ref('')
const manual = ref(false)
const found = ref<FoundAddress>({ address: null, message: null })

let timer: ReturnType<typeof setTimeout> | undefined
/** Only the answer to the last question counts. */
let asked = 0

function onInput(): void {
  clearTimeout(timer)
  const question = ++asked
  found.value = { address: null, message: null }
  if (postcode.value.replace(/\s/g, '').length < 6 || houseNumber.value.trim() === '') return
  timer = setTimeout(() => {
    void findAddress(postcode.value, houseNumber.value, suffix.value).then((answer) => {
      if (question === asked) found.value = answer
    })
  }, WAIT)
}
</script>

<template>
  <div class="item address_fields">
    <div v-show="!manual" class="address_parts">
      <FormField name="postcode" label="Postcode">
        <input
          id="postcode"
          v-model="postcode"
          type="text"
          name="postcode"
          maxlength="7"
          autocomplete="postal-code"
          @input="onInput"
        />
      </FormField>
      <FormField name="house_number" label="Huisnr.">
        <input
          id="house_number"
          v-model="houseNumber"
          type="text"
          name="house_number"
          maxlength="10"
          autocomplete="off"
          @input="onInput"
        />
      </FormField>
      <FormField name="suffix" label="Toev.">
        <input
          id="suffix"
          v-model="suffix"
          type="text"
          name="suffix"
          maxlength="10"
          autocomplete="off"
          @input="onInput"
        />
      </FormField>
    </div>
    <FormField v-if="manual" name="address" label="Adres" :error="error">
      <input
        id="address"
        type="text"
        name="address"
        maxlength="255"
        placeholder="Straat, huisnummer, postcode en plaats"
      />
    </FormField>
    <p v-show="!manual" class="address_found" role="status">
      {{ found.address ?? found.message }}
    </p>
    <button type="button" class="address_switch" @click="manual = !manual">
      {{ manual ? 'Zoeken met postcode' : 'Adres zelf invullen' }}
    </button>
  </div>
</template>

<style>
/* The row can be higher than one field; the fields next to it stay at the top. */
.contact_form_inner {
  align-items: flex-start;
}

.address_parts {
  display: grid;
  grid-template-columns: 2fr 1.5fr 1fr;
  gap: 10px;
  width: 100%;
}

.contact_form_inner .address_fields .item {
  width: 100%;
  margin-bottom: 0;
}

.contact_form .address_fields .address_found {
  margin: 5px 0 0;
  font-size: 14px;
}

.contact_form .address_fields .address_found:empty {
  display: none;
}

.contact_form_inner .address_switch {
  margin-top: 5px;
  padding: 0;
  background: none;
  color: inherit;
  font: inherit;
  font-size: 13px;
  text-decoration: underline;
}
</style>
