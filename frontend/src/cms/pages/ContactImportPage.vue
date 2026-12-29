<script setup lang="ts">
import { computed, ref, shallowRef } from 'vue'
import { Head, Link, useHttp } from '@inertiajs/vue3'
import type { Row } from '../model'
import type { OldRequest } from '../contact-import'
import { readOldRequests } from '../contact-import'
import { useUnsavedGuard } from '../unsaved'
import FileInput from '../../components/FileInput.vue'
import DataTable from '../components/DataTable.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** Takes over the sent forms of the old CMS from a file: first shows what is in it, then sends them one by one. */
const props = defineProps<{ path: string; indexPath: string; known: number[]; deleted: number[] }>()

const COLUMNS = [
  { key: 'id', label: 'Nummer' },
  { key: 'date', label: 'Datum' },
  { key: 'name', label: 'Naam' },
  { key: 'email', label: 'E-mailadres' },
  { key: 'photo', label: 'Foto' },
  { key: 'state', label: 'Status' },
]

const items = shallowRef<OldRequest[]>([])
const present = ref(new Set(props.known))
const deleted = new Set(props.deleted)
const refused = ref(new Map<number, string>())
const error = ref('')
const busy = ref(false)
const added = ref(0)
const send = useHttp<Partial<OldRequest>, { added: boolean } | undefined>({})

const waiting = computed(() =>
  items.value.filter((item) => !present.value.has(item.old_id) && !deleted.has(item.old_id)),
)
const gone = computed(() => items.value.filter((item) => deleted.has(item.old_id)).length)
const photos = computed(() => items.value.filter((item) => item.photo !== null).length)
const rows = computed<Row[]>(() =>
  items.value.map((item) => ({
    id: item.old_id,
    cells: {
      id: item.old_id,
      date: item.sent_at === '' ? 'Onbekend' : new Date(item.sent_at).toLocaleDateString('nl-NL'),
      name: `${item.first_name} ${item.last_name}`,
      email: item.email,
      photo: item.photo ? 'Ja' : '',
      state: present.value.has(item.old_id)
        ? 'Staat in het beheer'
        : deleted.has(item.old_id)
          ? 'Eerder verwijderd'
          : (refused.value.get(item.old_id) ?? 'Nog niet geïmporteerd'),
    },
    editPath: null,
    destroyPath: null,
  })),
)
useUnsavedGuard(() => busy.value)

async function pick(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0]
  items.value = []
  refused.value.clear()
  error.value = ''
  added.value = 0
  if (!file) return
  try {
    items.value = readOldRequests(await file.text())
  } catch (reason) {
    error.value = reason instanceof Error ? reason.message : 'Het bestand is niet te lezen.'
  }
}

async function run(): Promise<void> {
  busy.value = true
  error.value = ''
  added.value = 0
  refused.value.clear()
  for (const item of waiting.value) {
    try {
      const answer = await send.transform(() => item).post(props.path)
      if (answer === undefined) {
        refused.value.set(item.old_id, Object.values(send.errors).join(' '))
        continue
      }
      present.value.add(item.old_id)
      if (answer.added) added.value++
    } catch {
      error.value =
        'De verbinding is weg of je bent uitgelogd. Wat al binnen is, blijft staan. Log zo nodig opnieuw in en importeer nog eens: er komen geen dubbelen.'
      break
    }
  }
  busy.value = false
}
</script>

<template>
  <Head title="Oude inzendingen importeren" />
  <UiPageHeader title="Oude inzendingen importeren">
    <template #actions>
      <Link :href="indexPath" class="back">‹ Contactformulier</Link>
    </template>
  </UiPageHeader>

  <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
  <UiAlert v-if="refused.size > 0" tone="warning"
    >{{ refused.size }} niet geïmporteerd. De reden staat in de lijst.</UiAlert
  >
  <UiAlert v-if="!busy && added > 0" tone="success">{{ added }} geïmporteerd.</UiAlert>

  <UiCard>
    <UiField
      v-slot="field"
      label="Bestand met de inzendingen van het oude CMS"
      hint="Er gaan geen mails uit. Wat er al staat, wordt overgeslagen."
    >
      <FileInput
        :id="field.id"
        accept=".html,text/html"
        :aria-describedby="field.describedBy"
        :disabled="busy"
        @change="pick"
      />
    </UiField>
  </UiCard>

  <template v-if="items.length > 0">
    <UiCard :title="`${items.length} inzendingen gevonden, ${photos} met foto`">
      <template #actions>
        <UiButton variant="primary" :busy="busy" :disabled="waiting.length === 0" @click="run">{{
          busy ? `Nog ${waiting.length}…` : `${waiting.length} importeren`
        }}</UiButton>
      </template>
      <p>
        {{ items.length - waiting.length - gone }} staan al in het beheer.
        <template v-if="gone > 0">{{ gone }} eerder verwijderd: die komen niet terug.</template> Het
        oude CMS bewaarde geen datum; alleen bij een inzending met foto is die bekend.
      </p>
    </UiCard>
    <DataTable label="Inzendingen in het bestand" :columns="COLUMNS" :rows="rows" />
  </template>
</template>
