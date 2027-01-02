import { describe, expect, it } from 'vitest';
import { roleTitlePreview, roleTitlePreviewSource } from './roleTitlePreview.js';

describe('roleTitlePreview', () => {
	it('shows the title the server composed for a structured value', () => {
		expect(roleTitlePreview({ mode: 'structured', value: 'old title' }, 'vice chancellor for human resources')).toBe('vice chancellor for human resources');
	});

	it('shows the title composed at load until the editor changes anything', () => {
		expect(roleTitlePreview({ mode: 'structured', value: 'chancellor emeritus' }, null)).toBe('chancellor emeritus');
	});

	it('shows a free-text title as typed, whatever the server last composed', () => {
		expect(roleTitlePreview({ mode: 'unstructured', value: '  Chief of Staff ' }, 'stale')).toBe('Chief of Staff');
	});

	it('keeps markup as text', () => {
		expect(roleTitlePreview({ mode: 'unstructured', value: '<b>Chief</b>' }, null)).toBe('<b>Chief</b>');
	});

	it('shows nothing for an empty title, and nothing odd for a missing value', () => {
		expect(roleTitlePreview({ mode: 'structured', value: '' }, null)).toBeUndefined();
		expect(roleTitlePreview({ mode: 'structured', value: 'x' }, '   ')).toBeUndefined();
		expect(roleTitlePreview({ mode: 'structured', value: null }, null)).toBeUndefined();
		expect(roleTitlePreview(null, null)).toBeUndefined();
		expect(roleTitlePreview({ mode: 'structured', value: { a: 1 } }, null)).toBeUndefined();
	});
});

describe('roleTitlePreviewSource', () => {
	it('changes with a subfield and not with the derived value', () => {
		const a = roleTitlePreviewSource({ mode: 'structured', role: 'professor', value: 'professor' });
		const b = roleTitlePreviewSource({ mode: 'structured', role: 'professor', value: 'something else' });
		const c = roleTitlePreviewSource({ mode: 'structured', role: 'dean', value: 'professor' });

		expect(a).toBe(b);
		expect(a).not.toBe(c);
	});

	it('answers for a missing value', () => {
		expect(roleTitlePreviewSource(null)).toBe('{}');
		expect(roleTitlePreviewSource('text')).toBe('{}');
	});
});
