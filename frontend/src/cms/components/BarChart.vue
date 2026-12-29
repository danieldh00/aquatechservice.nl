<script setup lang="ts">
import { computed, ref } from 'vue'
import { axisTop } from '../kpi'
import { count } from '../search'

/** Bars over time for one series. A bar without a value was not counted. The arrow keys walk along the bars. */
const props = defineProps<{
  label: string
  bars: { name: string; value: number | null }[]
  color: string
}>()

const percent = (share: number) => `${String(share * 100)}%`

const active = ref<number | null>(null)
const top = computed(() => axisTop(props.bars.map((bar) => bar.value)))
const shown = computed(() => (active.value === null ? null : (props.bars[active.value] ?? null)))
/** At most seven names below the bars, counted from the last one. */
const every = computed(() => Math.ceil(props.bars.length / 7))
const isNamed = (index: number) => (props.bars.length - 1 - index) % every.value === 0
const height = (value: number | null) => percent((value ?? 0) / top.value)
/** Keeps the box with the value inside the chart. */
const place = computed(() => {
  const share = ((active.value ?? 0) + 0.5) / props.bars.length
  return { left: percent(share), transform: `translateX(-${percent(share)})` }
})

function move(step: number): void {
  const last = props.bars.length - 1
  active.value = Math.min(last, Math.max(0, (active.value ?? last) + step))
}
</script>

<template>
  <div class="chart">
    <div class="axis" aria-hidden="true">
      <span>{{ count(top) }}</span><span>{{ count(top / 2) }}</span
      ><span>0</span>
    </div>
    <div
      class="plot"
      role="group"
      tabindex="0"
      :aria-label="`${label}. Met de pijltjes loop je langs de staven.`"
      @focus="active ??= bars.length - 1"
      @blur="active = null"
      @mouseleave="active = null"
      @keydown.left.prevent="move(-1)"
      @keydown.right.prevent="move(1)"
    >
      <div
        v-for="(bar, index) in bars"
        :key="index"
        class="slot"
        :class="{ active: index === active }"
        @mouseenter="active = index"
        @click="active = index"
      >
        <span class="bar" :style="{ height: height(bar.value), background: color }" />
        <span v-if="isNamed(index)" class="name" aria-hidden="true">{{
          bar.name.split(' ')[0]
        }}</span>
      </div>
      <p v-if="shown" class="tip" :style="place" role="status">
        <strong>{{ shown.value === null ? 'Nog niet geteld' : count(shown.value) }}</strong>
        {{ shown.name }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.chart {
  display: flex;
  gap: 8px;
  padding: 34px 0 24px;
}

.axis {
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  margin-block: -9px;
  height: 178px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-variant-numeric: tabular-nums;
  line-height: 18px;
  text-align: right;
}

.plot {
  position: relative;
  display: flex;
  flex: 1;
  min-width: 0;
  height: 160px;
  border-bottom: 1px solid var(--color-border-strong);
  background: linear-gradient(var(--color-line-soft) 1px, transparent 1px) 0 0 / 100% 50%;
}

.slot {
  position: relative;
  display: flex;
  flex: 1;
  align-items: flex-end;
  justify-content: center;
  min-width: 0;
}

.slot.active {
  background: var(--color-popup-hover);
}

.bar {
  width: calc(100% - 2px);
  max-width: 24px;
  border-radius: 4px 4px 0 0;
}

.name {
  position: absolute;
  top: calc(100% + 5px);
  color: var(--color-text-muted);
  font-size: 12px;
  white-space: nowrap;
}

.tip {
  position: absolute;
  bottom: calc(100% + 4px);
  margin: 0;
  padding: 2px 8px;
  border: 1px solid var(--color-border);
  border-radius: 6px;
  background: var(--color-surface);
  color: var(--color-text-muted);
  font-size: 13px;
  white-space: nowrap;
  pointer-events: none;
}

.tip strong {
  color: var(--color-text);
}
</style>
