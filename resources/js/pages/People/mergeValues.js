/**
 * What the people merge screen shows for a value, kept free of Vue so it can be tested alone
 * (UAMS-Web/aether-people#546).
 *
 * The server sends each value as a node: `{kind: 'empty'}`, `{kind: 'text', text}`, `{kind: 'list', items}`,
 * `{kind: 'parts', parts: [{label, node}]}`, `{kind: 'image', file, url, found}` or `{kind: 'missing', id, note}`.
 */

/**
 * A node as plain text, so two values can be told apart or found to read the same.
 *
 * @param {{kind: string}} node
 * @returns {string}
 */
export function plainOf(node) {
    switch (node?.kind) {
        case 'text':
            return node.text
        case 'missing':
            return `missing:${node.id}`
        case 'image':
            return `image:${node.file}`
        case 'list':
            return node.items.map(plainOf).join(' | ')
        case 'parts':
            return node.parts.map((part) => `${part.label}: ${plainOf(part.node)}`).join(' | ')
        default:
            return ''
    }
}

/**
 * Which items of a list, and which parts of a name or group, set an entry's value apart from the others.
 *
 * A part differs when another entry holds a different value for the same label, or none. An item differs when
 * not every entry that holds a list has the same item. Returned as a set of keys the page looks up while drawing:
 * `part:<label>` for a part and `item:<plain text>` for an item, so a part inside another part is found by its label.
 *
 * @param {Array<{kind: string}>} nodes The node of each entry that holds a value for the field.
 * @returns {Set<string>}
 */
export function differences(nodes) {
    const marked = new Set()
    const held = nodes.filter((node) => node.kind !== 'empty')

    if (held.length < 2) {
        return marked
    }

    const kinds = new Set(held.map((node) => node.kind))

    if (kinds.size === 1 && kinds.has('parts')) {
        const labels = new Set(held.flatMap((node) => node.parts.map((part) => part.label)))

        for (const label of labels) {
            const values = held.map((node) => {
                const found = node.parts.find((part) => part.label === label)

                return found ? plainOf(found.node) : null
            })

            if (new Set(values).size > 1) {
                marked.add(`part:${label}`)
            }
        }
    }

    if (kinds.size === 1 && kinds.has('list')) {
        const sets = held.map((node) => new Set(node.items.map(plainOf)))
        const everything = new Set(sets.flatMap((set) => [...set]))

        for (const item of everything) {
            if (!sets.every((set) => set.has(item))) {
                marked.add(`item:${item}`)
            }
        }
    }

    return marked
}

/**
 * Whether a value is long enough to need a control that opens all of it.
 *
 * @param {string} text
 * @param {number} limit
 * @returns {boolean}
 */
export function isLong(text, limit = 160) {
    return text.length > limit
}

/**
 * The first characters of a long text, cut at a space where there is one.
 *
 * @param {string} text
 * @param {number} limit
 * @returns {string}
 */
export function shorten(text, limit = 160) {
    if (!isLong(text, limit)) {
        return text
    }

    const cut = text.slice(0, limit)
    const space = cut.lastIndexOf(' ')

    return `${(space > limit / 2 ? cut.slice(0, space) : cut).trimEnd()}...`
}

/**
 * The fields to draw, with the rows empty for every entry left out unless asked for.
 *
 * @param {Array<{empty_for_all?: boolean}>} fields
 * @param {boolean} showEmpty
 * @returns {Array<object>}
 */
export function visibleFields(fields, showEmpty) {
    return showEmpty ? fields : fields.filter((field) => !field.empty_for_all)
}

/**
 * How many rows the "Show empty fields" switch holds back.
 *
 * @param {Array<{empty_for_all?: boolean}>} fields
 * @returns {number}
 */
export function emptyCount(fields) {
    return fields.filter((field) => field.empty_for_all).length
}
