<script setup lang="ts">
import {
  cortexData,
  ownerOfAgent,
  ownerParams,
  useCortex,
  type CortexList,
  type CortexVersionsApi,
  type CortexVirtualServer,
  type CortexVirtualServerVersion
} from './cortex'
import CortexVersions from './CortexVersions.vue'

/**
 * A virtual server's instructions versions (`virtual-servers.versions.*`):
 * the published text, the versions, a new version (published at once by
 * default) and publishing any version, an older one included (D-108). The
 * server resource carries only the published number, so the text in force
 * is the published version's content from the list. Every call names the
 * server by slug, with its owner pair for an owned server: in the query for
 * the list, in the body for a new version and a publish.
 */
const props = defineProps<{ server: CortexVirtualServer }>()

const emit = defineEmits<{ changed: [] }>()

const { t } = useI18n()
const client = useCortex()

const listed = shallowRef<CortexVirtualServerVersion[]>([])

const owner = computed(() => ownerOfAgent(props.server))

const live = computed(() => listed.value.find(version => version.version === props.server.published_version)?.content ?? null)

/** The owner pair as a POST body, or no body for an unowned server. */
const ownerBody = () => owner.value ? ownerParams(owner.value) : undefined

const api: CortexVersionsApi = {
  list: async () => {
    listed.value = cortexData<CortexList<CortexVirtualServerVersion>>(await client!.GET('/virtual-servers/{server}/versions', {
      params: { path: { server: props.server.slug }, query: { per_page: 100, ...ownerParams(owner.value) } }
    })).data

    return listed.value
  },
  store: async body => cortexData(await client!.POST('/virtual-servers/{server}/versions', {
    params: { path: { server: props.server.slug } },
    body: { ...body, ...ownerParams(owner.value) }
  })),
  publish: async version => cortexData(await client!.POST('/virtual-servers/{server}/versions/{version}/publish', {
    params: { path: { server: props.server.slug, version: String(version) } },
    body: ownerBody()
  }))
}
</script>

<template>
  <CortexVersions
    v-if="client"
    :api="api"
    :live="live"
    :live-title="t('cortex.virtual_servers.instructions')"
    :published="server.published_version"
    @changed="emit('changed')"
  />
</template>
