<script setup lang="ts">
/**
 * The one file field, for the site and the CMS: as high as the other fields and with its button as a part of it. Still
 * the field of the browser, so the keyboard, dropping a file on it and the HTML of the old site stay as they were.
 */
</script>

<template>
  <input type="file" />
</template>

<!-- Not scoped: that would put an attribute in the HTML that the old site does not have. -->
<style>
input[type='file'] {
  width: 100%;
  height: 37px;
  /* Over the space that style.css gives every field of the form. */
  padding: 0 !important;
  overflow: hidden;
  border: 1px solid #ccc;
  border-radius: 5px;
  background: whitesmoke;
  color: #555;
  font-family: 'Montserrat', sans-serif;
  font-size: 13px;
  line-height: 35px;
  text-overflow: ellipsis;
  cursor: pointer;
}

input[type='file']::file-selector-button {
  height: 35px;
  margin: 0 12px 0 0;
  padding: 0 14px;
  border: 0;
  background: #1a3769;
  color: #fff;
  font: inherit;
  font-weight: 600;
  line-height: 35px;
  cursor: pointer;
  transition: background-color 0.2s ease-in-out;
}

input[type='file']:hover::file-selector-button {
  background: #189e59;
}
</style>
