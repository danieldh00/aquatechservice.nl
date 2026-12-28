<script setup lang="ts">
import { useTemplateRef } from 'vue'
import { photoBackground } from '../site/background'
import { MENU } from '../site/company'

const menu = useTemplateRef<HTMLElement>('menu')

/** Opens or closes with the animation of the old site, which is the one of jQuery. */
async function slide(direction: 'slideDown' | 'slideUp'): Promise<void> {
  const { default: $ } = await import('jquery')
  if (menu.value) $(menu.value)[direction]()
}

defineExpose({ open: () => slide('slideDown') })
</script>

<template>
  <div
    ref="menu"
    class="mobile_menu"
    style="display: none"
    :style="photoBackground('/img/banner.jpg', 'to bottom, rgb(0, 0, 0), rgba(0, 0, 0, 0.706)')"
  >
    <div class="mobile_menu_inner">
      <div class="top">
        <img src="/img/Logo-white.png" alt="AquaTech Service" />
        <i id="close_menu" class="fa-solid fa-xmark" @click="slide('slideUp')"></i>
      </div>
      <div class="center animate__animated animate__fadeInUp">
        <a v-for="link in MENU" :key="link.path" :href="link.path">
          <p>{{ link.label }}</p>
        </a>
      </div>
    </div>
  </div>
</template>
