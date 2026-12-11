import { ref, shallowRef } from 'vue'
import type { components } from '../../../client/src/schema'
import { AtriumIntegrationError, useAtriumIntegration, type AtriumIntegrationClient } from '@refactor-circus/atrium'
import { atriumStatus } from '@refactor-circus/atrium'

/*
 * Shared pieces of the Cortex pages: the payload types, the client, a loader
 * and a mutation runner.
 *
 * The types come from the package's generated `client/src/schema.d.ts` where it is right.
 * Scramble types some of Cortex's resources loosely (lists and booleans as
 * `string`, the tool-picker bodies as no body at all), so those are declared
 * here as Cortex's resources build them; the gaps are Cortex's to fix in its
 * `schema()` declarations.
 */

type Schemas = components['schemas']

export type CortexClient = AtriumIntegrationClient<'cortex'>

export type CortexVirtualAgent = Schemas['VirtualAgentResource']
export type CortexAgentReference = Schemas['AgentReferenceResource']
export type CortexConcreteAgentOverride = Schemas['ConcreteAgentOverrideResource']
export type CortexToolDescription = Schemas['ToolDescriptionResource']
export type CortexServerInstruction = Schemas['McpInstructionResource']
export type CortexAgentRun = Schemas['AgentRunResource']
export type CortexVirtualServerVersion = Schemas['VirtualServerVersionResource']

/** A version of a versioned text: a virtual agent's prompt, or an override. */
export interface CortexVersion {
  version: number
  content: string
  created_at: string | null
}

/** `ConcreteAgentResource` (the schema types its lists and booleans as `string`). */
export interface CortexConcreteAgent {
  name: string
  overridable: boolean
  tools_overridable: boolean
  instructions: string
  tools: string[]
  default_instructions?: string | null
  default_tools: string[]
  published_version: number | null
  tools_overridden: boolean
}

/** `ToolResource` (the schema types `schema` and `tags` as `string`). */
export interface CortexTool {
  name: string
  description: string
  schema: Record<string, unknown>
  tags: string[]
}

/** `McpServerResource` (the schema leaves out its tool report). */
export interface CortexServer {
  name: string
  instructions: string
  tools: string[]
  tools_overridden: boolean
  missing_tools: string[]
  ambiguous_tools: string[]
}

/** The three lists of a virtual server, by their input and resource keys. */
export const VIRTUAL_SERVER_LISTS = ['tools', 'virtual_agents', 'concrete_agents'] as const

export type CortexVirtualServerList = typeof VIRTUAL_SERVER_LISTS[number]

/**
 * The stale entries of a virtual server, per list (D-016): tools no longer
 * offered to agents, virtual agents deleted since (by id, the only trace
 * left of them) and concrete agents no longer registered. Always present,
 * each list empty when nothing is stale.
 */
export type CortexVirtualServerMissing = Record<CortexVirtualServerList, string[]>

/** `VirtualServerResource` (the schema types its lists and `missing` as `string`). */
export interface CortexVirtualServer {
  id: string
  name: string
  slug: string
  owner_type: string | null
  owner_id: string | null
  description: string | null
  published_version: number | null
  tools: string[]
  virtual_agents: string[]
  concrete_agents: string[]
  missing: CortexVirtualServerMissing
  created_at: string | null
  updated_at: string | null
}

/** How many stale entries a virtual server has, across its three lists. */
export function missingCount(server: Pick<CortexVirtualServer, 'missing'>): number {
  return VIRTUAL_SERVER_LISTS.reduce((count, list) => count + (server.missing[list]?.length ?? 0), 0)
}

/**
 * A virtual server's page (`suffix` '' for its detail, `/history` for its
 * history), its owner pair in the query so links to owned servers are stable.
 */
export function virtualServerPath(slug: string, owner: CortexOwner | null, suffix: '' | '/history' = ''): string {
  return `/cortex/virtual-servers/${encodeURIComponent(slug)}${suffix}${ownerSearch(owner)}`
}

/** One entry of `providers.index` (the schema types the list as `string`). */
export interface CortexProvider {
  name: string
  models: string[]
  default_model: string | null
}

/** `SettingsSummaryResource` (the schema types every field as `string`). */
export interface CortexSettingsSummary {
  providers: { name: string, models: string[] }[]
  tool_count: number
  agent_count: number
  server_count: number
  cache_enabled: boolean
  can_list_all_owners: boolean
}

/** The owner of an owned virtual agent: its morph type and key. */
export interface CortexOwner {
  owner_type: string
  owner_id: string
}

/**
 * Which virtual agents a list shows: the unowned ones (the default), every
 * owner's (`all_owners=true`, for callers the settings summary allows) or
 * one owner's.
 */
export type CortexOwnerFilterValue =
  | { mode: 'unowned' }
  | { mode: 'all' }
  | { mode: 'owner', owner: CortexOwner }

/**
 * The owner pair of a route query (`?owner_type=&owner_id=`): `owner` is null
 * when neither is given, and `invalid` is true when only one is, when either
 * is repeated, or when `owner_type` contains `:` (Cortex refuses those, so
 * the page sends nothing and shows an error instead).
 */
export function ownerFromQuery(query: Record<string, unknown>): { owner: CortexOwner | null, invalid: boolean } {
  const type = query.owner_type
  const id = query.owner_id
  const blank = (value: unknown) => value === undefined || value === null || value === ''

  if (blank(type) && blank(id)) {
    return { owner: null, invalid: false }
  }

  if (typeof type !== 'string' || typeof id !== 'string' || type === '' || id === '' || type.includes(':')) {
    return { owner: null, invalid: true }
  }

  return { owner: { owner_type: type, owner_id: id }, invalid: false }
}

/** The owner pair as query or body parameters, or nothing for an unowned agent. */
export function ownerParams(owner: CortexOwner | null): Partial<CortexOwner> {
  return owner ? { owner_type: owner.owner_type, owner_id: owner.owner_id } : {}
}

/** The owner of a resource that may carry `owner_type` and `owner_id`, or null when it has none. */
export function ownerOfAgent(agent: { owner_type?: string | null, owner_id?: string | null } | null | undefined): CortexOwner | null {
  return agent?.owner_type && agent.owner_id ? { owner_type: agent.owner_type, owner_id: agent.owner_id } : null
}

/** How an owner reads in a cell or beside a name: `workspace:12`, blank when unowned. */
export function ownerLabel(owner: CortexOwner | null): string {
  return owner ? `${owner.owner_type}:${owner.owner_id}` : ''
}

/** The query string of an owner pair, with its `?`, or '' when unowned. */
export function ownerSearch(owner: CortexOwner | null): string {
  return owner ? `?${new URLSearchParams(ownerParams(owner)).toString()}` : ''
}

/** A virtual agent's detail page, its owner pair in the query so links to owned agents are stable. */
export function virtualAgentPath(slug: string, owner: CortexOwner | null): string {
  return `/cortex/virtual-agents/${encodeURIComponent(slug)}${ownerSearch(owner)}`
}

/** The run page with a virtual agent preselected (`?agent=virtual:{slug}`, plus its owner pair). */
export function virtualRunPath(slug: string, owner: CortexOwner | null): string {
  return `/cortex/run?${new URLSearchParams({ agent: `virtual:${slug}`, ...ownerParams(owner) }).toString()}`
}

/**
 * Whether the caller may list virtual agents across owners
 * (`settings-summary.show`'s `can_list_all_owners`); false when the summary
 * cannot be read.
 */
export async function canListAllOwners(client: CortexClient): Promise<boolean> {
  try {
    return cortexData<CortexOne<CortexSettingsSummary>>(await client.GET('/settings-summary')).data.can_list_all_owners === true
  } catch {
    return false
  }
}

/**
 * The owner parameters of a virtual-agent list, search or picker request:
 * the page's owner pair when it has one, else `all_owners=true` when the
 * caller may list across owners, else none (the unowned agents).
 */
export async function listOwnerParams(client: CortexClient, owner: CortexOwner | null): Promise<Partial<CortexOwner> & { all_owners?: string }> {
  if (owner) {
    return ownerParams(owner)
  }

  return await canListAllOwners(client) ? { all_owners: 'true' } : {}
}

/** `RedirectDomainResource` (the schema types its lists as `string`). */
export interface CortexRedirectDomain {
  id: string
  domain: string
  owner_type: string | null
  owner_id: string | null
  created_at: string | null
  updated_at: string | null
}

/** A JSON:API-style list, with Laravel's paginator `meta` when it pages. */
export interface CortexList<T> {
  data: T[]
  meta?: { current_page?: number, last_page?: number }
}

/** One record under `data`. */
export interface CortexOne<T> {
  data: T
}

/**
 * The routes of one versioned text, for <CortexVersions>: its versions, a new
 * version, publishing one, and removing the override (back to the code's).
 */
export interface CortexVersionsApi {
  list: () => Promise<CortexVersion[]>
  store: (body: { content: string, publish: boolean }) => Promise<unknown>
  publish: (version: number) => Promise<unknown>
  destroy?: () => Promise<unknown>
}

/** A checkbox of the tool picker. */
export interface CortexPickerTool {
  name: string
  label: string
  tags: string[]
}

/**
 * The Cortex client, signed by the app's auth adapter; null while the
 * integration is not active (the page then shows as unavailable).
 */
export function useCortex(): CortexClient | null {
  return useAtriumIntegration('cortex').client
}

/**
 * The data of an `openapi-fetch` answer as `T`, or an `AtriumIntegrationError`
 * carrying its status and body. For the answers the vendored schema types
 * loosely, the page names the shape Cortex really sends.
 */
export function cortexData<T>(result: { data?: unknown, error?: unknown, response: Response }): T {
  if (!result.response.ok) {
    throw new AtriumIntegrationError(result.response.status, result.error)
  }

  return result.data as T
}

/**
 * A request body the vendored schema does not type (Scramble documents the
 * tool-picker routes without one), sent as Cortex validates it.
 */
export function untypedBody<T>(body: T): never {
  return body as never
}

/**
 * Loads a page's data from Cortex, and again on `reload()`. `pending` is true
 * only while there is nothing to show yet, so a reload keeps the page (and
 * its forms) mounted. `status` is the HTTP status of a failed load (403
 * shows no access, 404 not found).
 */
export function useCortexLoad<T>(load: (client: CortexClient) => Promise<T>) {
  const client = useCortex()
  const data = shallowRef<T | null>(null)
  const pending = ref(true)
  const failed = ref(false)
  const status = ref<number | null>(null)

  async function reload(): Promise<void> {
    if (!client) {
      pending.value = false
      return
    }

    pending.value = data.value === null

    try {
      data.value = await load(client)
      failed.value = false
      status.value = null
    } catch (error) {
      failed.value = true
      status.value = atriumStatus(error)
    } finally {
      pending.value = false
    }
  }

  void reload()

  return { client, data, pending, failed, status, reload }
}

/**
 * Runs a mutation against Cortex. A 422 fills `errors` (by field), a 403 sets
 * `forbidden`, and any other failure sets `message`; `run()` resolves whether
 * the mutation succeeded, so the page reloads only then.
 */
export function useCortexAction() {
  const errors = ref<Record<string, string[]>>({})
  const message = ref<string | null>(null)
  const forbidden = ref(false)
  const busy = ref(false)

  async function run(action: () => Promise<unknown>): Promise<boolean> {
    busy.value = true
    errors.value = {}
    message.value = null
    forbidden.value = false

    try {
      await action()
      return true
    } catch (error) {
      const status = atriumStatus(error)
      const body = (error instanceof AtriumIntegrationError ? error.body : null) as { message?: unknown, errors?: Record<string, string[]> } | null

      if (status === 403) {
        forbidden.value = true
      } else if (status === 422 && body?.errors) {
        errors.value = body.errors
      } else {
        message.value = typeof body?.message === 'string' ? body.message : error instanceof Error ? error.message : String(error)
      }

      return false
    } finally {
      busy.value = false
    }
  }

  /** The first error of `field`, or of any of its entries (`tools.*`). */
  function error(field: string): string | undefined {
    const own = errors.value[field]?.[0]

    if (own) {
      return own
    }

    const entry = Object.keys(errors.value).find(key => key.startsWith(`${field}.`))

    return entry ? errors.value[entry]?.[0] : undefined
  }

  return { errors, message, forbidden, busy, run, error }
}
