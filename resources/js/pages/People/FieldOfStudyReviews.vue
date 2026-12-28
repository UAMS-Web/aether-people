<script setup>
import { getCurrentInstance } from 'vue';
import { Head, router } from '@statamic/cms/inertia';
import { Header, Panel, Card, Description, Badge, Button } from '@statamic/cms/ui';

/**
 * Every use of a free-text field of study, for a super admin user to approve, dismiss or clear
 * (UAMS-Web/aether-people#423, shape decided on UAMS-Web/aether-people#425).
 *
 * The controller builds the rows, filtered and sorted; a choice here asks for the page again with a
 * new filter or sort, and a review is posted and the page reloads with the new state.
 */
const props = defineProps({
    // One row per use: person, degree, organization, value, how many uses hold the value, review state
    rows: { type: Array, required: true },
    // The review state shown: unreviewed, approved, dismissed or all
    filter: { type: String, required: true },
    // The order: value, person or count
    sort: { type: String, required: true },
    // How many uses and how many distinct values exist, whatever the filter
    useCount: { type: Number, required: true },
    valueCount: { type: Number, required: true },
    // CP endpoints
    reviewUrl: { type: String, required: true },
    indexUrl: { type: String, required: true },
});

const instance = getCurrentInstance().proxy;
const __ = (key, replacements) => instance.__(key, replacements);

const filters = [
    { key: 'unreviewed', label: 'Unreviewed' },
    { key: 'approved', label: 'Approved' },
    { key: 'dismissed', label: 'Dismissed' },
    { key: 'all', label: 'All' },
];

const sorts = [
    { key: 'value', label: 'Value' },
    { key: 'person', label: 'Person' },
    { key: 'count', label: 'Most repeated' },
];

// Ask for the list again with another filter or sort
function show(filter, sort) {
    router.get(props.indexUrl, { filter, sort }, { preserveScroll: true });
}

// Review one use, or clear its review. The text shown goes along, so a text changed since is not reviewed unseen
function review(row, status) {
    router.post(props.reviewUrl, { entry: row.entry_id, row: row.row_id, field: row.field, value: row.value, status }, { preserveScroll: true });
}

function when(at) {
    return at ? new Date(at).toLocaleString() : '';
}
</script>

<template>
    <Head :title="__('Free-Text Fields of Study')" />

    <div class="max-w-page mx-auto">
        <Header :title="__('Free-Text Fields of Study')" icon="users" />

        <Card class="mb-6">
            <Description>
                {{ __(':uses uses of :values distinct values.', { uses: useCount, values: valueCount }) }}
                {{ __('Approve a use that is appropriate, or dismiss one to correct: choose a term when one fits.') }}
            </Description>
            <div class="mt-3 flex flex-wrap items-center gap-2" data-field-of-study-filters>
                <Button
                    v-for="item in filters"
                    :key="item.key"
                    size="sm"
                    :variant="filter === item.key ? 'primary' : 'default'"
                    :text="__(item.label)"
                    @click="show(item.key, sort)"
                />
                <span class="mx-2 text-gray-500">|</span>
                <Button
                    v-for="item in sorts"
                    :key="item.key"
                    size="sm"
                    :variant="sort === item.key ? 'primary' : 'default'"
                    :text="__(item.label)"
                    @click="show(filter, item.key)"
                />
            </div>
        </Card>

        <Panel>
            <Card v-if="rows.length === 0">
                <Description>{{ __('No uses to show.') }}</Description>
            </Card>
            <table v-else class="data-table w-full">
                <thead>
                    <tr>
                        <th>{{ __('Person') }}</th>
                        <th>{{ __('Degree') }}</th>
                        <th>{{ __('Organization') }}</th>
                        <th>{{ __('Free text') }}</th>
                        <th>{{ __('Uses') }}</th>
                        <th>{{ __('Review') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.entry_id + row.row_id + row.value" class="align-top">
                        <td><a :href="row.edit_url" class="text-blue hover:underline">{{ row.title }}</a></td>
                        <td>{{ row.degree }}</td>
                        <td>{{ row.organization }}</td>
                        <td class="font-medium">{{ row.value }}</td>
                        <td>
                            <Badge v-if="row.value_count > 1" color="orange">{{ row.value_count }}</Badge>
                            <span v-else>{{ row.value_count }}</span>
                        </td>
                        <td>
                            <span>{{ __(row.state === 'unreviewed' ? 'Unreviewed' : row.state === 'approved' ? 'Approved' : 'Dismissed') }}</span>
                            <span v-if="row.reviewer" class="block text-xs text-gray-600">{{ row.reviewer }}</span>
                            <span v-if="row.at" class="block text-xs text-gray-600">{{ when(row.at) }}</span>
                        </td>
                        <td>
                            <div v-if="row.row_id" class="flex flex-wrap gap-2">
                                <Button size="sm" :text="__('Approve')" :disabled="row.state === 'approved'" @click="review(row, 'approved')" />
                                <Button size="sm" :text="__('Dismiss')" :disabled="row.state === 'dismissed'" @click="review(row, 'dismissed')" />
                                <Button size="sm" variant="ghost" :text="__('Clear')" :disabled="row.state === 'unreviewed'" @click="review(row, 'clear')" />
                            </div>
                            <span v-else class="text-xs text-gray-600">{{ __('Save the entry to review this use.') }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </Panel>
    </div>
</template>
