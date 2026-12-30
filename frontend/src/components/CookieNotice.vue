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
    <div class="cookies_inner">
      <div class="cookies_text">
        <p>
          <strong>Helpt u ons de website te verbeteren?</strong>
          Met uw akkoord zien wij via cookies welke pagina’s goed werken en waar bezoekers
          vastlopen.
          <button type="button" class="cookies_more" :aria-expanded="more" @click="more = !more">
            {{ more ? 'Minder info' : 'Meer info' }}
          </button>
        </p>
        <template v-if="more">
          <p v-for="service in services" :key="service.meta">
            Met {{ service.name }} {{ service.purpose }}.
          </p>
          <p>
            Dat doen wij alleen als u het goed vindt.
            <a v-if="privacy" :href="privacy.path">{{ privacy.label }}</a>
          </p>
        </template>
        <p v-if="choice">Uw keuze is nu: {{ choice.agreed ? 'accepteren' : 'weigeren' }}.</p>
      </div>
      <div class="cookies_buttons">
        <button type="button" class="button" @click="answer(false)">Weigeren</button>
        <button type="button" class="button" @click="answer(true)">Accepteren</button>
      </div>
    </div>
  </section>
</template>

<style scoped>
/* The last block of the page, which stays in view while scrolling: at the end nothing is left under it. */
.cookies {
  position: sticky;
  z-index: 1000;
  bottom: 0;
  max-height: 60vh;
  overflow-y: auto;
  padding: 18px 20px calc(18px + env(safe-area-inset-bottom));
  border-top: 4px solid var(--color3);
  background-color: #fff;
  box-shadow: 0 -2px 16px rgb(0 0 0 / 25%);
  color: var(--color1);
  font-size: 16px;
  line-height: 1.5;
}

.cookies_inner {
  display: flex;
  gap: 16px 40px;
  align-items: center;
  justify-content: space-between;
  max-width: 1200px;
  margin: 0 auto;
}

.cookies_text {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.cookies_text a {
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
  flex-shrink: 0;
  gap: 12px;
}

.cookies_buttons .button {
  flex: 1;
  min-width: 140px;
  padding: 12px 20px;
  border: 0;
  font-family: inherit;
  font-size: 16px;
  cursor: pointer;
}

@media (max-width: 800px) {
  .cookies {
    padding: 14px 16px calc(14px + env(safe-area-inset-bottom));
    font-size: 15px;
  }

  .cookies_inner {
    flex-direction: column;
    align-items: stretch;
  }

  .cookies_buttons .button {
    min-width: 0;
  }
}
</style>

<style>
/* A field that gets the focus does not end up behind the bar. */
html:has(.cookies) {
  scroll-padding-bottom: 200px;
}
</style>
