<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { currentSetting, SETTINGS_MENU } from '../menu'

/**
 * The menu column left of the screens under Instellingen, as in Beheer of the Aquatech Hub. On a narrow screen it folds
 * into one button with the open screen. The groups do not fold and there is no search field: the list is short.
 */
const page = usePage()
const open = ref(false)
const current = computed(() => currentSetting(page.url))
const currentLabel = computed(() => {
  for (const group of SETTINGS_MENU) {
    const item = group.items.find(({ path }) => path === current.value)
    if (item) return `${group.title}: ${item.label}`
  }
  return 'Instellingen'
})
watch(
  () => page.url,
  () => {
    open.value = false
  },
)
</script>

<template>
  <nav class="settings-menu" aria-label="Instellingen">
    <button
      type="button"
      class="toggle"
      aria-controls="settings-menu-list"
      :aria-expanded="open"
      @click="open = !open"
    >
      <span>{{ currentLabel }}</span><span aria-hidden="true">▾</span>
    </button>
    <div id="settings-menu-list" class="list" :class="{ open }">
      <div v-for="group in SETTINGS_MENU" :key="group.title">
        <p class="head">{{ group.title }}</p>
        <div class="items">
          <Link
            v-for="item in group.items"
            :key="item.path"
            :href="item.path"
            class="item"
            :aria-current="item.path === current ? 'page' : undefined"
            >{{ item.label }}</Link
          >
        </div>
      </div>
    </div>
  </nav>
</template>

<style scoped>
.settings-menu {
  position: sticky;
  top: calc(var(--topbar-height) + 12px);
}

.toggle {
  display: none;
}

.list {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.head {
  margin: 0;
  padding: 5px 10px;
  font-size: 13px;
  font-weight: 700;
}

.items {
  display: flex;
  flex-direction: column;
  margin: 0 0 6px 14px;
  border-left: 1px solid var(--color-border);
}

.item {
  display: flex;
  align-items: center;
  min-height: 32px;
  margin-left: 4px;
  padding: 4px 10px;
  border-left: 3px solid transparent;
  color: var(--color-text);
  font-size: 13px;
  text-decoration: none;
}

.item:hover {
  background: var(--color-popup-hover);
}

.item[aria-current='page'] {
  border-left-color: var(--at-green);
  background: var(--at-green-soft);
  font-weight: 600;
}

@media (max-width: 1100px) {
  .settings-menu {
    position: static;
  }

  .toggle {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    min-height: 44px;
    padding: 8px 12px;
    border: 1px solid var(--color-border-strong);
    border-radius: 6px;
    background: var(--color-surface);
    color: var(--color-text);
    font: inherit;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
  }

  .list {
    display: none;
    margin-top: 8px;
  }

  .list.open {
    display: flex;
  }

  .item {
    min-height: 44px;
  }
}
</style>
