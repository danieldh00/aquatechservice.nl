<script setup lang="ts">
import type { BlockLook, BuiltBlock } from '../site/blocks'
import BlockBody from './BlockBody.vue'

/**
 * The blocks of a built page. A block with a look of its own gets an element around it; without one it stands in the page
 * as in the ordinary pages. In the page builder every block has that element, to find it.
 */
defineProps<{ blocks: BuiltBlock[] }>()

function classes(look: BlockLook = {}): Record<string, boolean> {
  return {
    pb_band: look.bg !== undefined,
    [`pb_bg_${look.bg ?? ''}`]: look.bg !== undefined,
    [`pb_space_${look.space ?? ''}`]: look.space !== undefined,
    pb_not_pc: look.pc === false,
    pb_not_phone: look.phone === false,
  }
}
</script>

<template>
  <template v-for="(block, index) in blocks" :key="block.editKey ?? index">
    <div
      v-if="block.look || block.editKey"
      class="pb_look"
      :class="classes(block.look)"
      :data-block="block.editKey"
    >
      <BlockBody :block="block" />
    </div>
    <BlockBody v-else :block="block" />
  </template>
</template>

<style>
.pb_look {
  width: 100%;
}
.pb_bg_wit {
  background-color: #fff;
}
.pb_bg_grijs {
  background-color: #f3f5f7;
}
.pb_bg_groen {
  background-color: rgba(24, 158, 89, 0.1);
}
.pb_bg_blauw {
  background-color: rgba(53, 186, 200, 0.1);
}
.pb_space_klein {
  padding: 20px 0;
}
.pb_space_ruim {
  padding: 80px 0;
}
@media only screen and (max-width: 800px) {
  .pb_not_phone {
    display: none;
  }
  .pb_space_ruim {
    padding: 50px 0;
  }
}
@media only screen and (min-width: 801px) {
  .pb_not_pc {
    display: none;
  }
}
</style>
