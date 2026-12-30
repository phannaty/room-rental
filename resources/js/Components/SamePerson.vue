<script setup>
/** The phone number is already in the list. Ask, because families often share one phone. */
import { Link, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

// With "pick", choosing a person fills in the form. Without it, it opens their page.
const props = defineProps({ form: Object, phone: String, pick: Function });
const page = usePage();
const people = computed(() => (props.form.errors.different_person ? (page.props.same_renters ?? []) : []));

// Another number needs a new answer.
watch(
    () => props.phone,
    () => {
        props.form.different_person = false;
        props.form.clearErrors('different_person');
    },
);
</script>

<template>
    <div v-if="form.errors.different_person" role="alert" class="space-y-3 rounded-lg bg-repair-wash p-4">
        <p class="font-semibold text-repair">{{ form.errors.different_person }}</p>
        <ul class="space-y-3">
            <li v-for="person in people" :key="person.id">
                <strong class="block">{{ person.name }}</strong>
                <span class="mb-2 block text-sm">{{ person.rooms.join(', ') || t('no_room_now') }}</span>
                <button v-if="pick" type="button" class="btn-quiet" @click="pick(person.id)">{{ t('same_person_use', { name: person.name }) }}</button>
                <Link v-else :href="`/renters/${person.id}`" class="btn-quiet">{{ t('same_person_open', { name: person.name }) }}</Link>
            </li>
        </ul>
        <button type="submit" class="btn-quiet" :disabled="form.processing" @click="form.different_person = true">{{ t('different_person') }}</button>
    </div>
</template>
