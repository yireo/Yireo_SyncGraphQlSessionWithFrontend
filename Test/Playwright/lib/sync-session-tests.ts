import {
    test,
    expect,
    configure,
    loginCustomer,
    loginCustomerWithForm,
    addProductToCart,
    addProductToCartOnProductPage,
    loadSection,
    reloadSections,
    getStoredSection,
    getStoredMaskedId,
    graphql,
    CART_QUERY,
    ADD_TO_CART_MUTATION,
    CUSTOMER,
    SKU,
} from './sync-session';

const MASKED_ID = /^[A-Za-z0-9]{32}$/;

/**
 * Shared test cases for Luma and Hyva, so both themes are covered with the very same assertions
 */
export function defineSyncSessionTests(theme: string) {
    test('adds no masked_id for a visitor without a cart', async function ({page}) {
        await configure(page, theme);
        await page.goto('/');
        await reloadSections(page, theme);

        const cartSection = await loadSection(page, 'cart');
        expect(cartSection.masked_id, 'masked_id in cart section').toBeUndefined();
        expect(await getStoredMaskedId(page), 'masked_id in local storage').toBeUndefined();
    });

    test('stores the masked_id of a guest cart in local storage after adding a product', async function ({page}) {
        await configure(page, theme);
        await addProductToCartOnProductPage(page);
        await page.goto('/');
        await reloadSections(page, theme);

        const storedMaskedId = await getStoredMaskedId(page);
        expect(storedMaskedId, 'masked_id in local storage').toMatch(MASKED_ID);

        const cartSection = await loadSection(page, 'cart');
        expect(cartSection.masked_id, 'masked_id in cart section').toBe(storedMaskedId);
        expect(Number(cartSection.summary_count), 'summary_count').toBeGreaterThan(0);
    });

    test('shares the guest cart with GraphQL through the masked_id', async function ({page, request}) {
        await configure(page, theme);
        await addProductToCart(page);
        await page.goto('/');
        await reloadSections(page, theme);

        const maskedId = await getStoredMaskedId(page);
        expect(maskedId, 'masked_id in local storage').toMatch(MASKED_ID);

        const cartResult = await graphql(request, CART_QUERY, {cartId: maskedId});
        expect(cartResult.errors, 'GraphQL cart errors').toBeUndefined();
        expect(cartResult.data.cart.id).toBe(maskedId);
        expect(cartResult.data.cart.items.map((item: any) => item.product.sku)).toContain(SKU);

        const cartSection = await loadSection(page, 'cart');
        const summaryCount = Number(cartSection.summary_count);

        const addResult = await graphql(request, ADD_TO_CART_MUTATION, {cartId: maskedId, sku: SKU});
        expect(addResult.errors, 'GraphQL addProductsToCart errors').toBeUndefined();
        expect(addResult.data.addProductsToCart.user_errors).toEqual([]);

        await reloadSections(page, theme);
        const storedCart = await getStoredSection(page, 'cart');
        expect(Number(storedCart.summary_count), 'summary_count after adding through GraphQL').toBe(summaryCount + 1);
        expect(storedCart.masked_id, 'masked_id after adding through GraphQL').toBe(maskedId);
    });

    test('keeps the same masked_id while navigating', async function ({page}) {
        await configure(page, theme);
        await addProductToCart(page);
        await page.goto('/');
        await reloadSections(page, theme);

        const maskedId = await getStoredMaskedId(page);
        expect(maskedId, 'masked_id in local storage').toMatch(MASKED_ID);

        await page.goto('/checkout/cart/');
        await page.reload();
        await reloadSections(page, theme);
        expect(await getStoredMaskedId(page), 'masked_id after navigating').toBe(maskedId);
    });

    test('removes the masked_id after the guest logs in', async function ({page, request}) {
        await configure(page, theme, {customer: CUSTOMER});
        await addProductToCart(page);
        await page.goto('/');
        await reloadSections(page, theme);

        const guestMaskedId = await getStoredMaskedId(page);
        expect(guestMaskedId, 'guest masked_id').toMatch(MASKED_ID);

        await loginCustomer(page, theme);
        await page.goto('/');
        await reloadSections(page, theme);

        const customerSection = await loadSection(page, 'customer');
        expect(customerSection.firstname, 'customer is logged in').toBe(CUSTOMER.firstname);

        const cartSection = await loadSection(page, 'cart');
        expect(cartSection.masked_id, 'masked_id in cart section').toBeUndefined();
        expect(await getStoredMaskedId(page), 'masked_id in local storage').toBeUndefined();

        const cartResult = await graphql(request, CART_QUERY, {cartId: guestMaskedId});
        expect(cartResult.errors, 'GraphQL rejects the former guest masked_id').toBeDefined();
        expect(cartResult.data?.cart ?? null, 'GraphQL cart for the former guest masked_id').toBeNull();
    });

    test('creates a new masked_id for a new guest cart after logging out', async function ({page}) {
        await configure(page, theme, {customer: CUSTOMER});
        await addProductToCart(page);
        await page.goto('/');
        await reloadSections(page, theme);
        const firstMaskedId = await getStoredMaskedId(page);
        expect(firstMaskedId, 'first masked_id').toMatch(MASKED_ID);

        await loginCustomer(page, theme);
        await page.goto('/customer/account/logout/');
        await page.waitForLoadState('networkidle').catch(() => undefined);

        await addProductToCart(page);
        await page.goto('/');
        await reloadSections(page, theme);

        const cartSection = await loadSection(page, 'cart');
        expect(cartSection.masked_id, 'new masked_id').toMatch(MASKED_ID);
        expect(cartSection.masked_id, 'new masked_id').not.toBe(firstMaskedId);
        expect(await getStoredMaskedId(page), 'new masked_id in local storage').toBe(cartSection.masked_id);
    });

    test('never adds a customer_token to the customer section', async function ({page}) {
        await configure(page, theme, {customer: CUSTOMER});
        await page.goto('/');
        await reloadSections(page, theme);

        expect(await loadSection(page, 'customer'), 'guest customer section').not.toHaveProperty('customer_token');

        await loginCustomer(page, theme);
        await page.goto('/');
        await reloadSections(page, theme);

        const customerSection = await loadSection(page, 'customer');
        expect(customerSection.firstname, 'customer is logged in').toBe(CUSTOMER.firstname);
        expect(customerSection, 'customer section').not.toHaveProperty('customer_token');
        expect(await getStoredSection(page, 'customer'), 'stored customer section').not.toHaveProperty('customer_token');
    });

    test('adds no masked_id for a persistent "Remember Me" cart', async function ({page, context}) {
        const persistentConfig = {
            'persistent/options/enabled': 1,
            'persistent/options/remember_enabled': 1,
            'persistent/options/remember_default': 1,
            'persistent/options/shopping_cart': 1,
            'persistent/options/logout_clear': 0,
        };

        try {
            await configure(page, theme, {customer: CUSTOMER, config: persistentConfig});
            await loginCustomerWithForm(page, true);
            await addProductToCart(page);

            const cookies = await context.cookies();
            expect(cookies.map(cookie => cookie.name), 'persistent cookie').toContain('persistent_shopping_cart');
            await context.clearCookies({name: 'PHPSESSID'});

            await page.goto('/');
            const cartSection = await loadSection(page, 'cart');
            expect(Number(cartSection.summary_count), 'persistent cart is restored').toBeGreaterThan(0);
            expect(cartSection.masked_id, 'masked_id in cart section').toBeUndefined();

            const customerSection = await loadSection(page, 'customer');
            expect(customerSection, 'customer section').not.toHaveProperty('customer_token');
        } finally {
            await configure(page, theme);
        }
    });

    test('does not allow the cart section to be cached publicly', async function ({page}) {
        await configure(page, theme);
        await addProductToCart(page);

        const response = await page.request.get('/customer/section/load/?sections=cart', {
            headers: {'X-Requested-With': 'XMLHttpRequest'},
        });
        expect(response.status(), 'customer/section/load status').toBe(200);
        expect((await response.json()).cart.masked_id, 'masked_id').toMatch(MASKED_ID);

        const cacheControl = response.headers()['cache-control'] ?? '';
        expect(cacheControl, 'Cache-Control header').not.toContain('public');
        expect(cacheControl, 'Cache-Control header').toMatch(/no-store|no-cache|private/);
    });
}
