import {test, expect, APIRequestContext, Page} from '@playwright/test';

export {test, expect};

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const SKU = 'sync-graphql-session-product';
export const PRODUCT_URL_KEY = 'sync-graphql-session-product';

export const CUSTOMER = {
    email: 'sync-graphql-session@example.com',
    password: 'Playwright123!',
    firstname: 'Playwright',
    lastname: 'Tester',
};

const STORAGE_KEY = 'mage-cache-storage';

const token = () => process.env.TEST_TOKEN;

export type ConfigurePayload = {
    config?: Record<string, string | number>;
    customer?: Record<string, any>;
};

export async function configure(page: Page, theme: string, payload: ConfigurePayload = {}) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + token(), {
        form: {
            config: JSON.stringify({
                ...payload,
                theme,
                product: {sku: SKU, name: 'Sync GraphQL Session Product', price: 10, url_key: PRODUCT_URL_KEY},
                config: {
                    'web/cookie/cookie_restriction': 0,
                    'customer/captcha/enable': 0,
                    'persistent/options/enabled': 0,
                    ...(payload.config ?? {}),
                },
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    if (data.error) {
        throw new Error('Configure error: ' + data.error);
    }

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
}

export async function loginCustomer(page: Page, theme: string) {
    await configure(page, theme, {customer: {...CUSTOMER, login: true}});
}

export async function loginCustomerWithForm(page: Page, rememberMe: boolean = false) {
    await page.goto('/customer/account/login/');
    await page.waitForLoadState('networkidle').catch(() => undefined);
    const form = page.locator('form:has(input[name="login[username]"])');
    await form.locator('input[name="login[username]"]').fill(CUSTOMER.email);
    await form.locator('input[name="login[password]"]').fill(CUSTOMER.password);

    const rememberMeCheckbox = form.locator('input[name="persistent_remember_me"]');
    if (rememberMe) {
        test.skip(await rememberMeCheckbox.count() === 0, 'The login form of this theme has no "Remember Me" checkbox');

        await rememberMeCheckbox.check();
    } else if (await rememberMeCheckbox.count() > 0) {
        await rememberMeCheckbox.uncheck();
    }

    await Promise.all([
        page.waitForURL(url => !url.pathname.includes('/customer/account/login')),
        form.locator('button[type="submit"]').first().click(),
    ]);
}

export async function addProductToCart(page: Page) {
    const url = '/loki_functional_tests/index/addtocart'
        + '?token=' + token()
        + '&config=' + encodeURIComponent(JSON.stringify({sku: SKU}));

    const response = await page.request.get(url);
    const data = await response.json();
    expect(data.error, 'Add to cart error').toBeUndefined();
}

export async function addProductToCartOnProductPage(page: Page) {
    await page.goto('/' + PRODUCT_URL_KEY + '.html');
    const button = page.locator('#product-addtocart-button');
    await expect(button, 'Add to cart button').toBeEnabled();

    const added = page.waitForResponse(response => response.url().includes('/checkout/cart/add')
        && response.request().method() === 'POST');
    await button.click();
    await added;
    await page.waitForLoadState('networkidle').catch(() => undefined);
}

export async function loadSection(page: Page, name: string): Promise<any> {
    const response = await page.request.get(
        `/customer/section/load/?sections=${name}&force_new_section_timestamp=true`,
        {headers: {'X-Requested-With': 'XMLHttpRequest'}}
    );
    expect(response.status(), 'customer/section/load status').toBe(200);

    const data = await response.json();
    expect(data[name], `${name} section`).toBeDefined();
    return data[name];
}

/**
 * Reload customer sections in the browser, so the result ends up in local storage
 *
 * Luma reloads them through Magento_Customer/js/customer-data. Hyva only fetches sections when the
 * private_content_version cookie differs from the version in local storage, so the cookie is bumped first.
 */
export async function reloadSections(page: Page, theme: string) {
    if (theme === HYVA_THEME) {
        const version = 'playwright-' + Date.now() + '-' + Math.random().toString(36).slice(2);
        await page.evaluate(newVersion => {
            document.cookie = `private_content_version=${newVersion}; path=/`;
            window.dispatchEvent(new CustomEvent('reload-customer-section-data'));
        }, version);
        await expect.poll(
            () => page.evaluate(() => localStorage.getItem('private_content_version')),
            {message: 'Hyva stores the reloaded sections'}
        ).toBe(version);
        return;
    }

    await page.waitForFunction(() => typeof (window as any).require === 'function');
    await page.evaluate(() => new Promise(resolve => {
        (window as any).require(['Magento_Customer/js/customer-data'], (customerData: any) => {
            customerData.reload(['cart', 'customer'], true).always(() => resolve(null));
        });
    }));
}

export async function getStoredSection(page: Page, name: string): Promise<any> {
    return page.evaluate(({storageKey, sectionName}) => {
        const data = JSON.parse(localStorage.getItem(storageKey) || '{}') || {};
        return data[sectionName];
    }, {storageKey: STORAGE_KEY, sectionName: name});
}

export async function getStoredMaskedId(page: Page): Promise<string | undefined> {
    return (await getStoredSection(page, 'cart'))?.masked_id;
}

export async function graphql(request: APIRequestContext, query: string, variables: Record<string, any> = {}) {
    const response = await request.post('/graphql', {
        data: {query, variables},
        headers: {'Content-Type': 'application/json', 'Store': 'default'},
    });
    test.skip(response.status() === 404, 'GraphQL is not available');

    const body = await response.text();
    try {
        return JSON.parse(body);
    } catch (error) {
        throw new Error(`GraphQL returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }
}

export const CART_QUERY = `query cart($cartId: String!) {
    cart(cart_id: $cartId) {
        id
        total_quantity
        items { quantity product { sku } }
    }
}`;

export const ADD_TO_CART_MUTATION = `mutation addToCart($cartId: String!, $sku: String!) {
    addProductsToCart(cartId: $cartId, cartItems: [{sku: $sku, quantity: 1}]) {
        cart { id total_quantity }
        user_errors { code message }
    }
}`;
