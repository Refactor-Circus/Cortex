<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import {
  canListAllOwners,
  cortexData,
  ownerFromQuery,
  ownerLabel,
  ownerOfAgent,
  ownerParams,
  useCortexAction,
  useCortexLoad,
  virtualAgentPath,
  virtualRunPath,
  type CortexList,
  type CortexOwnerFilterValue,
  type CortexVirtualAgent
} from '../../components/cortex'
import CortexActionError from '../../components/CortexActionError.vue'
import CortexLoad from '../../components/CortexLoad.vue'
import CortexOwnerCell from '../../components/CortexOwnerCell.vue'
import CortexOwnerFilter from '../../components/CortexOwnerFilter.vue'
import CortexPage from '../../components/CortexPage.vue'

/**
 * `cortex.virtual-agents`: the virtual agents, a page at a time
 * (`virtual-agents.index?page=`), each with its owner, edit, run and delete.
 * The owner filter lives in the route query: none lists the unowned agents,
 * `?owners=all` every owner's (`all_owners=true`, offered when the settings
 * summary's `can_list_all_owners` is true) and `?owner_type=&owner_id=` one
 * owner's. A half-named pair, or an `owner_type` with `:`, shows an error and
 * sends nothing.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const action = useCortexAction()

const page = computed(() => Math.max(1, Number(route.query.page) || 1))
const named = computed(() => ownerFromQuery(route.query))

const filter = computed<CortexOwnerFilterValue>(() => named.value.owner
  ? { mode: 'owner', owner: named.value.owner }
  : route.query.owners === 'all' ? { mode: 'all' } : { mode: 'unowned' })

/** The owner parameters of the list request, by the filter. */
const ownerQuery = computed(() => filter.value.mode === 'owner'
  ? ownerParams(filter.value.owner)
  : filter.value.mode === 'all' ? { all_owners: 'true' } : {})

const canListAll = ref(false)

const { client, data, pending, failed, status, reload } = useCortexLoad(async (cortex) => {
  if (named.value.invalid) {
    return null
  }

  return cortexData<CortexList<CortexVirtualAgent>>(await cortex.GET('/virtual-agents', { params: { query: { page: page.value, ...ownerQuery.value } } }))
})

if (client) {
  void canListAllOwners(client).then((allowed) => {
    canListAll.value = allowed
  })
}

watch(() => [page.value, JSON.stringify(ownerQuery.value), named.value.invalid], () => void reload())

const agents = computed(() => data.value?.data ?? [])
const lastPage = computed(() => data.value?.meta?.last_page ?? 1)

const columns = computed<TableColumn<CortexVirtualAgent>[]>(() => [
  { accessorKey: 'name', header: t('cortex.agent.name') },
  { accessorKey: 'slug', header: t('cortex.agent.slug') },
  { id: 'owner', header: t('cortex.owner.owner') },
  { id: 'prompt', header: t('cortex.agent.prompt') },
  { id: 'provider', header: t('cortex.agent.provider') },
  { id: 'model', header: t('cortex.agent.model') },
  { id: 'actions', header: t('cortex.actions'), meta: { class: { th: 'text-right', td: 'text-right' } } }
])

/** A row's test key: the slug, with the owner for an owned agent (slugs repeat across owners). */
function key(agent: CortexVirtualAgent): string {
  const owner = ownerOfAgent(agent)

  return owner ? `${agent.slug}@${ownerLabel(owner)}` : agent.slug
}

function goTo(target: number): void {
  void router.push({ query: { ...route.query, page: target > 1 ? String(target) : undefined } })
}

function chooseFilter(value: CortexOwnerFilterValue): void {
  void router.push({
    query: {
      owners: value.mode === 'all' ? 'all' : undefined,
      owner_type: value.mode === 'owner' ? value.owner.owner_type : undefined,
      owner_id: value.mode === 'owner' ? value.owner.owner_id : undefined
    }
  })
}

async function destroy(agent: CortexVirtualAgent): Promise<void> {
  if (!client || !window.confirm(t('cortex.virtual_agents.confirm_delete'))) {
    return
  }

  const owner = ownerParams(ownerOfAgent(agent))

  if (await action.run(async () => cortexData(await client.DELETE('/virtual-agents/{agent}', { params: { path: { agent: agent.slug }, query: owner } })))) {
    await reload()
  }
}
</script>

<template>
  <CortexPage :title="t('cortex.virtual_agents.title')" screen-key="cortex.virtual-agents">
    <template #actions>
      <UButton to="/cortex/virtual-agents/create" icon="i-lucide-plus" :label="t('cortex.virtual_agents.new')" data-testid="cortex-new-agent" />
    </template>

    <div class="flex flex-col gap-4">
      <CortexOwnerFilter :model-value="filter" :can-list-all="canListAll" @update:model-value="chooseFilter" />

      <UAlert
        v-if="named.invalid"
        color="error"
        variant="subtle"
        icon="i-lucide-circle-alert"
        :title="t('cortex.state.invalid_owner')"
        data-testid="cortex-invalid-owner"
      />

      <CortexLoad v-else :ready="!pending" :failed="failed" :status="status">
        <div class="flex flex-col gap-4">
          <CortexActionError :forbidden="action.forbidden.value" :message="action.message.value" />

          <UEmpty
            v-if="agents.length === 0"
            icon="i-lucide-bot"
            :title="t('cortex.virtual_agents.empty')"
            variant="naked"
            role="status"
            data-testid="cortex-empty"
          />

          <UTable v-else :data="agents" :columns="columns" data-testid="cortex-virtual-agents">
            <template #name-cell="{ row }">
              <ULink :to="virtualAgentPath(row.original.slug, ownerOfAgent(row.original))" class="font-medium hover:underline" :data-testid="`cortex-agent-${key(row.original)}`">
                {{ row.original.name }}
              </ULink>
            </template>
            <template #slug-cell="{ row }">
              <code class="text-xs">{{ row.original.slug }}</code>
            </template>
            <template #owner-cell="{ row }">
              <CortexOwnerCell :agent="row.original" />
            </template>
            <template #prompt-cell="{ row }">
              {{ row.original.published_version ? `v${row.original.published_version}` : '—' }}
            </template>
            <template #provider-cell="{ row }">
              {{ row.original.provider ?? '—' }}
            </template>
            <template #model-cell="{ row }">
              {{ row.original.model ?? '—' }}
            </template>
            <template #actions-cell="{ row }">
              <div class="flex justify-end gap-2">
                <UButton
                  size="xs"
                  variant="outline"
                  icon="i-lucide-pencil"
                  :to="virtualAgentPath(row.original.slug, ownerOfAgent(row.original))"
                  :label="t('cortex.edit')"
                  :data-testid="`cortex-edit-${key(row.original)}`"
                />
                <UButton
                  size="xs"
                  variant="outline"
                  icon="i-lucide-play"
                  :to="virtualRunPath(row.original.slug, ownerOfAgent(row.original))"
                  :label="t('cortex.run.run')"
                  :data-testid="`cortex-run-${key(row.original)}`"
                />
                <UButton
                  size="xs"
                  color="error"
                  variant="outline"
                  icon="i-lucide-trash"
                  :label="t('cortex.delete')"
                  :data-testid="`cortex-delete-${key(row.original)}`"
                  @click="destroy(row.original)"
                />
              </div>
            </template>
          </UTable>

          <div v-if="lastPage > 1" class="flex items-center gap-2" data-testid="cortex-pages">
            <UButton size="xs" variant="outline" icon="i-lucide-chevron-left" :disabled="page <= 1" :aria-label="t('cortex.previous')" data-testid="cortex-previous" @click="goTo(page - 1)" />
            <span class="text-sm text-muted">{{ t('cortex.page', { page, last: lastPage }) }}</span>
            <UButton size="xs" variant="outline" icon="i-lucide-chevron-right" :disabled="page >= lastPage" :aria-label="t('cortex.next')" data-testid="cortex-next" @click="goTo(page + 1)" />
          </div>
        </div>
      </CortexLoad>
    </div>
  </CortexPage>
</template>
