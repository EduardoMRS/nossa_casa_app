import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('Treasury exposes payment gateway configuration for Stripe, PayPal, Asaas and PagSeguro', () => {
    const treasury = readFileSync(
        new URL('../../resources/js/pages/Admin/Treasury.vue', import.meta.url),
        'utf8',
    );
    assert.match(treasury, /data-test="payment-gateways-section"/);
    assert.match(treasury, /\/dashboard\/treasury\/gateways/);
    assert.match(treasury, /value="stripe"/);
    assert.match(treasury, /value="paypal"/);
    assert.match(treasury, /value="asaas"/);
    assert.match(treasury, /value="pagseguro"/);
});

test('Store and Coupons admin screens use standardized components and public storefront supports checkout + coupons', () => {
    const adminStore = readFileSync(
        new URL('../../resources/js/pages/Admin/Store.vue', import.meta.url),
        'utf8',
    );
    const adminCoupons = readFileSync(
        new URL('../../resources/js/pages/Admin/Coupons.vue', import.meta.url),
        'utf8',
    );
    const publicStore = readFileSync(
        new URL('../../resources/js/pages/Store/Index.vue', import.meta.url),
        'utf8',
    );

    assert.match(adminStore, /AdminPageHeader/);
    assert.match(adminStore, /AdminDataTable/);
    assert.match(adminStore, /AppModal/);
    assert.match(adminStore, /promotion_active/);
    assert.match(adminStore, /max_per_document/);

    assert.match(adminCoupons, /AdminPageHeader/);
    assert.match(adminCoupons, /AdminDataTable/);
    assert.match(adminCoupons, /AppModal/);
    assert.match(adminCoupons, /type_free/);

    assert.match(publicStore, /PublicHeader/);
    assert.match(publicStore, /\/api\/coupons\/validate/);
    assert.match(publicStore, /full_exemption_badge/);
    assert.match(publicStore, /data-test="store-reservation-only-banner"/);
    assert.match(adminStore, /data-test="store-sales-summary"/);
    assert.match(adminStore, /tracking_code/);
    assert.match(adminStore, /tracking_url/);

    const header = readFileSync(
        new URL('../../resources/js/components/PublicHeader.vue', import.meta.url),
        'utf8',
    );
    assert.match(header, /hasActiveStore/);

    const workspace = readFileSync(
        new URL('../../resources/js/pages/settings/Workspace.vue', import.meta.url),
        'utf8',
    );
    assert.match(workspace, /data-test="workspace-store-orders"/);
    assert.match(workspace, /tracking_url/);
});
