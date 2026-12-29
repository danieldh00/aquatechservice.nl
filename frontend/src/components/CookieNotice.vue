<script setup lang="ts">
import { onMounted } from 'vue'
import { DOCUMENTS } from '../site/company'
import { useMeasuring } from '../site/measuring'

/** Asks whether the site may measure the visit. Refusing is as easy as agreeing. */
const { asking, choice, services, start, answer } = useMeasuring()
const privacy = DOCUMENTS.find((document) => document.label === 'Privacyverklaring')

onMounted(start)
</script>

<template>
  <section v-if="asking" class="cookies" aria-label="Cookies">
    <div class="cookies_text">
      <p>
        <strong>Mogen wij cookies plaatsen?</strong>
        <template v-for="service in services" :key="service.meta"
          >Met {{ service.name }} {{ service.purpose }}. </template
        >Dat doen wij alleen als u het goed vindt.
        <a v-if="privacy" :href="privacy.path">{{ privacy.label }}</a>
      </p>
      <p v-if="choice">Uw keuze is nu: {{ choice.agreed ? 'accepteren' : 'weigeren' }}.</p>
    </div>
    <div class="cookies_buttons">
      <button type="button" class="button" @click="answer(false)">Weigeren</button>
      <button type="button" class="button" @click="answer(true)">Accepteren</button>
    </div>
  </section>
</template>

<style scoped>
.cookies {
  position: fixed;
  z-index: 1000;
  right: 0;
  bottom: 0;
  left: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 15px 30px;
  align-items: center;
  justify-content: center;
  padding: 15px 20px;
  border-top: 3px solid var(--color3);
  background-color: #fff;
  box-shadow: 0 -2px 12px rgb(0 0 0 / 15%);
}

.cookies_text {
  flex: 1 1 400px;
  max-width: 900px;
  color: var(--color1);
  font-size: 14px;
  line-height: 1.5;
}

.cookies_text a {
  color: inherit;
}

.cookies_buttons {
  display: flex;
  gap: 10px;
}

.cookies_buttons .button {
  border: 0;
  font-family: inherit;
  font-size: 14px;
  cursor: pointer;
}

@media (max-width: 600px) {
  .cookies_text {
    flex-basis: 100%;
  }

  .cookies_buttons,
  .cookies_buttons .button {
    flex: 1;
  }
}
</style>
