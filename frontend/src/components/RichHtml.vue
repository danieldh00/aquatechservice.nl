<script lang="ts">
import { createStaticVNode, defineComponent, Fragment, h, type PropType, type VNode } from 'vue'
import { useEdit } from '../site/edit-context'
import type { RichText } from '../site/model'

/** Editor HTML without an element around it, because the old page has none there. */
export default defineComponent({
  props: {
    text: { type: Object as PropType<RichText>, required: true },
    /** Its field in the page builder. */
    path: { type: String, default: 'html' },
  },
  setup: (props) => {
    const edit = useEdit()
    return () =>
      edit.on && props.text.raw !== undefined
        ? editable(props.text, edit.rich(props.path))
        : content(props.text)
  },
})

/** One element to type in, between the empty paragraphs that the text has on the page itself. */
function editable({ raw, inParagraph }: RichText, marks: Record<string, string>): VNode {
  const area = h('div', { ...marks, innerHTML: raw })
  return h(Fragment, inParagraph === true ? [h('p'), area, h('p')] : [area])
}

function content(text: RichText): VNode | null {
  if (text.nodes === 0) return null
  const node = createStaticVNode(text.html, text.nodes)
  // Vue never updates a static node, so other text has to be another node.
  node.key = text.html
  // In a fragment: when Vue takes over server HTML, it counts a component without one as a single node.
  return h(Fragment, [node])
}
</script>
