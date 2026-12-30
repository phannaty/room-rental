<script setup>
/** The same person was saved twice. Compare the two, choose the right details, then keep one. */
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Choices from '../../Components/Choices.vue';
import Field from '../../Components/Field.vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { t } from '../../lib/i18n';

const props = defineProps({ renter: Object, other: Object, conflicts: Array, different_ids: Boolean, shared_room: String, telegram: String, renters: Array });
const url = computed(() => `/renters/${props.renter.id}/merge`);
const likely = computed(() => props.renters.filter((one) => one.likely));
const rest = computed(() => props.renters.filter((one) => !one.likely));
const form = useForm({ with: props.other?.id, name: 'keep', phone: 'keep', nationality: 'keep', id: 'keep', same_person: false });

const idText = (person) => (person.id_number ? `${t(`id_${person.id_type}`)}: ${person.id_number}` : person.id_type ? t(`id_${person.id_type}`) : '');
const text = (person, field) => (field === 'id' ? idText(person) : person[field]);
const label = { name: 'name', phone: 'phone', nationality: 'nationality', id: 'id_number' };
const options = (field) => [
    { value: 'keep', label: text(props.renter, field) },
    { value: 'other', label: text(props.other, field) },
];
const rows = (person) => [
    ['phone', person.phone],
    ['nationality', person.nationality],
    ['id_number', idText(person)],
    ['merge_rooms_now', person.rooms.join(', ')],
    ['merge_rooms_other', person.other_rooms.join(', ')],
    ['id_photos', person.photos],
    ['merge_telegram', t(person.telegram ? 'yes' : 'no')],
];
const optionText = (one) => one.name + (one.phone ? ` · ${one.phone}` : '');
</script>

<template>
    <AppLayout :title="t('merge_title')" :back="`/renters/${renter.id}`">
        <section v-if="!other" class="panel max-w-lg space-y-4">
            <p>{{ t('merge_intro', { name: renter.name }) }}</p>
            <Field v-if="renters.length" :label="t('merge_choose_other')">
                <template #default="{ id }">
                    <select :id="id" class="field" @change="router.get(url, { with: $event.target.value })">
                        <option value="" disabled selected>{{ t('choose') }}</option>
                        <optgroup v-if="likely.length" :label="t('merge_likely')">
                            <option v-for="one in likely" :key="one.id" :value="one.id">{{ optionText(one) }}</option>
                        </optgroup>
                        <optgroup v-if="rest.length" :label="t('merge_rest')">
                            <option v-for="one in rest" :key="one.id" :value="one.id">{{ optionText(one) }}</option>
                        </optgroup>
                    </select>
                </template>
            </Field>
            <p v-else class="text-soft">{{ t('merge_nobody') }}</p>
        </section>

        <div v-else class="max-w-2xl space-y-4">
            <div class="grid grid-cols-2 gap-3">
                <section v-for="(person, index) in [renter, other]" :key="person.id" class="panel p-4! wrap-anywhere">
                    <p class="text-sm" :class="index ? 'text-danger' : 'text-soft'">{{ t(index ? 'merge_removed' : 'merge_kept') }}</p>
                    <h2 class="mb-3 text-lg">{{ person.name }}</h2>
                    <dl class="space-y-2">
                        <div v-for="[key, value] in rows(person)" :key="key">
                            <dt class="text-sm text-soft">{{ t(key) }}</dt>
                            <dd class="font-semibold">{{ value === null || value === '' ? '–' : value }}</dd>
                        </div>
                    </dl>
                </section>
            </div>
            <div class="flex flex-wrap gap-3">
                <Link :href="`/renters/${other.id}/merge?with=${renter.id}`" class="btn-quiet">⇄ {{ t('merge_swap') }}</Link>
                <Link :href="url" class="btn-quiet">{{ t('merge_another') }}</Link>
            </div>

            <div v-if="shared_room" role="alert" class="rounded-lg bg-repair-wash p-4 font-semibold text-repair">{{ t('merge_shared', { room: shared_room }) }}</div>
            <form v-else class="panel space-y-5" @submit.prevent="form.post(url)">
                <p v-if="conflicts.length">{{ t('merge_pick') }}</p>
                <Choices v-for="field in conflicts" :key="field" v-model="form[field]" :label="t(label[field])" :options="options(field)" :error="form.errors[field]" />

                <div v-if="different_ids" role="alert" class="rounded-lg bg-repair-wash p-4">
                    <p class="font-semibold text-repair">{{ t('merge_ids') }}</p>
                    <label class="mt-1 flex min-h-11 items-center gap-3"><input v-model="form.same_person" type="checkbox" class="size-5 shrink-0 accent-accent" /> {{ t('merge_same_person') }}</label>
                    <p v-if="form.errors.same_person" class="text-sm font-semibold text-danger">{{ form.errors.same_person }}</p>
                </div>

                <ul class="list-disc space-y-1 pl-5">
                    <li>{{ t('merge_moves') }}</li>
                    <li v-if="telegram">{{ t(`merge_telegram_${telegram}`) }}</li>
                    <li>{{ t('merge_invoices') }}</li>
                    <li><strong>{{ t('merge_no_undo') }}</strong></li>
                </ul>
                <p v-if="form.errors.with" role="alert" class="font-semibold text-danger">{{ form.errors.with }}</p>
                <button class="btn" :disabled="form.processing">{{ t('merge_button') }}</button>
            </form>
        </div>
    </AppLayout>
</template>
