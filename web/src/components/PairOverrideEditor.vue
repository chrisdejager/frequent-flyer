<script setup lang="ts">
import { computed, reactive, ref, watch, type Ref } from 'vue'
import { KNOWN_AIRPORTS } from '../airports'
import { CARRIER_HOMEPAGES } from '../booking'
import {
  KNOWN_AIRLINES, ordered,
  type AirlineCode, type AirportCode, type ConditionOverrides, type Conditions, type PairOverride, type Time, type TimeWindow,
} from '../route'

// One exception inside the route editor (Gate 1, mockups/route-editor.html):
// it holds for both directions of its airport pair and sets only what is
// filled in. An empty field or "As the route" leaves the condition out. The
// editor writes values (Gate 2): "No limit" (null, the format's "no limit",
// times only) is offered only for a time the exception was opened with as
// null, so a link's null can be kept or undone, never made here. Each edit
// emits the whole exception; the route editor checks it with the route.
// Under Direct only, longest connection and connect via are hidden and keep
// what the exception was opened with, as the route editor does.

const props = defineProps<{ override: PairOverride; general: Conditions }>()
const emit = defineEmits<{ change: [PairOverride]; remove: [] }>()

type Choice = 'as-route' | 'choose'
type WindowKey = keyof TimeWindow

const pair = props.override.pair
const opened = props.override.conditions

const stops = ref<'' | '0' | '1'>(opened.maxStops === undefined ? '' : `${opened.maxStops}`)
const airlinesChoice = ref<Choice>(opened.airlines === undefined ? 'as-route' : 'choose')
const airlines = ref<AirlineCode[]>([...(opened.airlines ?? [])])
// v-model.number gives the text back when it is no number (an empty field).
const maxConnectionMinutes = ref<number | string>(opened.maxConnectionMinutes ?? '')
// A browser reads text that is no number as an empty field; its validity tells them apart.
const badMinutes = ref(false)
const viaChoice = ref<Choice>(opened.connectVia === undefined ? 'as-route' : 'choose')
const connectVia = ref<AirportCode[]>([...(opened.connectVia ?? [])])

/** A time field: '' = as the route; none = no limit, whatever is typed; noLimit = No limit is offered (opened as null). */
const timeField = (time: Time | null | undefined) => ({ value: time ?? '', none: time === null, noLimit: time === null })
const times = reactive({
  ab: { leaveFrom: timeField(opened.ab?.leaveFrom), arriveBy: timeField(opened.ab?.arriveBy) },
  ba: { leaveFrom: timeField(opened.ba?.leaveFrom), arriveBy: timeField(opened.ba?.arriveBy) },
})

/** Choose… starts from the route's codes when none are chosen yet. */
function chooser<C extends string>(choice: Ref<Choice>, chosen: Ref<C[]>, route: () => C[]) {
  return computed({
    get: () => choice.value,
    set: (value: Choice) => {
      choice.value = value
      if (value === 'choose' && chosen.value.length === 0) {
        chosen.value = [...route()]
      }
    },
  })
}

const airlinesModel = chooser(airlinesChoice, airlines, () => props.general.airlines)
const viaModel = chooser(viaChoice, connectVia, () => props.general.connectVia)

/** Whether this pair may connect: the exception's choice, else the route's. */
const connects = computed(() => (stops.value === '' ? props.general.maxStops : Number(stops.value)) === 1)

function windowOf(fields: Record<WindowKey, { value: string; none: boolean }>): Partial<TimeWindow> | undefined {
  const window: Partial<TimeWindow> = {}

  for (const key of ['leaveFrom', 'arriveBy'] as const) {
    if (fields[key].none) {
      window[key] = null
    } else if (fields[key].value !== '') {
      window[key] = fields[key].value
    }
  }

  return Object.keys(window).length > 0 ? window : undefined
}

function connection(): Pick<ConditionOverrides, 'maxConnectionMinutes' | 'connectVia'> {
  if (!connects.value) {
    return { maxConnectionMinutes: opened.maxConnectionMinutes, connectVia: opened.connectVia }
  }
  const minutes = maxConnectionMinutes.value

  return {
    // An empty field is left out; text that is no number goes on as NaN, so
    // the route check names it, as in the route editor.
    maxConnectionMinutes: typeof minutes === 'number' ? minutes : minutes === '' && !badMinutes.value ? undefined : Number.NaN,
    connectVia: viaChoice.value === 'choose' ? ordered(connectVia.value, opened.connectVia ?? props.general.connectVia, KNOWN_AIRPORTS) : undefined,
  }
}

/** The exception as edited, its keys in the format's order; what is not set is left out. */
const built = computed<PairOverride>(() => {
  const all: ConditionOverrides = {
    airlines: airlinesChoice.value === 'choose' ? ordered(airlines.value, opened.airlines ?? props.general.airlines, KNOWN_AIRLINES) : undefined,
    maxStops: stops.value === '' ? undefined : stops.value === '1' ? 1 : 0,
    ...connection(),
    ab: windowOf(times.ab),
    ba: windowOf(times.ba),
  }
  const conditions = Object.fromEntries(Object.entries(all).filter(([, value]) => value !== undefined)) as ConditionOverrides

  return { pair, conditions }
})

// Emitted when the exception itself changes, not each time the route's
// conditions are rebuilt around it.
watch(() => JSON.stringify(built.value), () => emit('change', built.value))

const name = `${pair[0]} ⇄ ${pair[1]}`
const airlineName = (code: AirlineCode) => CARRIER_HOMEPAGES[code]?.label ?? code
const stopsName = (maxStops: 0 | 1) => (maxStops === 0 ? 'direct only' : 'at most 1 connection')
const viaName = (codes: AirportCode[]) => (codes.length > 0 ? codes.join(', ') : 'any airport')
const minutesHint = computed(() =>
  Number.isInteger(props.general.maxConnectionMinutes) ? `As the route (${props.general.maxConnectionMinutes})` : 'As the route')

const directions = [
  { key: 'ab', label: `${pair[0]} → ${pair[1]}` },
  { key: 'ba', label: `${pair[1]} → ${pair[0]}` },
] as const
const limits = [
  { key: 'leaveFrom', id: 'leave-from', label: 'Leave no earlier than' },
  { key: 'arriveBy', id: 'arrive-by', label: 'Arrive no later than' },
] as const
</script>

<template>
  <div class="exc" :data-testid="`exception-${pair[0]}-${pair[1]}`">
    <div class="exc-head">
      <strong data-testid="exception-name">{{ name }}</strong>
      <button type="button" class="link" :aria-label="`Remove the exception for ${name}`" data-testid="exception-remove" @click="emit('remove')">
        Remove
      </button>
    </div>
    <div class="grid3">
      <label class="field">Connections
        <select v-model="stops" data-testid="exception-stops">
          <option value="">As the route ({{ stopsName(general.maxStops) }})</option>
          <option value="0">Direct only</option>
          <option value="1">At most 1 connection</option>
        </select>
      </label>
      <div class="field">
        <label class="field">Airlines
          <select v-model="airlinesModel" data-testid="exception-airlines">
            <option value="as-route">As the route ({{ general.airlines.map(airlineName).join(', ') }})</option>
            <option value="choose">Choose…</option>
          </select>
        </label>
        <div v-if="airlinesChoice === 'choose'" class="chips" data-testid="exception-airline-chips">
          <label v-for="code in KNOWN_AIRLINES" :key="code" :class="{ on: airlines.includes(code) }">
            <input v-model="airlines" type="checkbox" :value="code" :data-testid="`exception-airline-${code}`" />{{ airlineName(code) }}
          </label>
        </div>
      </div>
      <span></span>
      <template v-if="connects">
        <label class="field">Longest connection (minutes)
          <input
            v-model.number="maxConnectionMinutes"
            type="number"
            min="1"
            max="720"
            :placeholder="minutesHint"
            data-testid="exception-max-connection"
            @input="badMinutes = ($event.target as HTMLInputElement).validity.badInput"
          />
        </label>
        <div class="field">
          <label class="field">Connect via
            <select v-model="viaModel" data-testid="exception-via">
              <option value="as-route">As the route ({{ viaName(general.connectVia) }})</option>
              <option value="choose">Choose…</option>
            </select>
          </label>
          <div v-if="viaChoice === 'choose'" class="chips">
            <label v-for="code in KNOWN_AIRPORTS" :key="code" :class="{ on: connectVia.includes(code) }">
              <input v-model="connectVia" type="checkbox" :value="code" :data-testid="`exception-via-${code}`" />{{ code }}
            </label>
          </div>
          <p v-if="viaChoice === 'choose'" class="hint">None chosen means any airport.</p>
        </div>
        <span></span>
      </template>
    </div>
    <div class="grid2 times">
      <div v-for="direction in directions" :key="direction.key">
        <div class="field"><strong :data-testid="`exception-${direction.key}-label`">{{ direction.label }}</strong></div>
        <div v-for="limit in limits" :key="limit.key" class="time">
          <label class="field">{{ limit.label }}
            <input
              v-model="times[direction.key][limit.key].value"
              type="time"
              :disabled="times[direction.key][limit.key].none"
              :data-testid="`exception-${direction.key}-${limit.id}`"
            />
          </label>
          <label v-if="times[direction.key][limit.key].noLimit" class="none">
            <input v-model="times[direction.key][limit.key].none" type="checkbox" :data-testid="`exception-${direction.key}-${limit.id}-none`" />
            No limit
          </label>
        </div>
      </div>
    </div>
    <p v-if="!connects" class="hint" data-testid="exception-direct-hint">With "Direct only", longest connection and connect via do not apply.</p>
  </div>
</template>

<style scoped>
.exc { border: 1px solid #ddd; border-radius: .375rem; padding: .6rem .8rem; margin: .5rem 0; background: #fcfcfc; }
.exc-head { display: flex; justify-content: space-between; align-items: center; }
.exc-head strong { font-size: .95rem; }
.link { background: none; border: none; padding: 0; font: inherit; font-size: .8rem; color: #b00020; text-decoration: underline; cursor: pointer; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: .75rem; margin-top: .5rem; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.times { margin-top: .75rem; }
.time { display: flex; align-items: end; gap: .5rem; margin-bottom: .35rem; }
.field { display: flex; flex-direction: column; font-size: .8rem; color: #555; gap: .2rem; }
.field input, .field select { padding: .4rem; font: inherit; max-width: 12rem; }
.none { display: flex; align-items: center; gap: .25rem; font-size: .8rem; color: #555; padding-bottom: .45rem; }
.hint { font-size: .75rem; color: #888; margin: .25rem 0 .5rem; }
.chips { display: flex; gap: .5rem; flex-wrap: wrap; margin-top: .35rem; }
.chips label { position: relative; border: 1px solid #ccc; border-radius: 999px; padding: .3rem .7rem; font-size: .9rem; color: #222; cursor: pointer; }
.chips label.on { background: #eef3ff; border-color: #7f9cf5; }
.chips label:focus-within { outline: 2px solid #7f9cf5; outline-offset: 1px; }
/* The box is hidden but stays focusable: the chip is the checkbox. */
.chips input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; padding: 0; }
@media (max-width: 40rem) { .grid3, .grid2 { grid-template-columns: 1fr; } }
</style>
