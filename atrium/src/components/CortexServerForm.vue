<script setup lang="ts">
import {
  cortexData,
  ownerOfAgent,
  ownerParams,
  untypedBody,
  useCortex,
  useCortexAction,
  VIRTUAL_SERVER_LISTS,
  type CortexConcreteAgent,
  type CortexList,
  type CortexOne,
  type CortexPickerTool,
  type CortexTool,
  type CortexVirtualAgent,
  type CortexVirtualServer
} from './cortex'
import CortexActionError from './CortexActionError.vue'
import CortexToolPicker from './CortexToolPicker.vue'

/**
 * A virtual MCP server's form: `virtual-servers.store` for a new server,
 * `virtual-servers.update` for `server`. It picks the three lists the server
 * exposes: registered tools (`tools.index`), virtual agents
 * (`virtual-agents.index`: the unowned ones, and the owner's for an owned
 * server) and concrete agents (`concrete-agents.index`); an option list the
 * user may not read is left empty, and an entry the server already lists
 * stays shown so saving never silently drops it.
 *
 * Stale entries (`missing`, D-016) are named above the lists, and a stale
 * tool or concrete agent stays checked with a "(missing)" marker, so
 * unchecking it and saving removes it (Cortex refuses to save it again).
 * Deleted virtual agents are named by id only: they are no longer listed.
 *
 * An owned server is updated with its owner pair in the body (a lookup key
 * only). A new server is always unowned, as a new virtual agent is.
 */
const props = defineProps<{ server: CortexVirtualServer | null }>()

const emit = defineEmits<{ saved: [server: CortexVirtualServer] }>()

const { t } = useI18n()
const client = useCortex()
const action = useCortexAction()

const tools = shallowRef<CortexTool[]>([])
const agents = shallowRef<CortexVirtualAgent[]>([])
const concreteAgents = shallowRef<CortexConcreteAgent[]>([])

function fresh() {
  return {
    name: props.server?.name ?? '',
    slug: '',
    description: props.server?.description ?? '',
    tools: [...(props.server?.tools ?? [])],
    virtual_agents: [...(props.server?.virtual_agents ?? [])],
    concrete_agents: [...(props.server?.concrete_agents ?? [])]
  }
}

const form = reactive(fresh())

watch(() => props.server, () => Object.assign(form, fresh()))

const missing = computed(() => props.server?.missing ?? { tools: [], virtual_agents: [], concrete_agents: [] })

/** The lists with stale entries, for the summary above the form. */
const staleLists = computed(() => VIRTUAL_SERVER_LISTS.filter(list => missing.value[list].length > 0))

/** Each list's name, for the summary. */
const listLabels = computed(() => ({
  tools: t('cortex.virtual_servers.tools'),
  virtual_agents: t('cortex.virtual_servers.virtual_agents'),
  concrete_agents: t('cortex.virtual_servers.concrete_agents')
}))

/** An entry's label: its name, marked when it went stale. */
function label(list: 'tools' | 'concrete_agents', entry: string): string {
  return missing.value[list].includes(entry) ? t('cortex.virtual_servers.missing_marker', { entry }) : entry
}

/** The registered tools, then any the server lists that are not among them (stale ones marked). */
const pickerTools = computed<CortexPickerTool[]>(() => {
  const registered = tools.value.map(tool => ({ name: tool.name, label: label('tools', tool.name), tags: tool.tags }))
  const known = new Set(registered.map(tool => tool.name))
  const listed = (props.server?.tools ?? []).filter(name => !known.has(name)).map(name => ({ name, label: label('tools', name), tags: [] }))

  return [...registered, ...listed]
})

/** The reachable virtual agents by slug (the owner's first), then any the server lists that are not among them. */
const agentOptions = computed(() => {
  const options = new Map<string, string>()

  for (const agent of agents.value) {
    if (!options.has(agent.slug)) {
      options.set(agent.slug, agent.name)
    }
  }

  for (const slug of props.server?.virtual_agents ?? []) {
    if (!options.has(slug)) {
      options.set(slug, slug)
    }
  }

  return [...options].map(([slug, name]) => ({ slug, name }))
})

/** The registered concrete agents, then any the server lists that are not among them (stale ones marked). */
const concreteOptions = computed(() => [...new Set([
  ...concreteAgents.value.map(agent => agent.name),
  ...(props.server?.concrete_agents ?? [])
])].map(name => ({ name, label: label('concrete_agents', name) })))

/** Checks or unchecks `value` in `list`, appending a newly checked entry. */
function toggle(list: string[], value: string, checked: boolean | 'indeterminate'): void {
  const index = list.indexOf(value)

  if (checked === true && index === -1) {
    list.push(value)
  } else if (checked !== true && index !== -1) {
    list.splice(index, 1)
  }
}

async function loadOptions(): Promise<void> {
  if (!client) {
    return
  }

  const owner = ownerOfAgent(props.server)

  const [toolList, agentList, concreteList, ownerAgentList] = await Promise.allSettled([
    client.GET('/tools').then(result => cortexData<CortexList<CortexTool>>(result).data),
    client.GET('/virtual-agents', { params: { query: { per_page: 100 } } }).then(result => cortexData<CortexList<CortexVirtualAgent>>(result).data),
    client.GET('/concrete-agents').then(result => cortexData<CortexList<CortexConcreteAgent>>(result).data),
    owner
      ? client.GET('/virtual-agents', { params: { query: { per_page: 100, ...ownerParams(owner) } } }).then(result => cortexData<CortexList<CortexVirtualAgent>>(result).data)
      : Promise.resolve([])
  ])

  tools.value = toolList.status === 'fulfilled' ? toolList.value : []
  agents.value = [
    ...(ownerAgentList.status === 'fulfilled' ? ownerAgentList.value : []),
    ...(agentList.status === 'fulfilled' ? agentList.value : [])
  ]
  concreteAgents.value = concreteList.status === 'fulfilled' ? concreteList.value : []
}

/** The form as Cortex validates it: a blank description as none. */
function payload() {
  return {
    name: form.name,
    ...(props.server ? {} : { slug: form.slug }),
    description: form.description === '' ? null : form.description,
    tools: form.tools,
    virtual_agents: form.virtual_agents,
    concrete_agents: form.concrete_agents
  }
}

async function save(): Promise<void> {
  if (!client) {
    return
  }

  let saved: CortexVirtualServer | null = null
  const server = props.server

  const ok = await action.run(async () => {
    const result = server
      ? await client.PATCH('/virtual-servers/{server}', { params: { path: { server: server.slug } }, body: untypedBody({ ...payload(), ...ownerParams(ownerOfAgent(server)) }) })
      : await client.POST('/virtual-servers', { body: untypedBody(payload()) })

    saved = cortexData<CortexOne<CortexVirtualServer>>(result).data
  })

  if (ok && saved) {
    emit('saved', saved)
  }
}

void loadOptions()
</script>

<template>
  <UCard>
    <UForm class="flex flex-col gap-4" data-testid="cortex-server-form" @submit="save">
      <CortexActionError :forbidden="action.forbidden.value" :message="action.message.value" />

      <UAlert
        v-if="staleLists.length"
        color="warning"
        variant="subtle"
        icon="i-lucide-triangle-alert"
        :title="t('cortex.virtual_servers.missing_title')"
        data-testid="cortex-server-missing"
      >
        <template #description>
          <p v-for="list in staleLists" :key="list" :data-testid="`cortex-missing-${list}`">
            {{ t('cortex.virtual_servers.missing_list', { list: listLabels[list], entries: missing[list].join(', ') }) }}
          </p>
          <p class="mt-1">{{ t('cortex.virtual_servers.missing_hint') }}</p>
        </template>
      </UAlert>

      <UFormField :label="t('cortex.virtual_servers.name')" :error="action.error('name')" required>
        <UInput v-model="form.name" class="w-full" data-testid="cortex-server-name" />
      </UFormField>

      <UFormField v-if="!server" :label="t('cortex.virtual_servers.slug')" :hint="t('cortex.virtual_servers.slug_hint')" :error="action.error('slug')" required>
        <UInput v-model="form.slug" class="w-full" data-testid="cortex-server-slug" />
      </UFormField>

      <UFormField :label="t('cortex.virtual_servers.description_field')" :error="action.error('description')">
        <UTextarea v-model="form.description" class="w-full" data-testid="cortex-server-description" />
      </UFormField>

      <UFormField :label="t('cortex.virtual_servers.tools')" :error="action.error('tools')">
        <div data-testid="cortex-server-tools">
          <CortexToolPicker v-model="form.tools" :tools="pickerTools" id-prefix="cortex-server-tool-" />
        </div>
      </UFormField>

      <UFormField :label="t('cortex.virtual_servers.virtual_agents')" :error="action.error('virtual_agents')">
        <div class="flex flex-col gap-2" data-testid="cortex-server-agents">
          <UCheckbox
            v-for="option in agentOptions"
            :key="option.slug"
            :model-value="form.virtual_agents.includes(option.slug)"
            :label="option.name"
            :data-testid="`cortex-server-agent-${option.slug}`"
            @update:model-value="toggle(form.virtual_agents, option.slug, $event)"
          />
        </div>
      </UFormField>

      <UFormField :label="t('cortex.virtual_servers.concrete_agents')" :error="action.error('concrete_agents')">
        <div class="flex flex-col gap-2" data-testid="cortex-server-concrete-agents">
          <UCheckbox
            v-for="option in concreteOptions"
            :key="option.name"
            :model-value="form.concrete_agents.includes(option.name)"
            :label="option.label"
            :data-testid="`cortex-server-concrete-${option.name}`"
            @update:model-value="toggle(form.concrete_agents, option.name, $event)"
          />
        </div>
      </UFormField>

      <div class="flex items-center gap-2">
        <UButton type="submit" icon="i-lucide-check" :label="t('cortex.virtual_servers.save')" :loading="action.busy.value" data-testid="cortex-save-server" />
        <UButton to="/cortex/virtual-servers" color="neutral" variant="ghost" :label="t('cortex.virtual_servers.cancel')" />
      </div>
    </UForm>
  </UCard>
</template>
