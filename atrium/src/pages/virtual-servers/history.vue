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
import CortexPage from '../../components/CortexPage.vue'

/**
 * `cortex.virtual-server-history`: the history of one virtual MCP server.
 * Keen serves every package's history and renders it: its `keen.history`
 * section joins every screen, and on this one, whose manifest entry names
 * the server model as its subject (`cortex.virtual-server`), Atrium sends
 * the server's morph type, so the section lists the entries about the
 * record, the server's id. The page loads the server (with the owner pair
 * of the route query, as its detail page does) to know that id; reading the
 * history follows the server's `view` rule (NEX-11 D-018).
 */
const { t } = useI18n()
const route = useRoute()

const slug = computed(() => String(route.params.slug))
const named = computed(() => ownerFromQuery(route.query))
const owner = computed(() => named.value.owner)

const { data: server, pending, failed, status } = useCortexLoad(async (cortex) => {
  if (named.value.invalid) {
    return null
  }

  return cortexData<CortexOne<CortexVirtualServer>>(await cortex.GET('/virtual-servers/{server}', { params: { path: { server: slug.value }, query: ownerParams(owner.value) } })).data
})
</script>

<template>
  <CortexPage
    :title="server ? t('cortex.virtual_servers.history_title', { server: server.name }) : t('cortex.virtual_servers.history')"
    screen-key="cortex.virtual-server-history"
    :record="server?.id ?? null"
    :back="{ to: virtualServerPath(slug, owner), label: server?.name ?? t('cortex.virtual_servers.title') }"
  >
    <UAlert
      v-if="named.invalid"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t('cortex.state.invalid_owner')"
      data-testid="cortex-invalid-owner"
    />

    <CortexLoad v-else :ready="!pending && server !== null" :failed="failed" :status="status">
      <p class="text-sm text-muted" data-testid="cortex-server-history-hint">{{ t('cortex.virtual_servers.history_hint') }}</p>
    </CortexLoad>
  </CortexPage>
</template>
