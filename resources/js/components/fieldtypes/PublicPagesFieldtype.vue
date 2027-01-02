<!--
 * The public pages of a person, listed in the sidebar of the entry editor (UAMS-Web/aether-people#551).
 *
 * Read only, and it stores nothing. The component asks the rows endpoint (its address arrives in `meta`) once the
 * form is open, never while the form loads, and asks again after the entry is saved or published. A page the
 * person has is a link that opens in a new tab; a page they do not have shows the reason.
 -->
<template>
	<div class="flex flex-col gap-3" aria-live="polite">
		<Description v-if="state === 'unsaved'" :text="__('Save this person to see their public pages.')" />
		<Description v-else-if="state === 'loading'" :text="__('Loading public pages')" />
		<Alert v-else-if="state === 'error'" variant="warning" :text="__('The public pages could not be read.')" />

		<ul v-else class="flex flex-col gap-3">
			<li v-for="row in rows" :key="row.handle" class="flex flex-col gap-1">
				<span class="text-sm font-medium">{{ row.name }}</span>

				<div v-if="row.links.length > 0" class="flex flex-wrap gap-x-3 gap-y-1">
					<Button
						v-for="link in row.links"
						:key="link.url"
						variant="link"
						size="sm"
						icon-append="external-link"
						target="_blank"
						rel="noopener"
						:href="link.url"
						:text="linkText(row, link)"
						:aria-label="linkLabel(row, link)"
					/>
				</div>

				<Badge v-else color="default" :text="row.reason" />
			</li>
		</ul>
	</div>
</template>

<script>
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';
import { Alert, Badge, Button, Description } from '@statamic/cms/ui';

export default {
	name: 'PublicPagesFieldtype',
	components: { Alert, Badge, Button, Description },
	mixins: [Fieldtype],
	data() {
		return {
			rows: [],
			state: 'loading',
			request: 0,
			alive: true,
		};
	},
	computed: {
		rowsUrl() {
			const url = this.meta?.rows_url;

			return typeof url === 'string' && url !== '' ? url : null;
		},
	},
	mounted() {
		// After a save the rows are read again; the hook outlives the component, so it checks the component is still here
		const reload = (resolve) => {
			if (this.alive) {
				this.load();
			}
			resolve();
		};
		Statamic.$hooks.on('entry.saved', reload);
		Statamic.$hooks.on('entry.published', reload);

		this.load();
	},
	beforeUnmount() {
		this.alive = false;
	},
	methods: {
		/**
		 * The link's text: the site's name when the lens shows the person on more than one site, otherwise the page itself.
		 */
		linkText(row, link) {
			return row.links.length > 1 && link.site !== '' ? link.site : this.__('Open');
		},
		/**
		 * What a screen reader hears for the link, which says it opens in a new tab.
		 */
		linkLabel(row, link) {
			const what = row.links.length > 1 && link.site !== '' ? `${row.name}, ${link.site}` : row.name;

			return `${what} (${this.__('opens in a new tab')})`;
		},
		/**
		 * Read the rows for the saved entry. Only the latest answer is kept, and a failure shows a notice rather than
		 * breaking the form.
		 */
		async load() {
			if (this.rowsUrl === null) {
				this.state = 'unsaved';
				return;
			}

			const request = ++this.request;
			try {
				const { data } = await this.$axios.get(this.rowsUrl);
				if (request === this.request) {
					this.rows = Array.isArray(data?.rows) ? data.rows : [];
					this.state = 'ready';
				}
			} catch {
				if (request === this.request) {
					this.state = 'error';
				}
			}
		},
	},
};
</script>
