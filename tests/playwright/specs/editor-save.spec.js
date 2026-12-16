import { test, expect, POLICY } from '../utils/fixtures';

/**
 * Changes the title in the block editor and saves the published post.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {object}                          editor Editor utils.
 * @param {string}                          title  New title.
 */
async function updateTitle( page, editor, title ) {
	const titleField = editor.canvas.getByRole( 'textbox', { name: 'Add title' } );
	await titleField.fill( title );

	// The post itself, not a sub-route such as /autosaves: the negative lookahead
	// rejects anything after the ID but a query string.
	const saved = page.waitForResponse(
		( response ) =>
			/\/wp\/v2\/(posts|pages)\/\d+(?![\d/])/.test( decodeURIComponent( response.url() ) ) &&
			'POST' === response.request().method() &&
			response.ok()
	);
	await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: /^(Save|Update)$/ } ).click();
	await saved;
}

test.describe( 'Saving in the block editor', () => {
	test( 'saving a post prunes its revisions to the policy, and only that post', async ( {
		admin,
		editor,
		page,
		seeded,
	} ) => {
		seeded.configure( POLICY );
		const [ edited, other ] = seeded.post;

		await admin.editPost( edited );
		await updateTitle( page, editor, 'E2E post edited' );

		const counts = seeded.counts();
		// The new revision plus the 30 seeded ones younger than 30 days (0.5 to 29.5 days old).
		expect( counts[ edited ] ).toBe( 31 );
		expect( counts[ other ] ).toBe( 200 );
	} );

	test( 'saving a page excluded by the policy keeps every revision', async ( {
		admin,
		editor,
		page,
		seeded,
	} ) => {
		seeded.configure( POLICY );
		const [ edited ] = seeded.page;

		await admin.editPost( edited );
		await updateTitle( page, editor, 'E2E page edited' );

		expect( seeded.counts()[ edited ] ).toBe( 201 );
	} );

	test( 'without a policy, saving keeps every revision', async ( { admin, editor, page, seeded } ) => {
		const [ edited ] = seeded.post;

		await admin.editPost( edited );
		await updateTitle( page, editor, 'E2E post edited' );

		expect( seeded.counts()[ edited ] ).toBe( 201 );
	} );
} );
