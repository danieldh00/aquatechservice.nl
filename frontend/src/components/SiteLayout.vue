<script setup lang="ts">
import { computed } from 'vue'
import { Head, usePage } from '@inertiajs/vue3'
import type { SharedProps } from '../site/model'
import CookieNotice from './CookieNotice.vue'
import SiteFooter from './SiteFooter.vue'
import SiteHeader from './SiteHeader.vue'

const page = usePage<SharedProps>()
const seo = computed(() => page.props.seo)
const path = computed(() => page.url.replace(/[?#].*$/, ''))
</script>

<template>
  <Head>
    <title>{{ seo.title }}</title>
    <meta
      v-if="seo.description"
      head-key="description"
      name="description"
      :content="seo.description"
    />
    <meta v-if="seo.keywords" head-key="keywords" name="keywords" :content="seo.keywords" />
    <meta v-if="seo.author" head-key="author" name="author" :content="seo.author" />
    <link head-key="canonical" rel="canonical" :href="seo.canonical" />
  </Head>
  <SiteHeader :path="path" />
  <slot />
  <SiteFooter :footer="page.props.footer" />
  <CookieNotice />
</template>
