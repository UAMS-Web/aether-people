<script setup>
import { getCurrentInstance } from 'vue';
import { Head, router } from '@statamic/cms/inertia';
import { Header, Panel, Card, Description, Button } from '@statamic/cms/ui';

/**
 * The pairs marked as different people, with who marked each and when, and an action that puts a pair back
 * (UAMS-Web/aether-people#548).
 */
const props = defineProps({
    // One row per pair: both people (id, title, edit_url), who marked it and when
    pairs: { type: Array, required: true },
    // CP endpoint that puts a pair back
    undoUrl: { type: String, required: true },
    // The merge screen, which takes `ids` in its query
    mergeUrl: { type: String, required: true },
});

const instance = getCurrentInstance().proxy;
const __ = (key, replacements) => instance.__(key, replacements);

function when(at) {
    return at ? new Date(at).toLocaleString() : '';
}

// Put a pair back after the editor confirms, naming both people
function undo(pair) {
    if (!window.confirm(__('Put :a and :b back? They may be listed as duplicates again.', { a: pair.a.title, b: pair.b.title }))) {
        return;
    }

    router.post(props.undoUrl, { a: pair.a.id, b: pair.b.id }, { preserveScroll: true });
}

function mergeLink(pair) {
    return `${props.mergeUrl}?ids=${encodeURIComponent(pair.a.id)},${encodeURIComponent(pair.b.id)}`;
}
</script>

<template>
    <Head :title="__('Not Duplicates')" />

    <div class="max-w-page mx-auto">
        <Header :title="__('Not Duplicates')" icon="users" />

        <Card class="mb-6">
            <Description>
                {{ __('People an editor marked as different people. The duplicate list leaves each pair out, unless the two come to share an identifier they did not share when marked.') }}
            </Description>
        </Card>

        <Panel>
            <Card v-if="pairs.length === 0">
                <Description>{{ __('No pairs are marked.') }}</Description>
            </Card>
            <table v-else class="data-table w-full">
                <thead>
                    <tr>
                        <th>{{ __('Person') }}</th>
                        <th>{{ __('Person') }}</th>
                        <th>{{ __('Marked by') }}</th>
                        <th>{{ __('Marked') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="pair in pairs" :key="pair.a.id + pair.b.id" class="align-top">
                        <td><a :href="pair.a.edit_url" class="text-blue hover:underline">{{ pair.a.title }}</a></td>
                        <td><a :href="pair.b.edit_url" class="text-blue hover:underline">{{ pair.b.title }}</a></td>
                        <td>{{ pair.by ?? __('Imported or unknown') }}</td>
                        <td>{{ when(pair.at) }}</td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                <Button size="sm" :text="__('Put back')" @click="undo(pair)" />
                                <Button size="sm" variant="ghost" :text="__('Review & merge')" :href="mergeLink(pair)" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </Panel>
    </div>
</template>
