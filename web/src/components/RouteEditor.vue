<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { KNOWN_AIRPORTS } from '../airports'
import { CARRIER_HOMEPAGES } from '../booking'
import PairOverrideEditor from './PairOverrideEditor.vue'
import {
  callsPerSearch, checkRoute, KNOWN_AIRLINES, ordered, sideLabel,
  type AirportCode, type PairOverride, type Route, type TimeWindow,
} from '../route'

// The route editor (Gate 1, mockups/route-editor.html): opens in place of the
// summary. It edits a copy; Save emits the whole route, Cancel nothing. What
// the editor cannot save is said in parseRoute's (the backend's) own words,
// through checkRoute. Each exception has its own editor (PairOverrideEditor);
// + Exception for… adds one for a pair of the route that has none. One whose
// pair is no longer in the route is left out on saving, and comes back when
// its airport is chosen again. Choices keep a fixed order: the opened route's
// for what it had, then the known order, so unticking and ticking again
// changes nothing.

const props = defineProps<{ route: Route }>()
const emit = defineEmits<{ save: [Route]; cancel: [] }>()

const MAX_PER_SIDE = 3
const opened = props.route.conditions

const from = ref<AirportCode[]>([...props.route.from])
const to = ref<AirportCode[]>([...props.route.to])
const airlines = ref([...opened.airlines])
const maxStops = ref(opened.maxStops)
// v-model.number gives the text back when it is no number (an empty field).
const maxConnectionMinutes = ref<number | string>(opened.maxConnectionMinutes)
const connectVia = ref([...opened.connectVia])
// A time field holds '' for no limit.
const times = reactive({
  ab: { leaveFrom: opened.ab.leaveFrom ?? '', arriveBy: opened.ab.arriveBy ?? '' },
  ba: { leaveFrom: opened.ba.leaveFrom ?? '', arriveBy: opened.ba.arriveBy ?? '' },
})

const windowOf = ({ leaveFrom, arriveBy }: { leaveFrom: string; arriveBy: string }): TimeWindow =>
  ({ leaveFrom: leaveFrom === '' ? null : leaveFrom, arriveBy: arriveBy === '' ? null : arriveBy })

// The exceptions as edited, also those whose pair has left the route for now.
const exceptions = ref<PairOverride[]>([...props.route.exceptions])
const inRoute = ({ pair: [a, b] }: PairOverride) => from.value.includes(a) && to.value.includes(b)
const kept = computed(() => exceptions.value.filter(inRoute))
const dropped = computed(() => exceptions.value.filter(exception => !inRoute(exception)))

// An exception that allows a connection takes the route's longest connection
// and connect via where it sets none, so with Direct only those stay editable
// while one does.
const connecting = computed(() => kept.value.filter(({ conditions }) =>
  conditions.maxStops === 1 && (conditions.maxConnectionMinutes === undefined || conditions.connectVia === undefined)))
const connectionFields = computed(() => maxStops.value === 1 || connecting.value.length > 0)

// Hidden connection fields do not apply: the route keeps the ones it was opened with.
const route = computed<Route>(() => ({
  v: 1,
  from: ordered(from.value, props.route.from, KNOWN_AIRPORTS),
  to: ordered(to.value, props.route.to, KNOWN_AIRPORTS),
  conditions: {
    airlines: ordered(airlines.value, opened.airlines, KNOWN_AIRLINES),
    maxStops: maxStops.value,
    maxConnectionMinutes: connectionFields.value ? minutes(maxConnectionMinutes.value) : opened.maxConnectionMinutes,
    connectVia: connectionFields.value ? ordered(connectVia.value, opened.connectVia, KNOWN_AIRPORTS) : opened.connectVia,
    ab: windowOf(times.ab),
    ba: windowOf(times.ba),
  },
  exceptions: kept.value,
}))

const pairKey = ({ pair: [a, b] }: PairOverride) => `${a}-${b}`

/** The route's pairs without an exception, in the route's order: what + Exception for… offers. */
const open = computed(() => route.value.from
  .flatMap(a => route.value.to.map(b => ({ pair: [a, b] as [AirportCode, AirportCode], conditions: {} })))
  .filter(pair => !exceptions.value.some(exception => pairKey(exception) === pairKey(pair))))

// The pair chosen in + Exception for…: added at once, and the choice reset.
const adding = ref('')
watch(adding, key => {
  const exception = open.value.find(pair => pairKey(pair) === key)
  if (exception !== undefined) {
    exceptions.value = [...exceptions.value, exception]
    adding.value = ''
  }
})

const change = (changed: PairOverride) => {
  exceptions.value = exceptions.value.map(exception => (pairKey(exception) === pairKey(changed) ? changed : exception))
}

const remove = (removed: PairOverride) => {
  exceptions.value = exceptions.value.filter(exception => pairKey(exception) !== pairKey(removed))
}

function minutes(value: number | string): number {
  return typeof value === 'number' ? value : Number.NaN
}

const message = computed(() => checkRoute(route.value))

const calls = (count: number) => `${count} flight-data call${count === 1 ? '' : 's'}`
const count = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`
const pairName = ({ pair: [a, b] }: PairOverride) => `${a} ⇄ ${b}`

/** 'Used by the exception for AMS ⇄ TKU, which allows a connection.' */
const usedBy = computed(() => {
  const names = connecting.value.map(pairName)
  const list = names.length > 1 ? `${names.slice(0, -1).join(', ')} and ${names[names.length - 1]}` : names.join('')

  return names.length > 1
    ? `Used by the exceptions for ${list}, which allow a connection.`
    : `Used by the exception for ${list}, which allows a connection.`
})

/** Why an airport cannot be chosen on this side, or null when it can. */
function blocked(side: AirportCode[], other: AirportCode[], code: AirportCode, otherName: string): string | null {
  if (other.includes(code)) {
    return `Already ${otherName}`
  }

  return !side.includes(code) && side.length >= MAX_PER_SIDE ? `Up to ${MAX_PER_SIDE} per side` : null
}

const sides = [
  { key: 'from', label: 'From', model: from, blocked: (code: AirportCode) => blocked(from.value, to.value, code, 'a destination') },
  { key: 'to', label: 'To', model: to, blocked: (code: AirportCode) => blocked(to.value, from.value, code, 'an origin') },
] as const

const directions = computed(() => [
  { key: 'ab', label: `${sideLabel(from.value)} → ${sideLabel(to.value)}` },
  { key: 'ba', label: `${sideLabel(to.value)} → ${sideLabel(from.value)}` },
] as const)

// Save is disabled while there is a message.
const save = () => emit('save', route.value)
</script>

<template>
  <section class="route-editor" aria-label="Edit your route" data-testid="route-editor">
    <h2>Your route</h2>

    <fieldset>
      <legend>Airports</legend>
      <p class="hint">Up to 3 on each side. Each origin–destination pair costs one flight-data call per leg.</p>
      <div class="grid2">
        <div v-for="side in sides" :key="side.key">
          <div class="field">{{ side.label }}</div>
          <div class="chips">
            <label
              v-for="code in KNOWN_AIRPORTS"
              :key="code"
              :class="{ on: side.model.value.includes(code), off: side.blocked(code) !== null }"
              :title="side.blocked(code) ?? undefined"
            >
              <input
                v-model="side.model.value"
                type="checkbox"
                :value="code"
                :disabled="side.blocked(code) !== null"
                :data-testid="`${side.key}-${code}`"
              />{{ code }}
            </label>
          </div>
        </div>
      </div>
    </fieldset>

    <p class="sub">General conditions <span class="hint">— for every airport pair, unless an exception says otherwise</span></p>

    <fieldset>
      <legend>Airlines</legend>
      <div class="chips" data-testid="airlines">
        <label v-for="code in KNOWN_AIRLINES" :key="code" :class="{ on: airlines.includes(code) }">
          <input v-model="airlines" type="checkbox" :value="code" :data-testid="`airline-${code}`" />{{ CARRIER_HOMEPAGES[code]?.label ?? code }}
        </label>
      </div>
    </fieldset>

    <fieldset>
      <legend>Connections</legend>
      <div class="radios">
        <label class="radio"><input v-model="maxStops" type="radio" :value="0" data-testid="direct-only" /> Direct only</label>
        <label class="radio"><input v-model="maxStops" type="radio" :value="1" data-testid="one-connection" /> At most 1 connection</label>
      </div>
      <p v-if="maxStops === 0 && connectionFields" class="hint" data-testid="connection-used-by">{{ usedBy }}</p>
      <div v-if="connectionFields" class="grid2 connection">
        <label class="field">Longest connection (minutes)
          <input v-model.number="maxConnectionMinutes" type="number" min="1" max="720" data-testid="max-connection" />
        </label>
        <div>
          <div class="field">Connect via</div>
          <div class="chips">
            <label v-for="code in KNOWN_AIRPORTS" :key="code" :class="{ on: connectVia.includes(code) }">
              <input v-model="connectVia" type="checkbox" :value="code" :data-testid="`via-${code}`" />{{ code }}
            </label>
          </div>
          <p class="hint">None chosen means any airport.</p>
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Times</legend>
      <p class="hint">Local time at that airport. Leave empty for no limit.</p>
      <div class="grid2">
        <div v-for="direction in directions" :key="direction.key">
          <div class="field"><strong :data-testid="`${direction.key}-label`">{{ direction.label }}</strong></div>
          <label class="field">Leave no earlier than
            <input v-model="times[direction.key].leaveFrom" type="time" :data-testid="`${direction.key}-leave-from`" />
          </label>
          <label class="field">Arrive no later than
            <input v-model="times[direction.key].arriveBy" type="time" :data-testid="`${direction.key}-arrive-by`" />
          </label>
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Exceptions per airport pair</legend>
      <p class="hint">An exception holds for both directions of the pair and overrides only what you fill in; empty means "as the route".</p>
      <PairOverrideEditor
        v-for="exception in kept"
        :key="pairKey(exception)"
        :override="exception"
        :general="route.conditions"
        @change="change"
        @remove="remove(exception)"
      />
      <select v-if="open.length > 0" v-model="adding" class="add" data-testid="add-exception">
        <option value="">+ Exception for…</option>
        <option v-for="pair in open" :key="pairKey(pair)" :value="pairKey(pair)">{{ pairName(pair) }}</option>
      </select>
    </fieldset>

    <p class="cost" data-testid="editor-cost">
      One search: <strong>{{ calls(callsPerSearch(route, false)) }}</strong> per leg
      ({{ count(route.from.length, 'origin') }} × {{ count(route.to.length, 'destination') }}),
      <strong>{{ callsPerSearch(route, true) }}</strong> for outbound and return.
    </p>
    <p v-for="exception in dropped" :key="exception.pair.join()" class="warning" role="status" data-testid="dropped-exception">
      Saving leaves out the exception for {{ pairName(exception) }}: that pair is no longer in the route.
    </p>
    <p v-if="message" class="error" role="alert" data-testid="editor-error">{{ message }}</p>

    <div class="buttons">
      <button type="button" class="primary" :disabled="message !== null" data-testid="save-route" @click="save">Save route</button>
      <button type="button" data-testid="cancel-edit" @click="emit('cancel')">Cancel</button>
    </div>
  </section>
</template>

<style scoped>
.route-editor { background: #fff; border: 1px solid #c7d7ff; border-radius: .5rem; padding: 1rem 1.25rem; margin-bottom: 1rem; max-width: 48rem; }
h2 { font-size: 1.1rem; margin: 0 0 1rem; }
fieldset { border: none; border-top: 1px solid #eee; margin: 0; padding: .75rem 0; }
legend { font-weight: 600; font-size: .9rem; padding: 0; color: #222; }
.hint { font-size: .75rem; color: #888; margin: .25rem 0 .5rem; }
.sub { font-size: .95rem; font-weight: 700; margin: 1rem 0 0; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.connection { margin-top: .75rem; }
.field { display: flex; flex-direction: column; font-size: .8rem; color: #555; gap: .2rem; }
.field input { max-width: 10rem; }
.chips { display: flex; gap: .5rem; flex-wrap: wrap; }
.chips label { position: relative; flex-direction: row; border: 1px solid #ccc; border-radius: 999px; padding: .3rem .7rem; font-size: .9rem; color: #222; cursor: pointer; }
.chips label.on { background: #eef3ff; border-color: #7f9cf5; }
.chips label.off { color: #bbb; border-style: dashed; cursor: not-allowed; }
.chips label:focus-within { outline: 2px solid #7f9cf5; outline-offset: 1px; }
/* The box is hidden but stays focusable: the chip is the checkbox. */
.chips input { position: absolute; opacity: 0; width: 1px; height: 1px; margin: 0; padding: 0; }
.radios { display: flex; gap: 1rem; }
.radio { flex-direction: row; align-items: center; gap: .3rem; font-size: .9rem; color: #222; }
.cost { background: #f3f6ff; border-radius: .375rem; padding: .6rem .8rem; font-size: .9rem; margin: .75rem 0; }
.error { color: #b00020; font-size: .85rem; }
.warning { background: #fff8e1; border: 1px solid #e0b84d; border-radius: .375rem; padding: .4rem .7rem; color: #7a5b00; font-size: .85rem; margin: .5rem 0; }
.add { padding: .35rem; font: inherit; margin-top: .25rem; }
.buttons { display: flex; gap: .5rem; }
.primary { background: #3355cc; color: #fff; border: none; border-radius: .25rem; }
.primary:disabled { background: #9aa9d9; }
@media (max-width: 40rem) { .grid2 { grid-template-columns: 1fr; } }
</style>
