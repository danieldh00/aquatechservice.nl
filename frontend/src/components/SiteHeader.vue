<script setup lang="ts">
import { useTemplateRef } from 'vue'
import { MENU, useCompany } from '../site/company'
import MobileMenu from './MobileMenu.vue'

const { path } = defineProps<{
  /** The path of the current page. */
  path: string
}>()

const company = useCompany()
const mobileMenu = useTemplateRef('mobileMenu')

/** Whether the page belongs to this menu item. Project pages belong to Projecten; location pages to no item. */
function isActive(item: string): boolean {
  if (item === '/projecten' && path.startsWith('/project/')) return true
  return path === item || (item !== '/' && path.startsWith(`${item}/`))
}
</script>

<template>
  <div class="topbar animate__animated animate__fadeInDown">
    <div class="topbar_inner">
      <a :href="`tel:${company.tel}`" class="item">
        <i class="fa-solid fa-phone-volume"></i>
        <p>Direct een afspraak maken?</p>
      </a>
    </div>
  </div>

  <div class="navbar">
    <div class="navbar_inner">
      <a href="/" class="left animate__animated animate__fadeInDown">
        <img src="/img/logo.png" alt="AquaTech Service" />
      </a>
      <div class="right first animate__animated animate__fadeInDown">
        <a
          v-for="link in MENU"
          :id="link.path === '/diensten' ? 'open_dropdown' : undefined"
          :key="link.path"
          :href="link.path"
          :class="{
            active_item: isActive(link.path),
            quotation_button: link.path === '/offerte-aanvragen',
          }"
          >{{ link.label }}</a
        >
      </div>
      <div class="right second">
        <i id="open_menu" class="fa-solid fa-bars" @click="mobileMenu?.open()"></i>
      </div>
    </div>
  </div>

  <MobileMenu ref="mobileMenu" />
</template>
