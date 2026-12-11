<script setup lang="ts">
import { ownerLabel, ownerOfAgent } from './cortex'

/**
 * A virtual agent's owner as `{owner_type}:{owner_id}` (`workspace:12`), and
 * nothing for an unowned agent.
 */
const props = defineProps<{ agent: { owner_type?: string | null, owner_id?: string | null } }>()

const label = computed(() => ownerLabel(ownerOfAgent(props.agent)))
</script>

<template>
  <code v-if="label" class="text-xs" data-testid="cortex-owner">{{ label }}</code>
</template>
