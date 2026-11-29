import {
    test,
    expect,
    configure,
    addProductToCart,
    loadSection,
    HYVA_THEME,
} from './lib/sync-session';
import {defineSyncSessionTests} from './lib/sync-session-tests';

test.describe('Sync GraphQL session with frontend (Hyva)', function () {
    defineSyncSessionTests(HYVA_THEME);

    test('passes the masked_id on with the private-content-loaded event', async function ({page}) {
        await configure(page, HYVA_THEME);
        await addProductToCart(page);
        const cartSection = await loadSection(page, 'cart');

        await page.addInitScript(() => {
            window.addEventListener('private-content-loaded', (event: Event) => {
                (window as any).__syncGraphQlMaskedIds = (window as any).__syncGraphQlMaskedIds || [];
                (window as any).__syncGraphQlMaskedIds.push((event as CustomEvent).detail?.data?.cart?.masked_id);
            });
        });
        await page.context().addCookies([{
            name: 'private_content_version',
            value: 'playwright-' + Date.now(),
            url: process.env.TEST_URL!,
        }]);
        await page.goto('/');

        await expect.poll(
            () => page.evaluate(() => (window as any).__syncGraphQlMaskedIds ?? []),
            {message: 'masked_id in private-content-loaded events'}
        ).toContain(cartSection.masked_id);
    });
});
