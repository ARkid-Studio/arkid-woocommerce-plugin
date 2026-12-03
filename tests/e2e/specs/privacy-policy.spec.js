const { test, expect } = require('@playwright/test');

const GUIDE_URL = '/wp-admin/options-privacy.php?tab=policyguide';

/**
 * Settings → Privacy → Policy Guide.
 *
 * WordPress takes a plugin's suggested text only while `admin_init` runs, so a
 * unit test that calls the class cannot tell whether the guide really lists it.
 * This opens the page a merchant opens.
 *
 * Runs under the block-theme project only; the admin does not vary with the
 * storefront theme.
 */
test.describe('privacy policy guide', () => {
	test('lists the suggested text of the plugin, with the sentences to copy', async ({
		page,
	}) => {
		await page.goto(GUIDE_URL);

		const section = page
			.locator('.privacy-settings-accordion-panel')
			.filter({ hasText: '3D and AR viewers from ARkid' });
		await expect(section).toHaveCount(1);
		await expect(
			page.getByRole('button', { name: 'ARkid Catalogue Link' })
		).toBeVisible();

		// Open the section: the panel is hidden until its heading is clicked.
		await page
			.getByRole('button', { name: 'ARkid Catalogue Link' })
			.click();
		await expect(section).toBeVisible();
		await expect(
			section.locator('.privacy-policy-text').first()
		).toHaveText('Suggested text:');
		await expect(
			section.getByRole('link', { name: 'viewer privacy notice' }).first()
		).toHaveAttribute('href', 'https://arkid.app/viewer-privacy/');
		await expect(section).toContainText('catalogue.arkid.app');
		await expect(section).toContainText('at most 14 months');
	});
});
