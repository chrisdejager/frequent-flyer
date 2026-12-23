<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { failureOf, search } from './api'
import LegColumn from './components/LegColumn.vue'
import RouteEditor from './components/RouteEditor.vue'
import RouteSummary from './components/RouteSummary.vue'
import TotalBar from './components/TotalBar.vue'
import { callsPerSearch, DEFAULT_ROUTE, serializeRoute, sideLabel, type Route } from './route'
import { deviceStorage, openRoute, routeQuery, saveRoute } from './routeState'
import { chosenOption, defaultSelection, legDirections, shiftedDate, validateDates } from './roundTrip'
import type { Direction, LegState, StartSide, TravellerId } from './types'

// No traveller choice: without baggage costs (ADR-0005) the traveller does not
// change a price. The API still takes one, so baggage can come back without an API change.
const traveller: TravellerId = 'default'
// Every search carries the route. It opens from the address, else from this
// device, else the default route; the address then holds the route shown, so
// a bookmark is that route. An unreadable link only gives its message and
// stays in the address, to be fixed or reloaded: nothing is searched until
// Search is pressed (Gate 1, choices 8 and 9; Gate 2, Data).
const storage = deviceStorage()
const opened = openRoute(window.location.search, storage)
const route = ref<Route>(opened.route)
const linkMessage = ref(opened.message)

if (opened.message === null) {
  window.history.replaceState(null, '', routeQuery(route.value))
}
const isDefaultRoute = computed(() => serializeRoute(route.value) === serializeRoute(DEFAULT_ROUTE))
// Edit route opens the editor in place of the summary; Save or Cancel closes it.
const editing = ref(false)

const start = ref<StartSide>('from')
const directions = computed(() => legDirections(start.value))

const arrow = (direction: Direction) => {
  const [from, to] = [sideLabel(route.value.from), sideLabel(route.value.to)]

  return direction === 'ab' ? `${from} → ${to}` : `${to} → ${from}`
}

const emptyLeg = (direction: Direction, date: string): LegState =>
  ({ direction, date, result: null, failure: null, loading: false, selected: null })

// Local date: the picker and "today" are the user's, not UTC.
const today = () => new Intl.DateTimeFormat('en-CA').format(new Date())

const out = reactive<LegState>(emptyLeg('ab', today()))
const back = reactive<LegState>(emptyLeg('ba', ''))

// The return picker starts at the outbound date (via :min); an outbound moved past
// the return takes it along. An empty return stays empty: one-way stays one-way.
watch(() => out.date, date => {
  if (back.date !== '' && back.date < date) {
    back.date = date
  }
})

const formError = ref('')
// The dates from the last search: column headers and the return column follow
// what was searched, not what has been typed in the form since.
const searched = ref<{ out: string; back: string } | null>(null)

// Counts route changes: an answer to a search under an earlier route is dropped.
let routeChanges = 0

const dayLabel = (date: string) =>
  new Date(date).toLocaleDateString('nl-NL', { weekday: 'short', day: 'numeric', month: 'long', timeZone: 'UTC' })

async function runLeg(leg: LegState) {
  // Clear at once: old results under a new date header are misleading.
  leg.loading = true
  leg.failure = null
  leg.result = null
  leg.selected = null
  const changes = routeChanges

  try {
    const result = await search(leg.date, leg.direction, route.value, traveller)

    if (changes === routeChanges) {
      leg.result = result
      leg.selected = defaultSelection(result)
    }
  } catch (e) {
    if (changes === routeChanges) {
      leg.failure = failureOf(e)
    }
  } finally {
    if (changes === routeChanges) {
      leg.loading = false
    }
  }
}

// Old options under another route would mislead: a new route clears the
// results; you search again (Gate 1, choice 10).
function switchRoute(next: Route) {
  route.value = next
  linkMessage.value = null
  routeChanges++
  searched.value = null

  for (const leg of [out, back]) {
    Object.assign(leg, { result: null, failure: null, selected: null, loading: false })
  }
}

// Saving puts the route in the address and on this device; Back to default
// route is a save of the default route.
function save(next: Route) {
  saveRoute(next, window.history, storage)
  switchRoute(next)
  editing.value = false
}


async function run() {
  formError.value = validateDates(out.date, back.date) ?? ''

  if (formError.value) {
    searched.value = null
    return
  }

  searched.value = { out: out.date, back: back.date }
  out.direction = directions.value.out
  Object.assign(back, { direction: directions.value.back, result: null, failure: null, selected: null })

  // Both sides simultaneously: two separate one-way trips, each with their own result.
  // Without a return date, it's a one-way trip: one call.
  await Promise.allSettled(back.date ? [runLeg(out), runLeg(back)] : [runLeg(out)])
}

const loading = () => out.loading || back.loading

// What the next search costs, before it is pressed (Gate 1, choice 7): with a
// return date both legs are searched.
const searchCost = computed(() => {
  const calls = callsPerSearch(route.value, back.date !== '')

  return `${calls} flight-data call${calls === 1 ? '' : 's'}`
})

// A day earlier or later for one leg: searches only that leg, from the date that
// was searched (not what has been typed into the form since). One ignav call
// per click, none in advance.
const shiftTo = (leg: 'out' | 'back', days: number) =>
  searched.value && !loading() ? shiftedDate(searched.value, leg, days, today()) : null

async function shift(leg: 'out' | 'back', days: number) {
  const date = shiftTo(leg, days)

  if (date === null || searched.value === null) {
    return
  }

  searched.value = { ...searched.value, [leg]: date }
  const state = leg === 'out' ? out : back
  state.date = date
  await runLeg(state)
}

const isDefaultLeg = (leg: LegState) =>
  leg.selected === (leg.result ? defaultSelection(leg.result) : null)

const isDefault = computed(() =>
  isDefaultLeg(out) && (!searched.value?.back || isDefaultLeg(back)),
)
</script>

<template>
  <main>
    <h1>Frequent Flyer</h1>
    <p v-if="linkMessage" class="error link-error" role="alert" data-testid="link-error">
      <span data-testid="link-error-text">The route in this link can't be read: {{ linkMessage }}</span>
      <button type="button" class="dismiss" aria-label="Dismiss" data-testid="dismiss-link-error" @click="linkMessage = null">×</button>
    </p>

    <RouteEditor v-if="editing" :route="route" @save="save" @cancel="editing = false" />
    <RouteSummary v-else :route="route" :is-default="isDefaultRoute" @edit="editing = true" @reset="save(DEFAULT_ROUTE)" />

    <form @submit.prevent="run">
      <label>Departing from
        <select v-model="start" data-testid="start">
          <option value="from">{{ sideLabel(route.from) }}</option>
          <option value="to">{{ sideLabel(route.to) }}</option>
        </select>
      </label>

      <label>Outbound ({{ arrow(directions.out) }})
        <input v-model="out.date" type="date" required data-testid="out-date" />
      </label>

      <label>Return ({{ arrow(directions.back) }}) — optional
        <input v-model="back.date" type="date" :min="out.date" data-testid="back-date" />
      </label>

      <button type="submit" :disabled="loading()">
        <template v-if="loading()">Searching…</template>
        <template v-else>Search <small class="search-cost" data-testid="search-cost">{{ searchCost }}</small></template>
      </button>
    </form>

    <p v-if="formError" class="error" data-testid="form-error">{{ formError }}</p>

    <template v-if="searched">
      <TotalBar
        :out="chosenOption(out)"
        :back="chosenOption(back)"
        :back-requested="searched.back !== ''"
        :is-default="isDefault"
        :searching="loading()"
      />

      <div class="columns">
        <LegColumn
          :title="`Outbound — ${dayLabel(searched.out)}`"
          :leg="out"
          :can-prev="shiftTo('out', -1) !== null"
          :can-next="shiftTo('out', 1) !== null"
          @select="i => (out.selected = i)"
          @shift="d => shift('out', d)"
        />
        <LegColumn
          v-if="searched.back"
          :title="`Return — ${dayLabel(searched.back)}`"
          :leg="back"
          :can-prev="shiftTo('back', -1) !== null"
          :can-next="shiftTo('back', 1) !== null"
          @select="i => (back.selected = i)"
          @shift="d => shift('back', d)"
        />
      </div>
    </template>
  </main>
</template>

<style>
body { font-family: system-ui, sans-serif; margin: 0; background: #fafafa; }
main { max-width: 76rem; margin: 0 auto; padding: 1.5rem; }
form { display: flex; gap: .75rem; flex-wrap: wrap; align-items: end; margin-bottom: 1.5rem; }
label { display: flex; flex-direction: column; font-size: .75rem; color: #666; gap: .2rem; }
input, select, button { padding: .5rem; font: inherit; }
h1 { margin-bottom: .25rem; }
.error { color: #b00020; }
.search-cost { font-size: .75rem; opacity: .85; }
.link-error { display: flex; gap: .5rem; align-items: start; }
.link-error .dismiss { background: none; border: none; padding: 0 .25rem; font-size: 1.1rem; line-height: 1; color: inherit; cursor: pointer; }
.columns { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1.5rem; }
@media (max-width: 70rem) { .columns { grid-template-columns: 1fr; } }
</style>
