import { MODE_UNSTRUCTURED } from './roleTitlePreloadKeys.js';

/**
 * The title a collapsed Role/Title set shows (UAMS-Web/aether-people#550).
 *
 * A free-text title is its own words. A structured one is the title the server composed for the value as the
 * editor has it, or, until the editor changes anything, the title composed when the form loaded. Nothing is shown
 * for an empty title, so the set has no stray separator, `null` or `[object Object]`. The text is returned as
 * text: the replicator escapes it.
 *
 * @param {object|null|undefined} value  The field's value
 * @param {string|null} composed  What the server last composed for the value, or null
 * @returns {string|undefined}
 */
export function roleTitlePreview(value, composed) {
	const own = typeof value?.value === 'string' ? value.value : '';
	const title = value?.mode === MODE_UNSTRUCTURED ? own : (composed ?? own);
	const trimmed = typeof title === 'string' ? title.trim() : '';

	return trimmed === '' ? undefined : trimmed;
}

/**
 * The subfields that decide the composed title, as a string that changes when one does. The derived `value` is
 * left out because the server composes it.
 *
 * @param {object|null|undefined} value
 * @returns {string}
 */
export function roleTitlePreviewSource(value) {
	const { value: derived, ...own } = value && typeof value === 'object' ? value : {};
	void derived;

	return JSON.stringify(own);
}
