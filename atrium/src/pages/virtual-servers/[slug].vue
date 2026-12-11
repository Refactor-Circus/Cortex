<script setup lang="ts">
import {
  cortexData,
  ownerFromQuery,
  ownerParams,
  useCortexLoad,
  virtualServerPath,
  type CortexOne,
  type CortexVirtualServer
} from '../../components/cortex'
import CortexLoad from '../../components/CortexLoad.vue'
import CortexOwnerCell from '../../components/CortexOwnerCell.vue'
import CortexPage from '../../components/CortexPage.vue'
import CortexServerForm from '../../components/CortexServerForm.vue'
import CortexServerVersions from '../../components/CortexServerVersions.vue'

/**
 * `cortex.virtual-server`: one virtual MCP server (`virtual-servers.show`).
 * It shows the id MCP clients connect with, edits the server and its three
 * lists with their stale entries marked (`virtual-servers.update`), and
 * lists, adds and publishes its instructions versions
 * (`virtual-servers.versions.*`), and links to its history. Deleting a
 * server is left to HTTP and MCP.
 *
 * An owned server is named by its slug and the owner pair in the route
 * query (`?owner_type=&owner_id=`), which every call sends: in the query for
 * GET, in the body for POST and PATCH. A half-named pair, or an
 * `owner_type` with `:`, shows an error and sends nothing.
 */
const { t } = useI18n()
const route = useRoute()

const slug = computed(() => String(route.params.slug))
const named = computed(() => ownerFromQuery(route.query))
const owner = computed(() => named.value.owner)

const { data: server, pending, failed, status, reload } = useCortexLoad(async (cortex) => {
  if (named.value.invalid) {
    return null
  }

  return cortexData<CortexOne<CortexVirtualServer>>(await cortex.GET('/virtual-servers/{server}', { params: { path: { server: slug.value }, query: ownerParams(owner.value) } })).data
})
</script>

<template>
  <CortexPage
    :title="server?.name ?? t('cortex.virtual_servers.title')"
    screen-key="cortex.virtual-server"
    :record="slug"
    :back="{ to: '/cortex/virtual-servers', label: t('cortex.virtual_servers.title') }"
  >
    <template v-if="!named.invalid" #actions>
      <UButton
        color="neutral"
        variant="outline"
        icon="i-lucide-history"
        :to="virtualServerPath(slug, owner, '/history')"
        :label="t('cortex.virtual_servers.history')"
        data-testid="cortex-server-history"
      />
    </template>

    <UAlert
      v-if="named.invalid"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t('cortex.state.invalid_owner')"
      data-testid="cortex-invalid-owner"
    />

    <CortexLoad v-else :ready="!pending && server !== null" :failed="failed" :status="status">
      <div v-if="server" class="flex flex-col gap-3">
        <p v-if="server.owner_type" class="flex items-center gap-2 text-sm text-muted" data-testid="cortex-server-owner">
          {{ t('cortex.owner.owner') }}
          <CortexOwnerCell :agent="server" />
        </p>
        <p class="flex flex-wrap items-center gap-2 text-sm text-muted" data-testid="cortex-server-id">
          {{ t('cortex.virtual_servers.id') }}
          <code class="text-xs">{{ server.id }}</code>
          <span>{{ t('cortex.virtual_servers.id_hint') }}</span>
        </p>
        <CortexServerForm :server="server" @saved="reload" />
        <CortexServerVersions :server="server" @changed="reload" />
      </div>
    </CortexLoad>
  </CortexPage>
</template>
