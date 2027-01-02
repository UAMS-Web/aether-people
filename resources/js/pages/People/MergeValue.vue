<script setup>
import { computed, getCurrentInstance, ref } from 'vue';
import { Badge, Button } from '@statamic/cms/ui';
import { isLong, plainOf, shorten } from './mergeValues.js';

/**
 * One value on the people merge screen, drawn from the node the server built
 * (UAMS-Web/aether-people#546). Text from an entry is only ever interpolated, never rendered as markup.
 */
const props = defineProps({
    // The node: empty, text, list, parts, image or missing
    node: { type: Object, required: true },
    // Keys of what sets this value apart from the other entries' values: `part:<label>` and `item:<text>`
    marked: { type: Object, default: () => new Set() },
    // The name of the field, for the control that opens a long value
    label: { type: String, default: '' },
});

const instance = getCurrentInstance().proxy;
const __ = (key) => instance.__(key);

const open = ref(false);

const long = computed(() => props.node.kind === 'text' && isLong(props.node.text));
const shown = computed(() => (props.node.kind === 'text' && long.value && !open.value ? shorten(props.node.text) : props.node.text));
</script>

<template>
    <span v-if="node.kind === 'empty'" class="text-gray italic">{{ __('Empty') }}</span>

    <span v-else-if="node.kind === 'text'" class="break-words whitespace-pre-line">
        {{ shown }}
        <Button
            v-if="long"
            variant="ghost"
            size="xs"
            class="ml-1"
            :aria-expanded="open ? 'true' : 'false'"
            @click.prevent.stop="open = !open"
        >
            {{ open ? __('Show less') : __('Show all') }}<span class="sr-only"> {{ label }}</span>
        </Button>
    </span>

    <span v-else-if="node.kind === 'missing'" class="break-words">
        <code>{{ node.id }}</code>
        <Badge size="sm" :text="__(node.note)" />
    </span>

    <span v-else-if="node.kind === 'image'" class="flex items-start gap-2">
        <img v-if="node.url" :src="node.url" :alt="node.file" class="h-12 w-12 object-cover rounded" loading="lazy" />
        <span class="break-words">
            {{ node.file }}
            <Badge v-if="!node.found" size="sm" :text="__('File not found')" />
        </span>
    </span>

    <span v-else-if="node.kind === 'list'" class="block">
        <span class="block text-xs text-gray">{{ node.items.length }} {{ node.items.length === 1 ? __('item') : __('items') }}</span>
        <ul class="list-disc ml-4">
            <li v-for="(item, index) in node.items" :key="index" class="break-words">
                <MergeValue :node="item" :marked="marked" :label="label" />
                <Badge v-if="marked.has(`item:${plainOf(item)}`)" size="sm" color="amber" :text="__('not in every entry')" />
            </li>
        </ul>
    </span>

    <span v-else-if="node.kind === 'parts'" class="block">
        <dl class="space-y-0.5">
            <div v-for="part in node.parts" :key="part.label">
                <dt class="inline text-xs text-gray">{{ part.label }}:</dt>
                <dd class="inline ml-1" :class="marked.has(`part:${part.label}`) ? 'font-semibold underline decoration-dotted' : ''">
                    <MergeValue :node="part.node" :marked="new Set()" :label="`${label} ${part.label}`" />
                    <Badge v-if="marked.has(`part:${part.label}`)" size="sm" color="amber" :text="__('differs')" />
                </dd>
            </div>
        </dl>
    </span>
</template>
