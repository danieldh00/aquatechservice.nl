<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue'
import { findAddress } from '../site/find-address'
import type { FoundAddress } from '../site/find-address'
import FormField from './FormField.vue'

/**
 * Postcode and house number instead of the address field of the old site; the street and town follow. The server looks the
 * address up again when the form is sent, so nothing here can stop the form. The visitor can also type the address.
 */
defineProps<{ error?: string }>()

const WAIT = 400
const parts = useTemplateRef('parts')
const manual = ref(false)
const found = ref<FoundAddress>({ address: null, message: null })

let timer: ReturnType<typeof setTimeout> | undefined
/** Only the answer to the last question counts. */
let asked = 0

/** From the page, not a v-model: that does not know what was typed before Vue took over the page. */
const typed = (name: string): string =>
  parts.value?.querySelector<HTMLInputElement>(`[name="${name}"]`)?.value ?? ''

function onInput(): void {
  clearTimeout(timer)
  const question = ++asked
  found.value = { address: null, message: null }
  const [postcode, houseNumber, suffix] = [
    typed('postcode'),
    typed('house_number'),
    typed('suffix'),
  ]
  if (postcode.replace(/\s/g, '').length < 6 || houseNumber.trim() === '') return
  timer = setTimeout(() => {
    void findAddress(postcode, houseNumber, suffix).then((answer) => {
      if (question === asked) found.value = answer
    })
  }, WAIT)
}
onMounted(onInput)
</script>

<template>
  <div class="item address_fields">
    <div v-show="!manual" ref="parts" class="address_parts" @input="onInput">
      <FormField name="postcode" label="Postcode">
        <input id="postcode" type="text" name="postcode" maxlength="7" autocomplete="postal-code" />
      </FormField>
      <FormField name="house_number" label="Huisnr.">
        <input
          id="house_number"
          type="text"
          name="house_number"
          maxlength="10"
          autocomplete="off"
        />
      </FormField>
      <FormField name="suffix" label="Toev.">
        <input id="suffix" type="text" name="suffix" maxlength="10" autocomplete="off" />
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
