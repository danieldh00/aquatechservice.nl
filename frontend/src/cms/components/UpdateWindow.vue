<script setup lang="ts">
import { computed, ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiSelect from './ui/UiSelect.vue'
import { ALWAYS, HOURS } from '../updates'

/** When the site may install a new version by itself: always, or between two hours. */
const props = defineProps<{ path: string; window: string }>()

const CHOICES = [
  { value: 'window', label: 'Alleen tussen twee tijden' },
  { value: ALWAYS, label: 'Dag en nacht, elk kwartier' },
]

const [savedFrom = '', savedUntil = ''] =
  props.window === ALWAYS ? ['02', '05'] : props.window.split('-')
const choice = ref(props.window === ALWAYS ? ALWAYS : 'window')
const from = ref(savedFrom)
const until = ref(savedUntil)
const chosen = computed(() => (choice.value === ALWAYS ? ALWAYS : `${from.value}-${until.value}`))
const form = useForm({ window: props.window })

function save(): void {
  form.window = chosen.value
  form.post(`${props.path}/venster`, { preserveScroll: true, preserveState: true })
}
</script>

<template>
  <UiCard title="Automatisch bijwerken">
    <form class="window" @submit.prevent="save">
      <UiField v-slot="{ id }" label="Wanneer" class="window__choice">
        <UiSelect :id="id" v-model="choice" :options="CHOICES" />
      </UiField>
      <template v-if="choice !== ALWAYS">
        <UiField v-slot="{ id }" label="Van">
          <UiSelect :id="id" v-model="from" :options="HOURS" />
        </UiField>
        <UiField v-slot="{ id, describedBy, invalid }" label="Tot" :error="form.errors.window">
          <UiSelect
            :id="id"
            v-model="until"
            :options="HOURS"
            :described-by="describedBy"
            :invalid="invalid"
          />
        </UiField>
      </template>
      <UiButton type="submit" :disabled="chosen === window" :busy="form.processing"
        >Opslaan</UiButton
      >
    </form>
    <p class="hint">
      Nederlandse tijd. Een update begint binnen deze tijden. Met Nu bijwerken kan het altijd.
    </p>
  </UiCard>
</template>

<style scoped>
.window {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: flex-end;
}

.window__choice {
  flex: 0 1 260px;
}

.hint {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}
</style>
