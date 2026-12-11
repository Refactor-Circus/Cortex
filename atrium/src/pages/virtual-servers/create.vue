<script setup lang="ts">
import { ownerOfAgent, virtualServerPath, type CortexVirtualServer } from '../../components/cortex'
import CortexPage from '../../components/CortexPage.vue'
import CortexServerForm from '../../components/CortexServerForm.vue'

/**
 * `cortex.virtual-server-create`: a new virtual MCP server
 * (`virtual-servers.store`), then its own page, where its first instructions
 * version is added and published.
 */
const { t } = useI18n()
const router = useRouter()

function saved(server: CortexVirtualServer): void {
  void router.push(virtualServerPath(server.slug, ownerOfAgent(server)))
}
</script>

<template>
  <CortexPage
    :title="t('cortex.virtual_servers.new')"
    screen-key="cortex.virtual-server-create"
    :back="{ to: '/cortex/virtual-servers', label: t('cortex.virtual_servers.title') }"
  >
    <CortexServerForm :server="null" @saved="saved" />
  </CortexPage>
</template>
