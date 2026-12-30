<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useCompany } from '../site/company'
import { useMeasuring } from '../site/measuring'

/** Asks whether the site may measure the visit. Refusing is as easy as agreeing. */
const { asking, choice, services, start, answer } = useMeasuring()
const company = useCompany()
/** The admin does not let anybody take this link away (CompanyForm.php). */
const privacy = computed(() => company.value.documents.find(({ label }) => /privacy/i.test(label)))

const more = ref(false)

onMounted(start)
</script>

<template>
  <section v-if="asking" class="cookies" aria-label="Cookies">
    <p>
      Mogen wij met cookies uw bezoek meten?
      <button type="button" class="cookies_more" :aria-expanded="more" @click="more = !more">
        {{ more ? 'Minder info' : 'Meer info' }}
      </button>
    </p>
    <div v-if="more" class="cookies_info">
      <p v-for="service in services" :key="service.meta">
        Met {{ service.name }} {{ service.purpose }}.
      </p>
      <p>
        Dat doen wij alleen als u het goed vindt.
        <a v-if="privacy" :href="privacy.path">{{ privacy.label }}</a>
      </p>
    </div>
    <p v-if="choice">Uw keuze is nu: {{ choice.agreed ? 'accepteren' : 'weigeren' }}.</p>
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
  bottom: 15px;
  left: 15px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 330px;
  max-width: calc(100vw - 30px);
  max-height: calc(100vh - 30px);
  overflow-y: auto;
  padding: 14px 16px;
  border-radius: 10px;
  background-color: #fff;
  box-shadow: 0 2px 16px rgb(0 0 0 / 25%);
  color: var(--color1);
  font-size: 13px;
  line-height: 1.5;
}

.cookies_info {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.cookies_info a {
  color: inherit;
}

.cookies_more {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-decoration: underline;
  cursor: pointer;
}

.cookies_buttons {
  display: flex;
  gap: 8px;
}

.cookies_buttons .button {
  flex: 1;
  padding: 7px 14px;
  border: 0;
  font-family: inherit;
  font-size: 13px;
  cursor: pointer;
}
</style>
