// cspell:ignore ˈeɪvə ɪɡˈzæmpəl lɪn
import { describe, expect, it } from 'vitest';
import { legalNameErrors, legalSuffix, legalText, phoneticText, PRONOUNCED_PARTS, withPhoneticText } from './pronunciationRows.js';

const values = {
	person_name: {
		first_name: { text: 'Ava' },
		middle_name: { text: 'Lynn' },
		last_name: { text: 'Example' },
		no_middle_name: false,
		generational_suffix: 'Jr.',
		no_generational_suffix: false
	}
};

describe('pronunciationRows', () => {
	it('lists the three pronounced parts in order', () => {
		expect(PRONOUNCED_PARTS).toEqual(['first_name', 'middle_name', 'last_name']);
	});

	it('reads the legal text of each part from the form values', () => {
		expect(legalText(values, 'first_name')).toBe('Ava');
		expect(legalText(values, 'middle_name')).toBe('Lynn');
		expect(legalText(values, 'last_name')).toBe('Example');
	});

	it('follows a change that is not saved yet, because it reads the form values', () => {
		const edited = { person_name: { ...values.person_name, first_name: { text: 'Avery' } } };

		expect(legalText(edited, 'first_name')).toBe('Avery');
	});

	it('reads a middle name the person does not have as empty', () => {
		const none = { person_name: { ...values.person_name, no_middle_name: true } };

		expect(legalText(none, 'middle_name')).toBe('');
		expect(legalText(none, 'first_name')).toBe('Ava');
	});

	it('reads empty from values that hold no name', () => {
		for (const held of [null, undefined, {}, { person_name: null }, { person_name: [] }, { person_name: { first_name: 'Ava' } }]) {
			expect(legalText(held, 'first_name')).toBe('');
		}
	});

	it('reads the generational suffix unless there is none', () => {
		expect(legalSuffix(values)).toBe('Jr.');
		expect(legalSuffix({ person_name: { ...values.person_name, no_generational_suffix: true } })).toBe('');
		expect(legalSuffix({ person_name: { generational_suffix: null } })).toBe('');
		expect(legalSuffix(null)).toBe('');
	});

	it('reads the phonetic text held for a part as a string', () => {
		expect(phoneticText({ first_name: 'ˈeɪvə' }, 'first_name')).toBe('ˈeɪvə');
		expect(phoneticText({ first_name: null }, 'first_name')).toBe('');
		expect(phoneticText(null, 'first_name')).toBe('');
		expect(phoneticText({ first_name: 5 }, 'first_name')).toBe('');
	});

	it('changes one part and keeps the others, with none for a part left empty', () => {
		expect(withPhoneticText({ first_name: 'ˈeɪvə', last_name: 'ɪɡˈzæmpəl' }, 'middle_name', 'lɪn')).toEqual({
			first_name: 'ˈeɪvə',
			middle_name: 'lɪn',
			last_name: 'ɪɡˈzæmpəl'
		});
		expect(withPhoneticText({ first_name: 'ˈeɪvə' }, 'first_name', '')).toEqual({
			first_name: null,
			middle_name: null,
			last_name: null
		});
		expect(withPhoneticText(null, 'last_name', 5)).toEqual({ first_name: null, middle_name: null, last_name: null });
	});

	it('collects the messages about the legal name by part, and the rest as general', () => {
		const errors = {
			'person_name.first_name.text': ['The first name is invalid.'],
			'person_name.last_name.text': ['The last name is invalid.', 'It is too long.'],
			'person_name.generational_suffix': ['The suffix is invalid.'],
			person_name: ['The name is required.'],
			'name_pronunciation.first_name': ['Not IPA.'],
			person_name_other: ['Not about the name.'],
			'person_name.middle_name': 'not a list'
		};

		expect(legalNameErrors(errors)).toEqual({
			first_name: ['The first name is invalid.'],
			middle_name: [],
			last_name: ['The last name is invalid.', 'It is too long.'],
			general: ['The suffix is invalid.', 'The name is required.']
		});
		expect(legalNameErrors({ value: errors })).toEqual(legalNameErrors(errors));
	});

	it('collects nothing from no errors', () => {
		const none = { first_name: [], middle_name: [], last_name: [], general: [] };

		expect(legalNameErrors(null)).toEqual(none);
		expect(legalNameErrors(undefined)).toEqual(none);
		expect(legalNameErrors([])).toEqual(none);
	});
});
