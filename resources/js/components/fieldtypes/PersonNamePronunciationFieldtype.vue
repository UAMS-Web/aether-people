<!--
 * How each part of a person's legal name is said (UAMS-Web/aether-people#590). Each row
 * shows the legal text, read only, beside the editable phonetic input for it. The
 * legal text is read live from the `person_name` field in the publish form, so a
 * change to it that is not saved yet shows here too, and so does a validation message about it, which a user
 * who may not edit it could not otherwise see, because it is hidden for them; the value stays in this
 * field, apart from `person_name`, which Workday supplies and the editor may not change.
 -->
<template>
	<div class="person-name-pronunciation min-w-0 space-y-4">
		<div
			v-for="row in rows"
			:key="row.part"
			class="grid grid-cols-1 items-start gap-4 min-w-0 md:grid-cols-2"
			data-test="pronunciation-row"
		>
			<Field
				:id="row.legalId"
				:label="row.legalLabel"
			>
				<Input
					:id="row.legalId"
					:model-value="row.legal"
					:placeholder="row.legalPlaceholder"
					read-only
				/>
				<ErrorMessage
					v-for="(err, i) in row.legalErrors"
					:key="row.part + 'l' + i"
					class="mt-1"
					:text="err"
					data-test="legal-error"
				/>
			</Field>
			<Field
				:id="row.phoneticId"
				:label="row.phoneticLabel"
			>
				<Input
					:id="row.phoneticId"
					:model-value="row.phonetic"
					:read-only="isReadOnly"
					prepend="/"
					append="/"
					:input-attrs="{ name: row.name, 'aria-describedby': row.summaryId }"
					@update:model-value="onPhonetic(row.part, $event)"
				/>
				<span
					:id="row.summaryId"
					class="sr-only"
				>{{ row.summary }}</span>
				<ErrorMessage
					v-for="(err, i) in row.errors"
					:key="row.part + i"
					class="mt-1"
					:text="err"
				/>
			</Field>
		</div>
		<ErrorMessage
			v-for="(err, i) in legalErrors.general"
			:key="'g' + i"
			:text="err"
			data-test="legal-error"
		/>
		<p
			v-if="suffix !== ''"
			class="text-sm text-gray-700 dark:text-gray-400"
			data-test="pronunciation-suffix"
		>
			{{ __('aether-people::fieldtypes.person_name_pronunciation.suffix', { suffix }) }}
		</p>
	</div>
</template>

<script>
import { inject } from 'vue';
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';
import { ErrorMessage, Field, Input, publishContextKey } from '@statamic/cms/ui';
import { legalNameErrors, legalSuffix, legalText, phoneticText, PRONOUNCED_PARTS, withPhoneticText } from './person-name/pronunciationRows.js';
import { subfieldErrors } from './partials/subfieldErrors.js';
import { subfieldId } from './partials/subfieldId.js';

export default {
	name: 'PersonNamePronunciationFieldtype',
	components: {
		ErrorMessage,
		Field,
		Input
	},
	mixins: [Fieldtype],
	setup() {
		const publishContext = inject(publishContextKey, null);
		return { publishContext };
	},
	computed: {
		formValues() {
			return this.publishContainer?.values ?? {};
		},
		legalErrors() {
			return legalNameErrors(this.publishContext?.errors);
		},
		suffix() {
			return legalSuffix(this.formValues);
		},
		rows() {
			return PRONOUNCED_PARTS.map((part) => {
				const legal = legalText(this.formValues, part);
				const partLabel = this.__(`aether-people::fieldtypes.person_name_pronunciation.${part}`);

				return {
					part,
					legal,
					legalLabel: this.__('aether-people::fieldtypes.person_name_pronunciation.legal', { part: partLabel }),
					legalPlaceholder:
						legal === '' && part === 'middle_name'
							? this.__('aether-people::fieldtypes.person_name_pronunciation.no_middle_name')
							: '',
					legalErrors: this.legalErrors[part],
					legalId: subfieldId(this.id, this.handle, `${part}_legal`),
					phonetic: phoneticText(this.value, part),
					phoneticLabel: this.__('aether-people::fieldtypes.person_name_pronunciation.phonetic', { part: partLabel }),
					phoneticId: subfieldId(this.id, this.handle, `${part}_phonetic`),
					summaryId: subfieldId(this.id, this.handle, `${part}_summary`),
					summary:
						legal === ''
							? partLabel
							: this.__('aether-people::fieldtypes.person_name_pronunciation.summary', { part: partLabel, legal }),
					name: `${this.handle}[${part}]`,
					errors: subfieldErrors(this.publishContext?.errors, this.fieldPathPrefix, this.handle, part)
				};
			});
		}
	},
	methods: {
		onPhonetic(part, text) {
			this.update(withPhoneticText(this.value, part, text));
		}
	}
};
</script>
