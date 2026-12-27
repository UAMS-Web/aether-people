/**
 * The choices of the people merge screen, kept free of Vue so they can be tested alone
 * (UAMS-Web/aether-people#506).
 */

/**
 * The source of each field after a new survivor is chosen.
 *
 * A field the operator chose by hand keeps its source. Any other takes the new survivor, or, where
 * the survivor holds no value, the first candidate that does: an empty source clears the field, so
 * a value only one person holds would be lost. This is the default the server builds the screen with.
 *
 * @param {Array<{handle: string, values: Array<{entry_id: string, has_value: boolean}>}>} fields
 * @param {Record<string, string>} selections The current source of each field, by handle.
 * @param {Set<string>} chosen The handles whose source was chosen by hand.
 * @param {string} survivorId The new survivor.
 * @returns {Record<string, string>}
 */
export function selectionsForSurvivor(fields, selections, chosen, survivorId) {
    return Object.fromEntries(fields.map(({ handle, values }) => {
        if (chosen.has(handle)) {
            return [handle, selections[handle]];
        }

        const holders = values.filter((value) => value.has_value).map((value) => value.entry_id);

        return [handle, holders.includes(survivorId) ? survivorId : (holders[0] ?? survivorId)];
    }));
}

/**
 * Tells the answer to the newest request from an older one.
 *
 * `start()` returns a function that says whether its request is still the newest. Another `start()`
 * or a `cancel()` makes every earlier one answer false.
 *
 * @returns {{start: () => (() => boolean), cancel: () => void}}
 */
export function latestOnly() {
    let current = 0;

    return {
        start() {
            const mine = ++current;

            return () => mine === current;
        },
        cancel() {
            current++;
        },
    };
}
