<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watchEffect } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import {
  ADMIN,
  CONTACT,
  CONTENT,
  currentItem,
  DASHBOARD,
  FIGURES,
  SETTINGS,
  SITE_ICON,
} from '../menu'
import type { CmsProps } from '../model'
import logoMark from '../styles/logo-icon.png'
import NavItem from './NavItem.vue'
import SettingsMenu from './SettingsMenu.vue'
import UiAlert from './ui/UiAlert.vue'

/** Header bar and sidebar of the CMS, built like those of the Aquatech project; the classes are in styles/shell.css. */
const LOGO = '/img/Logo-white.png'
const COMPACT_KEY = 'cms_nav_compact'

const groups = [
  { title: 'Inhoud van de site', items: CONTENT },
  { title: 'Aanvragen', items: CONTACT },
  { title: 'Cijfers', items: FIGURES },
  { title: 'Beheer', items: ADMIN },
]

const page = usePage<CmsProps>()
const current = computed(() => currentItem(page.url))
const user = computed(() => page.props.user)
const sessionError = computed(() => page.props.errors.session)

const menuOpen = ref(false)
const userMenuOpen = ref(false)
const compact = ref(localStorage.getItem(COMPACT_KEY) === '1')

watchEffect(() => {
  document.body.classList.add('has-nav')
  document.body.classList.toggle('nav-compact', compact.value)
  document.body.classList.toggle('nav-open', menuOpen.value)
})

function toggleCompact(): void {
  compact.value = !compact.value
  localStorage.setItem(COMPACT_KEY, compact.value ? '1' : '0')
}

function closeMenus(): void {
  menuOpen.value = false
  userMenuOpen.value = false
}

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') closeMenus()
}

function onClick(event: MouseEvent): void {
  if (event.target instanceof Element && !event.target.closest('.user-menu'))
    userMenuOpen.value = false
}

const stopNavigate = router.on('navigate', closeMenus)
onMounted(() => {
  document.addEventListener('keydown', onKeydown)
  document.addEventListener('click', onClick)
})
onBeforeUnmount(() => {
  stopNavigate()
  document.removeEventListener('keydown', onKeydown)
  document.removeEventListener('click', onClick)
  document.body.classList.remove('has-nav', 'nav-compact', 'nav-open')
})

/** First letter of the first and the last word of the name. */
const initials = computed(() => {
  const words = (user.value?.name ?? '').split(/\s+/).filter((word) => word !== '')
  const letters = [words[0], words.length > 1 ? words.at(-1) : undefined]
  return letters
    .map((word) => word?.charAt(0) ?? '')
    .join('')
    .toUpperCase()
})
</script>

<template>
  <header class="topbar">
    <button
      class="at-nav-toggle"
      type="button"
      aria-label="Menu"
      aria-controls="cms-sidebar"
      :aria-expanded="menuOpen"
      @click="menuOpen = !menuOpen"
    >
      <svg class="ico" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M4 6h16M4 12h16M4 18h16" />
      </svg>
    </button>
    <div class="brand">
      <img class="brand-logo" :src="LOGO" alt="AquaTech Service" />
      <nav class="brand-name crumbs" aria-label="Kruimelpad">
        <ol>
          <li>{{ current?.label ?? 'Mijn profiel' }}</li>
        </ol>
      </nav>
    </div>
    <div class="topbar-right">
      <div class="account">
        <div class="user-menu">
          <button
            type="button"
            class="user-btn"
            :aria-expanded="userMenuOpen"
            :title="user?.name"
            @click="userMenuOpen = !userMenuOpen"
          >
            <span class="avatar" aria-hidden="true">{{ initials }}</span>
            <span class="user-name">{{ user?.name }}</span>
          </button>
          <div class="user-pop" :hidden="!userMenuOpen">
            <div class="user-head">
              <strong>{{ user?.name }}</strong>
              <span>{{ user?.email }}</span>
            </div>
            <Link href="/profiel">Mijn profiel</Link>
            <Link href="/logout" method="post" as="button">Uitloggen</Link>
          </div>
        </div>
      </div>
    </div>
  </header>

  <nav id="cms-sidebar" class="at-nav" aria-label="Hoofdmenu">
    <div class="at-nav-head">
      <Link class="at-nav-brand" href="/dashboard" title="Dashboard">
        <img class="at-nav-logo" :src="LOGO" alt="AquaTech Service" />
        <img class="at-nav-mark" :src="logoMark" alt="AquaTech Service" />
      </Link>
      <button
        type="button"
        class="at-nav-close"
        aria-label="Menu sluiten"
        @click="menuOpen = false"
      >
        ✕
      </button>
    </div>
    <div class="at-nav-list at-nav-top">
      <NavItem v-bind="DASHBOARD" :current="current === DASHBOARD" />
    </div>
    <div v-for="group in groups" :key="group.title" class="at-nav-list">
      <div class="at-nav-subhead">{{ group.title }}</div>
      <NavItem
        v-for="item in group.items"
        :key="item.path"
        v-bind="item"
        :current="current === item"
      />
    </div>
    <div class="at-nav-list at-nav-foot">
      <NavItem v-bind="SETTINGS" :current="current === SETTINGS" />
      <NavItem label="Site bekijken" path="/" :icon="SITE_ICON" external />
    </div>
    <button
      type="button"
      class="at-nav-collapse"
      aria-label="Zijbalk in- of uitklappen"
      @click="toggleCompact"
    >
      <span class="at-nav-ico"
        ><svg class="ico" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6" /></svg
      ></span>
      <span class="at-nav-label">Inklappen</span>
    </button>
  </nav>
  <div class="at-nav-backdrop" @click="menuOpen = false" />

  <main class="app-main">
    <UiAlert v-if="sessionError" tone="warning">{{ sessionError }}</UiAlert>
    <UiAlert v-else-if="page.props.flash" tone="success">{{ page.props.flash }}</UiAlert>
    <div v-if="current === SETTINGS" class="with-menu">
      <SettingsMenu />
      <div class="with-menu__content"><slot /></div>
    </div>
    <slot v-else />
  </main>
</template>

<style scoped>
.app-main {
  display: flex;
  flex-direction: column;
  gap: 20px;
  padding: 20px var(--space-page) 32px;
}

.app-main :deep(.ui-page-header) {
  margin-bottom: 0;
}

.with-menu {
  display: grid;
  grid-template-columns: 250px minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}

.with-menu__content {
  display: flex;
  flex-direction: column;
  gap: 20px;
  min-width: 0;
}

@media (max-width: 1100px) {
  .with-menu {
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
  }
}

/* The menu items are in one open list, so they show in the rail too. */
.at-nav-subhead {
  padding-left: 10px;
}
</style>
