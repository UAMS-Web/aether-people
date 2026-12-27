import { describe, expect, it } from 'vitest'
import { latestOnly, selectionsForSurvivor } from './mergeSelections.js'

const field = (handle, holders) => ({
    handle,
    values: ['a', 'b', 'c'].map((id) => ({ entry_id: id, has_value: holders.includes(id) })),
})

describe('selectionsForSurvivor', () => {
    it('takes the new survivor where it holds a value', () => {
        expect(selectionsForSurvivor([field('phone', ['a', 'b'])], { phone: 'a' }, new Set(), 'b')).toEqual({ phone: 'b' })
    })

    it('keeps a value only another person holds', () => {
        expect(selectionsForSurvivor([field('phone', ['a'])], { phone: 'a' }, new Set(), 'b')).toEqual({ phone: 'a' })
    })

    it('takes the first person with a value when the new survivor has none', () => {
        expect(selectionsForSurvivor([field('phone', ['b', 'c'])], { phone: 'c' }, new Set(), 'a')).toEqual({ phone: 'b' })
    })

    it('takes the survivor when nobody holds a value', () => {
        expect(selectionsForSurvivor([field('phone', [])], { phone: 'a' }, new Set(), 'b')).toEqual({ phone: 'b' })
    })

    it('leaves a field chosen by hand alone, also an empty choice', () => {
        const fields = [field('phone', ['a', 'b']), field('fax', ['a'])]

        expect(selectionsForSurvivor(fields, { phone: 'a', fax: 'c' }, new Set(['phone', 'fax']), 'b')).toEqual({ phone: 'a', fax: 'c' })
    })
})

describe('latestOnly', () => {
    it('knows the newest request', () => {
        const requests = latestOnly()
        const first = requests.start()
        expect(first()).toBe(true)

        const second = requests.start()
        expect(first()).toBe(false)
        expect(second()).toBe(true)
    })

    it('drops a request when the choices change while it runs', () => {
        const requests = latestOnly()
        const request = requests.start()
        requests.cancel()

        expect(request()).toBe(false)
    })
})
