<script setup lang="ts">
import {
  cortexData,
  listOwnerParams,
  ownerFromQuery,
  ownerLabel,
  ownerOfAgent,
  ownerParams,
  useCortexAction,
  useCortexLoad,
  type CortexAgentReference,
  type CortexAgentRun,
  type CortexList,
  type CortexOne,
  type CortexOwner
} from '../components/cortex'
import CortexActionError from '../components/CortexActionError.vue'
import CortexLoad from '../components/CortexLoad.vue'
import CortexPage from '../components/CortexPage.vue'

/**
 * `cortex.run`: runs an agent the user may run (`runnable-agents.index`)
 * with an input, through `virtual-agents.run` or `concrete-agents.run` by the
 * agent's type, and shows the response and its usage. `?agent=virtual:{slug}`
 * or `?agent=concrete:{name}` preselects one, as v1's run links did; an owned
 * virtual agent's link adds its `owner_type` and `owner_id`.
 *
 * The picker lists the page's owner's agents when the route names one, else
 * every owner's (`all_owners=true`) when the settings summary allows it, else
 * the unowned ones; an owned agent shows its owner beside its name and runs
 * with its owner pair in the body. A half-named pair in the route, or an
 * `owner_type` with `:`, shows an error and sends nothing.
 */
const { t } = useI18n()
const route = useRoute()
const action = useCortexAction()

const named = ownerFromQuery(route.query)

const { client, data, pending, failed, status } = useCortexLoad(async (cortex) => {
  if (named.invalid) {
    return null
  }

  const query = await listOwnerParams(cortex, named.owner)

  return cortexData<CortexList<CortexAgentReference>>(await cortex.GET('/runnable-agents', { params: { query } })).data
})

const agents = computed(() => data.value ?? [])

/**
 * A picker value: `concrete:{name}`, `virtual:{slug}`, or
 * `virtual:{slug}@{owner_type}:{owner_id}` for an owned virtual agent (a
 * slug has no `@`, an owner type no `:`).
 */
function option(type: string, key: string, owner: CortexOwner | null): string {
  return `${type}:${key}${owner ? `@${ownerLabel(owner)}` : ''}`
}

function label(agent: CortexAgentReference): string {
  const owner = ownerOfAgent(agent)

  return owner ? `${agent.name} (${ownerLabel(owner)})` : agent.name
}

const agentItems = computed(() => agents.value.map(agent => ({
  label: label(agent),
  value: option(agent.type === 'concrete_agent' ? 'concrete' : 'virtual', agent.key, ownerOfAgent(agent))
})))

/** The picker value `?agent=` (and the page's owner pair, for a virtual agent) preselects. */
function preselected(): string {
  const agent = typeof route.query.agent === 'string' ? route.query.agent : ''

  return agent.startsWith('virtual:') && named.owner ? `${agent}@${ownerLabel(named.owner)}` : agent
}

/** The type, key and owner of a picker value. */
function parse(value: string): { type: string, key: string | undefined, owner: CortexOwner | null } {
  const [type, rest] = value.split(/:(.*)/s) as [string, string | undefined]
  const [key, owned] = (rest ?? '').split(/@(.*)/s) as [string, string | undefined]
  const [ownerType, ownerId] = (owned ?? '').split(/:(.*)/s) as [string, string | undefined]

  return {
    type,
    key: key === '' ? undefined : key,
    owner: owned && ownerType && ownerId ? { owner_type: ownerType, owner_id: ownerId } : null
  }
}

const selected = ref(preselected())
const input = ref('')
const result = shallowRef<CortexAgentRun | null>(null)

/** The usage as `<AtriumDetails>` items, one per key; Cortex sends it as an object. */
const usage = computed(() => {
  const value = result.value?.usage as unknown

  return value && typeof value === 'object'
    ? Object.entries(value as Record<string, unknown>).map(([key, entry]) => ({ key, label: key, value: typeof entry === 'object' ? JSON.stringify(entry) : String(entry), mono: true }))
    : []
})

async function run(): Promise<void> {
  const { type, key, owner } = parse(selected.value)

  if (!client || !key) {
    return
  }

  result.value = null

  await action.run(async () => {
    const answer = type === 'concrete'
      ? await client.POST('/concrete-agents/{agent}/run', { params: { path: { agent: key } }, body: { input: input.value } })
      : await client.POST('/virtual-agents/{agent}/run', { params: { path: { agent: key } }, body: { input: input.value, ...ownerParams(owner) } })

    result.value = cortexData<CortexOne<CortexAgentRun>>(answer).data
  })
}
</script>

<template>
  <CortexPage :title="t('cortex.run.title')" screen-key="cortex.run">
    <UAlert
      v-if="named.invalid"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t('cortex.state.invalid_owner')"
      data-testid="cortex-invalid-owner"
    />

    <CortexLoad v-else :ready="!pending" :failed="failed" :status="status">
      <div class="flex max-w-2xl flex-col gap-5">
        <UEmpty
          v-if="agents.length === 0"
          icon="i-lucide-bot"
          :title="t('cortex.run.none')"
          variant="naked"
          role="status"
          data-testid="cortex-no-runnable-agents"
        />

        <UCard v-else>
          <UForm class="flex flex-col gap-4" data-testid="cortex-run-form" @submit="run">
            <CortexActionError :forbidden="action.forbidden.value" :message="action.message.value" />

            <UFormField :label="t('cortex.run.agent')" :error="action.error('agent')" required>
              <USelect
                v-model="selected"
                :items="agentItems"
                :placeholder="t('cortex.run.select_agent')"
                class="w-full"
                data-testid="cortex-run-agent-select"
              />
            </UFormField>

            <UFormField :label="t('cortex.run.input')" :error="action.error('input')" required>
              <UTextarea v-model="input" :rows="6" class="w-full" data-testid="cortex-run-input" />
            </UFormField>

            <div>
              <UButton type="submit" icon="i-lucide-play" :label="t('cortex.run.run')" :loading="action.busy.value" :disabled="selected === ''" data-testid="cortex-run" />
            </div>
          </UForm>
        </UCard>

        <UCard v-if="result" data-testid="cortex-run-result">
          <template #header>
            <h3 class="font-medium">{{ t('cortex.run.response') }}</h3>
          </template>
          <pre class="overflow-x-auto whitespace-pre-wrap rounded-md bg-elevated p-3 text-xs" data-testid="cortex-run-text">{{ result.text }}</pre>
          <div v-if="usage.length" class="mt-4">
            <h4 class="mb-2 text-sm font-semibold">{{ t('cortex.run.usage') }}</h4>
            <AtriumDetails :items="usage" data-testid="cortex-run-usage" />
          </div>
        </UCard>
      </div>
    </CortexLoad>
  </CortexPage>
</template>
