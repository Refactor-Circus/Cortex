<script setup lang="ts">
import {
  cortexData,
  ownerFromQuery,
  ownerParams,
  useCortexAction,
  useCortexLoad,
  virtualRunPath,
  type CortexList,
  type CortexOne,
  type CortexVersion,
  type CortexVersionsApi,
  type CortexVirtualAgent
} from '../../components/cortex'
import CortexActionError from '../../components/CortexActionError.vue'
import CortexAgentForm from '../../components/CortexAgentForm.vue'
import CortexLoad from '../../components/CortexLoad.vue'
import CortexOwnerCell from '../../components/CortexOwnerCell.vue'
import CortexPage from '../../components/CortexPage.vue'
import CortexVersions from '../../components/CortexVersions.vue'

/**
 * `cortex.virtual-agent`: one virtual agent (`virtual-agents.show`). It edits
 * the agent (`virtual-agents.update`), lists its prompt versions, saves a new
 * one and publishes one (`virtual-agents.versions.*`), and deletes the agent
 * after a confirmation.
 *
 * An owned agent is named by its slug and the owner pair in the route query
 * (`?owner_type=&owner_id=`), which every call sends: in the query for GET
 * and DELETE, in the body for POST and PATCH. A half-named pair, or an
 * `owner_type` with `:`, shows an error and sends nothing.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const action = useCortexAction()

const slug = computed(() => String(route.params.slug))
const named = computed(() => ownerFromQuery(route.query))
const owner = computed(() => named.value.owner)

const { client, data: agent, pending, failed, status, reload } = useCortexLoad(async (cortex) => {
  if (named.value.invalid) {
    return null
  }

  return cortexData<CortexOne<CortexVirtualAgent>>(await cortex.GET('/virtual-agents/{agent}', { params: { path: { agent: slug.value }, query: ownerParams(owner.value) } })).data
})

/** The owner pair as a POST body, or no body for an unowned agent. */
const ownerBody = () => owner.value ? ownerParams(owner.value) : undefined

const versions: CortexVersionsApi = {
  list: async () => cortexData<CortexList<CortexVersion>>(await client!.GET('/virtual-agents/{agent}/versions', { params: { path: { agent: slug.value }, query: { per_page: 100, ...ownerParams(owner.value) } } })).data,
  store: async body => cortexData(await client!.POST('/virtual-agents/{agent}/versions', { params: { path: { agent: slug.value } }, body: { ...body, ...ownerParams(owner.value) } })),
  publish: async version => cortexData(await client!.POST('/virtual-agents/{agent}/versions/{version}/publish', { params: { path: { agent: slug.value, version: String(version) } }, body: ownerBody() }))
}

async function destroy(): Promise<void> {
  if (!client || !window.confirm(t('cortex.virtual_agents.confirm_delete'))) {
    return
  }

  if (await action.run(async () => cortexData(await client.DELETE('/virtual-agents/{agent}', { params: { path: { agent: slug.value }, query: ownerParams(owner.value) } })))) {
    await router.push('/cortex/virtual-agents')
  }
}
</script>

<template>
  <CortexPage
    :title="agent?.name ?? t('cortex.virtual_agents.title')"
    screen-key="cortex.virtual-agent"
    :record="slug"
    :back="{ to: '/cortex/virtual-agents', label: t('cortex.virtual_agents.title') }"
  >
    <template v-if="!named.invalid" #actions>
      <UButton variant="outline" icon="i-lucide-play" :to="virtualRunPath(slug, owner)" :label="t('cortex.run.run')" data-testid="cortex-run-agent" />
      <UButton color="error" variant="outline" icon="i-lucide-trash" :label="t('cortex.delete')" data-testid="cortex-delete-agent" @click="destroy" />
    </template>

    <UAlert
      v-if="named.invalid"
      color="error"
      variant="subtle"
      icon="i-lucide-circle-alert"
      :title="t('cortex.state.invalid_owner')"
      data-testid="cortex-invalid-owner"
    />

    <CortexLoad v-else :ready="!pending && agent !== null" :failed="failed" :status="status">
      <div class="flex flex-col gap-3">
        <p v-if="agent?.owner_type" class="flex items-center gap-2 text-sm text-muted" data-testid="cortex-agent-owner">
          {{ t('cortex.owner.owner') }}
          <CortexOwnerCell :agent="agent" />
        </p>
        <CortexActionError :forbidden="action.forbidden.value" :message="action.message.value" />
        <CortexAgentForm :agent="agent" @saved="reload" />
        <CortexVersions
          :api="versions"
          :live="agent?.instructions ?? null"
          :live-title="t('cortex.agent.prompt')"
          :published="agent?.published_version ?? null"
          @changed="reload"
        />
      </div>
    </CortexLoad>
  </CortexPage>
</template>
