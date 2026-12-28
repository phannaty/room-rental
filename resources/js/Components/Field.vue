<script setup>
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps({ label: String, error: String, help: String, optional: Boolean });
const model = defineModel();
const id = useId();
</script>

<template>
    <div>
        <label :for="id" class="mb-1 block font-semibold">
            {{ label }} <span v-if="optional" class="font-normal text-soft">({{ t('optional') }})</span>
        </label>
        <slot :id="id">
            <input
                :id="id"
                v-model="model"
                class="field"
                :aria-invalid="!!error"
                :aria-describedby="error || help ? `${id}-note` : undefined"
                v-bind="$attrs"
            />
        </slot>
        <p v-if="error" :id="`${id}-note`" class="mt-1 text-sm font-semibold text-danger">{{ error }}</p>
        <p v-else-if="help" :id="`${id}-note`" class="mt-1 text-sm text-soft">{{ help }}</p>
    </div>
</template>
