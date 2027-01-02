/**
 * The rows of the `person_name_pronunciation` fieldtype: each legal name part, read
 * from the `person_name` value in the publish form, beside the phonetic text kept
 * for it in `name_pronunciation` (UAMS-Web/aether-people#590).
 */

import { PERSON_NAME } from './personNameComposite.js';

/** The legal name parts that have a phonetic text, in the order they are shown. */
export const PRONOUNCED_PARTS = ['first_name', 'middle_name', 'last_name'];

/**
 * @param {unknown} value
 * @returns {boolean}
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value);
}

/**
 * The text of one legal name part as the form holds it now, saved or not. A
 * middle name the person does not have reads as empty, whatever text is left in
 * it.
 *
 * @param {Record<string, unknown>|null|undefined} values Publish form values
 * @param {string} part One of PRONOUNCED_PARTS
 * @returns {string}
 */
export function legalText(values, part) {
	const name = isPlainObject(values) && isPlainObject(values[PERSON_NAME]) ? values[PERSON_NAME] : {};

	if (part === 'middle_name' && name.no_middle_name === true) {
		return '';
	}

	const pair = name[part];
	const text = isPlainObject(pair) ? pair.text : null;

	return typeof text === 'string' ? text : '';
}

/**
 * The generational suffix of the legal name, or an empty string for none.
 *
 * @param {Record<string, unknown>|null|undefined} values Publish form values
 * @returns {string}
 */
export function legalSuffix(values) {
	const name = isPlainObject(values) && isPlainObject(values[PERSON_NAME]) ? values[PERSON_NAME] : {};
	const suffix = name.generational_suffix;

	return name.no_generational_suffix === true || typeof suffix !== 'string' ? '' : suffix;
}

/**
 * The phonetic text held for one part, as a string.
 *
 * @param {unknown} pronunciation The field's value
 * @param {string} part One of PRONOUNCED_PARTS
 * @returns {string}
 */
export function phoneticText(pronunciation, part) {
	const text = isPlainObject(pronunciation) ? pronunciation[part] : null;

	return typeof text === 'string' ? text : '';
}

/**
 * The field's value with one part changed. An empty text is stored as none, so a
 * part the editor clears leaves the same value as one never filled.
 *
 * @param {unknown} pronunciation The field's value
 * @param {string} part One of PRONOUNCED_PARTS
 * @param {unknown} text The new text
 * @returns {Record<string, string|null>}
 */
export function withPhoneticText(pronunciation, part, text) {
	const next = {};

	for (const known of PRONOUNCED_PARTS) {
		const held = isPlainObject(pronunciation) ? pronunciation[known] : null;
		next[known] = typeof held === 'string' && held !== '' ? held : null;
	}

	next[part] = typeof text === 'string' && text !== '' ? text : null;

	return next;
}

/**
 * The validation messages of the legal name, which a user held to the Workday locks cannot
 * otherwise see, because `person_name` is hidden for them where these rows show it. Messages
 * for one part are returned by part; any other message about `person_name` (the suffix, a
 * missing name) is returned as `general`.
 *
 * @param {object|null|undefined} errors The publish container's errors, as a plain object or a ref
 * @returns {{first_name: string[], middle_name: string[], last_name: string[], general: string[]}}
 */
export function legalNameErrors(errors) {
	const byPath = errors && typeof errors === 'object' && 'value' in errors ? errors.value : errors;
	const found = { first_name: [], middle_name: [], last_name: [], general: [] };

	if (!isPlainObject(byPath)) {
		return found;
	}

	for (const [path, messages] of Object.entries(byPath)) {
		if (path !== PERSON_NAME && !path.startsWith(`${PERSON_NAME}.`)) {
			continue;
		}

		const list = Array.isArray(messages) ? messages.filter((m) => typeof m === 'string') : [];
		const part = PRONOUNCED_PARTS.find((known) => path === `${PERSON_NAME}.${known}` || path.startsWith(`${PERSON_NAME}.${known}.`));

		found[part ?? 'general'].push(...list);
	}

	return found;
}
