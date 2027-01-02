import { describe, expect, it } from 'vitest'
import { differences, emptyCount, isLong, plainOf, shorten, visibleFields } from './mergeValues.js'

const text = (value) => ({ kind: 'text', text: value })
const parts = (...pairs) => ({ kind: 'parts', parts: pairs.map(([label, value]) => ({ label, node: text(value) })) })
const list = (...values) => ({ kind: 'list', items: values.map(text) })

describe('plainOf', () => {
    it('reads each kind of node', () => {
        expect(plainOf(text('Ana'))).toBe('Ana')
        expect(plainOf({ kind: 'missing', id: 'x1', note: 'Entry not found' })).toBe('missing:x1')
        expect(plainOf({ kind: 'image', file: 'ana.jpg', url: null, found: false })).toBe('image:ana.jpg')
        expect(plainOf(list('a', 'b'))).toBe('a | b')
        expect(plainOf(parts(['First', 'Ana'], ['Last', 'Rivera']))).toBe('First: Ana | Last: Rivera')
        expect(plainOf({ kind: 'empty' })).toBe('')
    })
})

describe('differences', () => {
    it('marks the part another entry holds differently, and a part only one entry has', () => {
        const marked = differences([parts(['First', 'Ana'], ['Last', 'Rivera']), parts(['First', 'Ana'], ['Last', 'Rivera-Stone'], ['Suffix', 'Jr'])])

        expect([...marked].sort()).toEqual(['part:Last', 'part:Suffix'])
    })

    it('marks an item that not every entry has', () => {
        const marked = differences([list('M.D.', 'M.B.A.'), list('M.D.')])

        expect([...marked]).toEqual(['item:M.B.A.'])
    })

    it('marks nothing when the values read the same, or one entry holds a value', () => {
        expect(differences([list('a'), list('a')]).size).toBe(0)
        expect(differences([list('a'), { kind: 'empty' }]).size).toBe(0)
    })

    it('marks nothing across nodes of different kinds', () => {
        expect(differences([text('a'), list('a')]).size).toBe(0)
    })
})

describe('long values', () => {
    it('cuts at a space and leaves a short value whole', () => {
        const long = `${'word '.repeat(60)}end`

        expect(isLong(long)).toBe(true)
        expect(shorten(long).endsWith('...')).toBe(true)
        expect(shorten(long).length).toBeLessThanOrEqual(163)
        expect(shorten('short')).toBe('short')
        expect(isLong('short')).toBe(false)
    })
})

describe('empty fields', () => {
    const fields = [{ handle: 'a', empty_for_all: false }, { handle: 'b', empty_for_all: true }, { handle: 'c' }]

    it('hides the rows empty for every entry until asked', () => {
        expect(visibleFields(fields, false).map((field) => field.handle)).toEqual(['a', 'c'])
        expect(visibleFields(fields, true)).toHaveLength(3)
        expect(emptyCount(fields)).toBe(1)
    })
})
