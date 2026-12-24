<script setup lang="ts">
import { CARRIER_HOMEPAGES } from '../booking'
import { sideLabel, type AirlineCode, type AirportCode, type ConditionOverrides, type Conditions, type PairOverride, type Route, type TimeWindow } from '../route'

// The route on one card: its sides, its conditions, a line per exception,
// Edit route and Back to default route (Gate 1, mockups/search.html). Times
// are named per direction with its airports ("AMS → HEL"), not outbound /
// return: which leg comes first depends on Departing from (glossary:
// direction).

const props = defineProps<{ route: Route; isDefault: boolean }>()
defineEmits<{ edit: []; reset: [] }>()

const airlines = (codes: AirlineCode[]) => codes.map(code => CARRIER_HOMEPAGES[code]?.label ?? code).join(', ')

/** 'ARN', 'ARN or CPH', 'ARN, CPH or HEL'. */
const either = (codes: AirportCode[]) =>
  codes.length > 1 ? `${codes.slice(0, -1).join(', ')} or ${codes[codes.length - 1]}` : codes.join('')

/** 120 → '2 h', 90 → '1 h 30 min', 45 → '45 min'. */
function duration(minutes: number): string {
  const hours = Math.floor(minutes / 60)
  const rest = minutes % 60

  return [hours > 0 ? `${hours} h` : '', rest > 0 || hours === 0 ? `${rest} min` : ''].filter(Boolean).join(' ')
}

/** 'leave from 06:00, arrive by 23:59'; in an exception, a limit set to none: 'leave any time'. */
function windowText(window: Partial<TimeWindow>): string {
  const parts = []

  if (window.leaveFrom !== undefined) {
    parts.push(window.leaveFrom === null ? 'leave any time' : `leave from ${window.leaveFrom}`)
  }

  if (window.arriveBy !== undefined) {
    parts.push(window.arriveBy === null ? 'arrive any time' : `arrive by ${window.arriveBy}`)
  }

  return parts.join(', ')
}

/** 'Direct only', or 'At most 1 connection, via ARN or CPH, ≤ 2 h' (connecting anywhere names no airports). */
function connections({ maxStops, connectVia, maxConnectionMinutes }: Conditions): string {
  if (maxStops === 0) {
    return 'Direct only'
  }

  const via = connectVia.length > 0 ? [`via ${either(connectVia)}`] : []

  return ['At most 1 connection', ...via, `≤ ${duration(maxConnectionMinutes)}`].join(', ')
}

function times(): string {
  const { from, to, conditions } = props.route
  const limited = (window: TimeWindow) => window.leaveFrom !== null || window.arriveBy !== null
  const directions = [
    { label: `${sideLabel(from)} → ${sideLabel(to)}`, window: conditions.ab },
    { label: `${sideLabel(to)} → ${sideLabel(from)}`, window: conditions.ba },
  ].filter(direction => limited(direction.window))

  return directions.length === 0
    ? 'Any time'
    : directions.map(({ label, window }) =>
      `${label}: ${windowText({ leaveFrom: window.leaveFrom ?? undefined, arriveBy: window.arriveBy ?? undefined })}`).join(' · ')
}

function exceptionParts(pair: [AirportCode, AirportCode], overrides: ConditionOverrides): string[] {
  const [a, b] = pair
  const general = props.route.conditions
  const parts = []
  // A pair that ends up direct only says so, and names no connection
  // settings: they do not apply. On a Direct only route, an exception that
  // allows a connection takes the route's longest connection and connect via:
  // its line says what applies.
  const direct = (overrides.maxStops ?? general.maxStops) === 0
  const connecting = overrides.maxStops === 1 && general.maxStops === 0
  const ownConnection = !direct && !connecting

  if (direct) {
    parts.push('direct only')
  } else if (connecting) {
    parts.push(connections({
      ...general,
      maxStops: 1,
      connectVia: overrides.connectVia ?? general.connectVia,
      maxConnectionMinutes: overrides.maxConnectionMinutes ?? general.maxConnectionMinutes,
    }).replace('At most', 'at most'))
  } else if (overrides.maxStops !== undefined) {
    parts.push('at most 1 connection')
  }

  if (overrides.airlines !== undefined) {
    parts.push(airlines(overrides.airlines))
  }

  if (overrides.connectVia !== undefined && ownConnection) {
    parts.push(overrides.connectVia.length > 0 ? `via ${either(overrides.connectVia)}` : 'via any airport')
  }

  if (overrides.maxConnectionMinutes !== undefined && ownConnection) {
    parts.push(`connection ≤ ${duration(overrides.maxConnectionMinutes)}`)
  }

  for (const [label, window] of [[`${a} → ${b}`, overrides.ab], [`${b} → ${a}`, overrides.ba]] as const) {
    const text = window === undefined ? '' : windowText(window)

    if (text !== '') {
      parts.push(`${label}: ${text}`)
    }
  }

  return parts
}

function exceptionText({ pair, conditions }: PairOverride): string {
  const parts = exceptionParts(pair, conditions)

  return parts.length === 0 ? 'as the route' : parts.join(' · ')
}
</script>

<template>
  <section class="route-summary" aria-label="Your route" data-testid="route-summary">
    <div>
      <div class="airports" data-testid="route-airports">{{ sideLabel(route.from) }} ⇄ {{ sideLabel(route.to) }}</div>
      <div class="conditions">
        <span data-testid="route-condition">{{ connections(route.conditions) }}</span>
        <span data-testid="route-condition">{{ airlines(route.conditions.airlines) }}</span>
        <span data-testid="route-condition">{{ times() }}</span>
      </div>
      <div v-for="exception in route.exceptions" :key="exception.pair.join()" class="conditions">
        <span data-testid="route-exception"><strong>Exception {{ exception.pair[0] }} ⇄ {{ exception.pair[1] }}:</strong> {{ exceptionText(exception) }}</span>
      </div>
    </div>
    <div class="actions">
      <button type="button" data-testid="edit-route" @click="$emit('edit')">Edit route</button>
      <button v-if="!isDefault" type="button" class="link" data-testid="reset-route" @click="$emit('reset')">
        Back to default route
      </button>
    </div>
  </section>
</template>

<style scoped>
.route-summary {
  background: #fff; border: 1px solid #ddd; border-radius: .5rem; padding: .75rem 1rem; margin-bottom: 1rem;
  display: flex; justify-content: space-between; gap: 1rem; align-items: start; flex-wrap: wrap;
}
.airports { font-size: 1.1rem; font-weight: 600; }
.conditions { font-size: .85rem; color: #555; margin-top: .25rem; display: flex; flex-wrap: wrap; gap: .25rem .75rem; }
.actions { display: flex; gap: .5rem; align-items: center; }
.link { background: none; border: none; padding: 0; font: inherit; font-size: .85rem; color: #3355cc; text-decoration: underline; cursor: pointer; }
</style>
