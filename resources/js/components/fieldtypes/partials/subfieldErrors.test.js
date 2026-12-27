import { describe, expect, it } from 'vitest'
import { subfieldErrors } from './subfieldErrors.js'

const errors = {
    'person_name.last_name.text': ['Legal last name is required.'],
    'alternate_name.0.person_name.last_name.text': ['Alternate last name is required.'],
}

describe('subfieldErrors', () => {
    it('finds an error of a top-level field by its handle', () => {
        expect(subfieldErrors(errors, undefined, 'person_name', 'last_name.text')).toEqual(['Legal last name is required.'])
        expect(subfieldErrors(errors, '', 'person_name', 'last_name.text')).toEqual(['Legal last name is required.'])
    })

    it('finds an error of a field in a row by the path of the row', () => {
        expect(subfieldErrors(errors, 'alternate_name.0', 'person_name', 'last_name.text')).toEqual(['Alternate last name is required.'])
    })

    it('shows a row no error of the top-level field or of another row', () => {
        expect(subfieldErrors(errors, 'alternate_name.1', 'person_name', 'last_name.text')).toEqual([])
    })

    it('reads errors held in a ref, and none when there are none', () => {
        expect(subfieldErrors({ value: errors }, undefined, 'person_name', 'last_name.text')).toHaveLength(1)
        expect(subfieldErrors({ value: undefined }, undefined, 'person_name', 'last_name.text')).toEqual([])
        expect(subfieldErrors(undefined, undefined, 'person_name', 'last_name.text')).toEqual([])
    })
})
