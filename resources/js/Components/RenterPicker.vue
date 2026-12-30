<script setup>
/** Choose a renter from the list, or add a new one on the spot. */
import Field from './Field.vue';

import SamePerson from './SamePerson.vue';

const props = defineProps({ form: Object, renters: Array, label: String });

function pick(id) {
    props.form.renter = id;
    props.form.new_name = '';
    props.form.new_phone = '';
}
</script>

<template>
    <div class="space-y-4">
        <Field :label="label" :error="form.errors.renter">
            <template #default="{ id }">
                <select :id="id" v-model="form.renter" class="field" required>
                    <option value="" disabled>{{ t('choose') }}</option>
                    <option value="new">＋ {{ t('new_renter') }}</option>
                    <option v-for="renter in renters" :key="renter.id" :value="renter.id">{{ renter.name }}{{ renter.phone ? ` · ${renter.phone}` : '' }}</option>
                </select>
            </template>
        </Field>
        <template v-if="form.renter === 'new'">
            <Field v-model="form.new_name" :label="t('name')" :error="form.errors.new_name" autocomplete="off" required />
            <Field v-model="form.new_phone" :label="t('phone')" :error="form.errors.new_phone" type="tel" autocomplete="off" placeholder="012 345 678" optional />
            <SamePerson :form="form" :phone="form.new_phone" :pick="pick" />
        </template>
    </div>
</template>
