/**
 * The validation messages of one subfield of a has-subfields fieldtype.
 *
 * Statamic keys an error by the full path of the field, so inside a replicator
 * row the key starts with the row's path (`alternate_name.0`), which the
 * fieldtype gets as `fieldPathPrefix`. Without it, a row would show the errors
 * of the top-level field that shares its handle and none of its own
 * (UAMS-Web/aether-people#508).
 *
 * @param {object|null|undefined} errors The publish container's errors, as a plain object or a ref.
 * @param {string|null|undefined} fieldPathPrefix The path of the row the field is in, if any.
 * @param {string} handle The fieldtype's handle.
 * @param {string} subPath The subfield's path under the field, for example `last_name.text`.
 * @returns {string[]}
 */
export function subfieldErrors(errors, fieldPathPrefix, handle, subPath) {
	const byPath = errors && typeof errors === 'object' && 'value' in errors ? errors.value : errors;
	const path = [fieldPathPrefix, handle, subPath].filter((part) => part != null && part !== '').join('.');

	return byPath?.[path] || [];
}
