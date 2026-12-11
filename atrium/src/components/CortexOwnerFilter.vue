<script setup lang="ts">
import type { CortexOwnerFilterValue } from './cortex'

/**
 * The owner filter of the virtual-agent list: "Unowned" (the default),
 * "Any owner" (only when `canListAll`, the settings summary's
 * `can_list_all_owners`) and a specific owner, named by two required text
 * inputs. Choosing "Unowned" or "Any owner" applies at once; a specific
 * owner applies when both inputs are filled and the form is sent.
 */
const props = defineProps<{ modelValue: CortexOwnerFilterValue, canListAll: boolean }>()

const emit = defineEmits<{ 'update:modelValue': [value: CortexOwnerFilterValue] }>()

const { t } = useI18n()

const mode = ref<CortexOwnerFilterValue['mode']>(props.modelValue.mode)
const ownerType = ref(props.modelValue.mode === 'owner' ? props.modelValue.owner.owner_type : '')
const ownerId = ref(props.modelValue.mode === 'owner' ? props.modelValue.owner.owner_id : '')

watch(() => props.modelValue, (value) => {
  mode.value = value.mode
  if (value.mode === 'owner') {
    ownerType.value = value.owner.owner_type
    ownerId.value = value.owner.owner_id
  }
})

const items = computed(() => [
  { label: t('cortex.owner.unowned'), value: 'unowned' },
  ...(props.canListAll || mode.value === 'all' ? [{ label: t('cortex.owner.any'), value: 'all' }] : []),
  { label: t('cortex.owner.specific'), value: 'owner' }
])

const complete = computed(() => ownerType.value.trim() !== '' && ownerId.value.trim() !== '' && !ownerType.value.includes(':'))

function choose(value: unknown): void {
  mode.value = value === 'all' || value === 'owner' ? value : 'unowned'

  if (mode.value === 'unowned' || mode.value === 'all') {
    emit('update:modelValue', { mode: mode.value })
  }
}

function apply(): void {
  if (complete.value) {
    emit('update:modelValue', { mode: 'owner', owner: { owner_type: ownerType.value.trim(), owner_id: ownerId.value.trim() } })
  }
}
</script>

<template>
  <UForm class="flex flex-wrap items-end gap-2" data-testid="cortex-owner-filter" @submit="apply">
    <UFormField :label="t('cortex.owner.filter')">
      <USelect :model-value="mode" :items="items" class="w-48" data-testid="cortex-owner-mode" @update:model-value="choose" />
    </UFormField>
    <template v-if="mode === 'owner'">
      <UFormField :label="t('cortex.owner.type')" required>
        <UInput v-model="ownerType" data-testid="cortex-owner-type" />
      </UFormField>
      <UFormField :label="t('cortex.owner.id')" required>
        <UInput v-model="ownerId" data-testid="cortex-owner-id" />
      </UFormField>
      <UButton type="submit" icon="i-lucide-filter" :label="t('cortex.owner.apply')" :disabled="!complete" data-testid="cortex-owner-apply" />
    </template>
  </UForm>
</template>
