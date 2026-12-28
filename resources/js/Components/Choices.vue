<script setup>
/** A group of radio buttons that are easy to press on a phone. */
import { useId } from 'vue';

defineProps({ label: String, options: Array, error: String, columns: Boolean });
const model = defineModel();
const name = useId();
</script>

<template>
    <fieldset>
        <legend class="mb-1 font-semibold">{{ label }}</legend>
        <div class="grid gap-2" :class="columns ? 'grid-cols-2' : ''">
            <label
                v-for="option in options"
                :key="option.value"
                class="flex min-h-12 cursor-pointer items-center gap-3 rounded-lg border bg-white px-3 py-2"
                :class="model === option.value ? 'border-accent ring-1 ring-accent' : 'border-edge'"
            >
                <input v-model="model" type="radio" :name="name" :value="option.value" class="size-5 shrink-0 accent-accent" />
                <span>
                    {{ option.label }}
                    <span v-if="option.help" class="block text-sm text-soft">{{ option.help }}</span>
                </span>
            </label>
        </div>
        <p v-if="error" class="mt-1 text-sm font-semibold text-danger">{{ error }}</p>
    </fieldset>
</template>
