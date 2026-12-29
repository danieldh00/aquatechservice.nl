<script setup lang="ts">
import { computed, onMounted } from 'vue'
import type { BuiltBlock } from '../site/blocks'
import { useEdit } from '../site/edit-context'
import type { Link } from '../site/model'
import ActionButton from './ActionButton.vue'
import BetweenBlock from './BetweenBlock.vue'
import BlockImage from './BlockImage.vue'
import ContactBanner from './ContactBanner.vue'
import ContactDetails from './ContactDetails.vue'
import HeroBanner from './HeroBanner.vue'
import ImageBlocks from './ImageBlocks.vue'
import IntroBlock from './IntroBlock.vue'
import LocationList from './LocationList.vue'
import PageBanner from './PageBanner.vue'
import PhotoText from './PhotoText.vue'
import ProjectSlider from './ProjectSlider.vue'
import ReviewSlider from './ReviewSlider.vue'
import RichHtml from './RichHtml.vue'
import SectionTitle from './SectionTitle.vue'
import ServiceTiles from './ServiceTiles.vue'
import UspCrumbs from './UspCrumbs.vue'
import WorkSteps from './WorkSteps.vue'

/** One block of a built page: the components of the ordinary pages, and below those the blocks that only exist here. */
const { block } = defineProps<{ block: BuiltBlock }>()
const edit = useEdit()

/** No button without a text and an address; in the page builder it stays, to type in. */
const button = computed<Link | null>(() => {
  if (!('button' in block)) return null
  const label = block.button
  return (label !== '' && block.link !== '') || (edit.on && label !== '')
    ? { path: block.link, label }
    : null
})

onMounted(() => {
  // The library listens to every link with data-lightbox by itself.
  if (block.type === 'gallery' && !edit.inFrame) void import('lightbox2')
})
</script>

<template>
  <HeroBanner
    v-if="block.type === 'hero'"
    :hero="{
      title: block.title,
      text: block.html,
      image: block.image,
      slides: block.items.map((item) => item.image),
    }"
    :button="button"
  />
  <PageBanner v-else-if="block.type === 'banner'" :banner="block" />
  <IntroBlock v-else-if="block.type === 'intro'" :intro="{ title: block.title, text: block.html }">
    <template v-if="block.image">
      <br />
      <img :src="block.image" :alt="block.alt" v-bind="edit.picture('image')" />
    </template>
    <template v-if="button">
      <br />
      <ActionButton
        :to="button.path"
        animation="animate__fadeIn"
        v-bind="edit.text('button', 'Knop')"
        >{{ button.label }}</ActionButton
      >
    </template>
  </IntroBlock>
  <PhotoText
    v-else-if="block.type === 'photo-text'"
    :subtitle="block.subtitle"
    :title="block.title"
    :text="block.html"
    :image="block.image"
    :alt="block.alt"
    :button="button"
  />
  <BetweenBlock
    v-else-if="block.type === 'between'"
    :between="{ title: block.title, text: block.html, image: block.image }"
    :button="button"
  />
  <SectionTitle v-else-if="block.type === 'heading'">
    <h1 v-bind="edit.rich('title')" v-html="block.title"></h1>
    <RichHtml :text="block.html" />
  </SectionTitle>
  <ImageBlocks
    v-else-if="block.type === 'photo-blocks'"
    :blocks="block.items.map((item) => ({ image: item.image, alt: item.alt, text: item.html }))"
    alt=""
  />
  <ServiceTiles
    v-else-if="block.type === 'services' || block.type === 'projects'"
    :tiles="block.list"
  />
  <ProjectSlider
    v-else-if="block.type === 'project-slider'"
    :projects="block.list"
    :title="block.title"
  />
  <ReviewSlider v-else-if="block.type === 'reviews'" :reviews="block.list" :title="block.title" />
  <UspCrumbs v-else-if="block.type === 'usps'" />
  <WorkSteps v-else-if="block.type === 'steps'" :steps="block.list" />
  <ContactBanner
    v-else-if="block.type === 'contact-form'"
    :subtitle="block.subtitle"
    :title="block.title"
    :image="block.image || undefined"
  />
  <ContactDetails
    v-else-if="block.type === 'contact'"
    :intro="{ title: block.title, text: block.html }"
    :details="{ address: block.address, contact: block.contact, openingHours: block.hours }"
    :form-title="block.formTitle"
  />
  <LocationList v-else-if="block.type === 'locations'" :locations="block.list" />

  <div v-else-if="block.type === 'text'" class="pb_part pb_text">
    <RichHtml :text="block.html" />
  </div>
  <div v-else-if="block.type === 'image'" class="pb_part">
    <figure class="pb_figure">
      <component :is="block.link ? 'a' : 'div'" :href="block.link || undefined">
        <BlockImage :src="block.image" :alt="block.alt" path="image" />
      </component>
      <figcaption
        v-if="block.caption"
        v-bind="edit.text('caption', 'Bijschrift')"
        v-text="block.caption"
      ></figcaption>
    </figure>
  </div>
  <div
    v-else-if="block.type === 'split'"
    class="pb_part pb_split"
    :class="{ pb_left: block.side === 'links' }"
  >
    <div class="pb_text">
      <h2
        v-if="block.title || edit.on"
        v-bind="edit.text('title', 'Kop')"
        v-text="block.title"
      ></h2>
      <RichHtml :text="block.html" />
      <p v-if="button" class="pb_action">
        <ActionButton :to="button.path" v-bind="edit.text('button', 'Knop')">{{
          button.label
        }}</ActionButton>
      </p>
    </div>
    <BlockImage :src="block.image" :alt="block.alt" path="image" />
  </div>
  <div v-else-if="block.type === 'columns'" class="pb_part pb_columns">
    <div v-for="(item, index) in block.items" :key="index" class="pb_text">
      <h3
        v-if="item.title || edit.on"
        v-bind="edit.text(`items.${index}.title`, 'Kop')"
        v-text="item.title"
      ></h3>
      <p
        v-if="item.text || edit.on"
        class="pb_lines"
        v-bind="edit.text(`items.${index}.text`, 'Tekst')"
        v-text="item.text"
      ></p>
    </div>
  </div>
  <div v-else-if="block.type === 'faq'" class="pb_part pb_text">
    <h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')" v-text="block.title"></h2>
    <details v-for="(item, index) in block.items" :key="index" class="pb_question" :open="edit.on">
      <summary>
        <span v-bind="edit.text(`items.${index}.question`, 'Vraag')" v-text="item.question"></span>
      </summary>
      <p
        class="pb_lines"
        v-bind="edit.text(`items.${index}.answer`, 'Antwoord')"
        v-text="item.answer"
      ></p>
    </details>
  </div>
  <div v-else-if="block.type === 'cta'" class="pb_cta">
    <h2 v-if="block.title || edit.on" v-bind="edit.text('title', 'Kop')" v-text="block.title"></h2>
    <p
      v-if="block.text || edit.on"
      class="pb_lines"
      v-bind="edit.text('text', 'Tekst')"
      v-text="block.text"
    ></p>
    <ActionButton v-if="button" :to="button.path" v-bind="edit.text('button', 'Knop')">{{
      button.label
    }}</ActionButton>
  </div>
  <div v-else-if="block.type === 'gallery'" class="pb_part pb_gallery">
    <component
      :is="edit.on ? 'div' : 'a'"
      v-for="(item, index) in block.items"
      :key="index"
      :href="edit.on ? undefined : item.image"
      :data-lightbox="edit.on ? undefined : 'pb-gallery'"
    >
      <BlockImage :src="item.image" :alt="item.alt" :path="`items.${index}.image`" />
    </component>
  </div>
  <div v-else-if="block.type === 'space'" class="pb_empty" :class="`pb_empty_${block.size}`"></div>
</template>

<style>
.pb_part {
  width: 100%;
  max-width: var(--width);
  margin: 0 auto;
  padding: 40px 20px;
}
.pb_text h1,
.pb_text h2,
.pb_text h3,
.pb_cta h2 {
  margin-bottom: 15px;
  color: var(--color1);
  line-height: 1.3;
}
.pb_text h1 {
  font-size: 40px;
}
.pb_text h2,
.pb_cta h2 {
  font-size: 30px;
}
.pb_text h3 {
  font-size: 22px;
}
.pb_text p,
.pb_text li,
.pb_text blockquote,
.pb_cta p {
  font-size: 16px;
  line-height: 1.6;
}
.pb_text p,
.pb_text ul,
.pb_text ol,
.pb_text blockquote {
  margin-bottom: 15px;
}
.pb_text ul,
.pb_text ol {
  padding-left: 25px;
}
.pb_text blockquote {
  padding-left: 20px;
  border-left: 4px solid var(--color3);
}
.pb_text a:not(.button) {
  color: var(--color3);
}
.pb_text img,
.pb_figure img {
  max-width: 100%;
  height: auto;
}
.pb_lines {
  white-space: pre-line;
}
.pb_figure {
  text-align: center;
}
.pb_figure img {
  border-radius: 10px;
}
.pb_figure figcaption {
  margin-top: 10px;
  font-size: 14px;
}
.pb_split {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 40px;
}
.pb_split > * {
  flex: 1 1 0;
  min-width: 0;
}
.pb_split > img {
  width: 50%;
  max-height: 500px;
  border-radius: 10px;
  object-fit: cover;
}
.pb_left {
  flex-direction: row-reverse;
}
.pb_action {
  margin-top: 25px;
}
.pb_columns {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 30px;
}
.pb_question {
  border-bottom: 1px solid #ccc;
}
.pb_question summary {
  padding: 15px 0;
  font-size: 18px;
  font-weight: 600;
  cursor: pointer;
}
.pb_cta {
  margin: 40px 0;
  padding: 50px 20px;
  background-color: var(--color1);
  color: #fff;
  text-align: center;
}
.pb_cta h2 {
  color: #fff;
}
.pb_cta p {
  max-width: 800px;
  margin: 0 auto 30px;
}
.pb_cta .button {
  display: inline-block;
}
.pb_gallery {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 20px;
}
.pb_gallery img {
  display: block;
  width: 100%;
  height: 260px;
  border-radius: 10px;
  object-fit: cover;
}
.pb_empty_klein {
  height: 25px;
}
.pb_empty_normaal {
  height: 50px;
}
.pb_empty_ruim {
  height: 100px;
}
@media only screen and (max-width: 800px) {
  .pb_part {
    padding: 25px 20px;
  }
  .pb_split {
    flex-direction: column;
    align-items: stretch;
    gap: 20px;
  }
  .pb_split > img {
    width: 100%;
  }
  .pb_text h1 {
    font-size: 30px;
  }
  .pb_text h2,
  .pb_cta h2 {
    font-size: 25px;
  }
}
</style>
