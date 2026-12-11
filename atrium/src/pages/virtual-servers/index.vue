<script setup lang="ts">
import type { TableColumn } from '@refactor-circus/atrium/ui'
import {
  canListAllOwners,
  cortexData,
  missingCount,
  ownerFromQuery,
  ownerLabel,
  ownerOfAgent,
  ownerParams,
  useCortexLoad,
  virtualServerPath,
  type CortexList,
  type CortexOwnerFilterValue,
  type CortexVirtualServer
} from '../../components/cortex'
import CortexLoad from '../../components/CortexLoad.vue'
import CortexOwnerCell from '../../components/CortexOwnerCell.vue'
import CortexOwnerFilter from '../../components/CortexOwnerFilter.vue'
import CortexPage from '../../components/CortexPage.vue'

/**
 * `cortex.virtual-servers`: the virtual MCP servers, a page at a time
 * (`virtual-servers.index?page=`), each with its owner, its published
 * instructions version, its entries and how many of them went stale
 * (`missing`, D-016). The owner filter is the virtual agents' (NEX-11) and
 * lives in the route query: none lists the unowned servers, `?owners=all`
 * every owner's (`all_owners=true`, offered when the settings summary's
 * `can_list_all_owners` is true) and `?owner_type=&owner_id=` one owner's.
 * A half-named pair, or an `owner_type` with `:`, shows an error and sends
 * nothing. Servers are deleted over HTTP and MCP only, so no row offers it.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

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

  return cortexData<CortexList<CortexVirtualServer>>(await cortex.GET('/virtual-servers', { params: { query: { page: page.value, ...ownerQuery.value } } }))
})

if (client) {
  void canListAllOwners(client).then((allowed) => {
    canListAll.value = allowed
  })
}

watch(() => [page.value, JSON.stringify(ownerQuery.value), named.value.invalid], () => void reload())

const servers = computed(() => data.value?.data ?? [])
const lastPage = computed(() => data.value?.meta?.last_page ?? 1)

const columns = computed<TableColumn<CortexVirtualServer>[]>(() => [
  { accessorKey: 'name', header: t('cortex.virtual_servers.name') },
  { accessorKey: 'slug', header: t('cortex.virtual_servers.slug') },
  { id: 'owner', header: t('cortex.owner.owner') },
  { id: 'instructions', header: t('cortex.virtual_servers.instructions') },
  { id: 'entries', header: t('cortex.virtual_servers.entries') },
  { id: 'actions', header: t('cortex.actions'), meta: { class: { th: 'text-right', td: 'text-right' } } }
])

/** A row's test key: the slug, with the owner for an owned server (slugs repeat across owners). */
function key(server: CortexVirtualServer): string {
  const owner = ownerOfAgent(server)

  return owner ? `${server.slug}@${ownerLabel(owner)}` : server.slug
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
</script>

<template>
  <CortexPage :title="t('cortex.virtual_servers.title')" :description="t('cortex.virtual_servers.description')" screen-key="cortex.virtual-servers">
    <template #actions>
      <UButton to="/cortex/virtual-servers/create" icon="i-lucide-plus" :label="t('cortex.virtual_servers.new')" data-testid="cortex-new-server" />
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
          <UEmpty
            v-if="servers.length === 0"
            icon="i-lucide-server-cog"
            :title="t('cortex.virtual_servers.empty')"
            variant="naked"
            role="status"
            data-testid="cortex-empty"
          />

          <UTable v-else :data="servers" :columns="columns" data-testid="cortex-virtual-servers">
            <template #name-cell="{ row }">
              <ULink :to="virtualServerPath(row.original.slug, ownerOfAgent(row.original))" class="font-medium hover:underline" :data-testid="`cortex-server-${key(row.original)}`">
                {{ row.original.name }}
              </ULink>
            </template>
            <template #slug-cell="{ row }">
              <code class="text-xs">{{ row.original.slug }}</code>
            </template>
            <template #owner-cell="{ row }">
              <CortexOwnerCell :agent="row.original" />
            </template>
            <template #instructions-cell="{ row }">
              {{ row.original.published_version ? `v${row.original.published_version}` : '—' }}
            </template>
            <template #entries-cell="{ row }">
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm">{{ t('cortex.virtual_servers.entry_count', { tools: row.original.tools.length, agents: row.original.virtual_agents.length + row.original.concrete_agents.length }) }}</span>
                <UBadge
                  v-if="missingCount(row.original) > 0"
                  color="warning"
                  variant="subtle"
                  icon="i-lucide-triangle-alert"
                  :label="t('cortex.virtual_servers.missing', { count: missingCount(row.original) })"
                  data-testid="cortex-server-missing"
                />
              </div>
            </template>
            <template #actions-cell="{ row }">
              <div class="flex justify-end gap-2">
                <UButton
                  size="xs"
                  variant="outline"
                  icon="i-lucide-pencil"
                  :to="virtualServerPath(row.original.slug, ownerOfAgent(row.original))"
                  :label="t('cortex.edit')"
                  :data-testid="`cortex-edit-${key(row.original)}`"
                />
                <UButton
                  size="xs"
                  color="neutral"
                  variant="outline"
                  icon="i-lucide-history"
                  :to="virtualServerPath(row.original.slug, ownerOfAgent(row.original), '/history')"
                  :label="t('cortex.virtual_servers.history')"
                  :data-testid="`cortex-history-${key(row.original)}`"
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
