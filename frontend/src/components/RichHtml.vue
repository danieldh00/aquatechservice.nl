<script lang="ts">
import { createStaticVNode, defineComponent, Fragment, h, type PropType } from 'vue'
import type { RichText } from '../site/model'

/** Editor HTML without an element around it, because the old page has none there. */
export default defineComponent({
  props: { text: { type: Object as PropType<RichText>, required: true } },
  setup: (props) => () => {
    if (props.text.nodes === 0) return null
    const content = createStaticVNode(props.text.html, props.text.nodes)
    // Vue never updates a static node, so other text has to be another node.
    content.key = props.text.html
    // In a fragment: when Vue takes over server HTML, it counts a component without one as a single node.
    return h(Fragment, [content])
  },
})
</script>
