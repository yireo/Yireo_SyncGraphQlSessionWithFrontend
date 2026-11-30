<?php

declare(strict_types=1);

namespace Yireo\SyncGraphQlSessionWithFrontend\Test\Integration\Plugin;

use Magento\Checkout\CustomerData\Cart as CartSection;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\CustomerData\SectionPoolInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Area;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\Framework\ObjectManagerInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdMask;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Quote\Model\ResourceModel\Quote\Collection as QuoteCollection;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Yireo\SyncGraphQlSessionWithFrontend\Plugin\AddCartTokenToCartSection;

#[AppArea(Area::AREA_FRONTEND)]
#[AppIsolation(true)]
class AddCartTokenToCartSectionTest extends TestCase
{
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
    }

    public function testPluginIsRegistered(): void
    {
        $pluginList = $this->objectManager->get(PluginList::class);

        $plugins = $pluginList->get(CartSection::class, []);
        $this->assertArrayHasKey('AddCartTokenToCartSection', $plugins);
        $this->assertSame(AddCartTokenToCartSection::class, $plugins['AddCartTokenToCartSection']['instance']);

        $customerPlugins = $pluginList->get('Magento\\Customer\\CustomerData\\Customer', []);
        $this->assertArrayNotHasKey('AddCustomerTokenToCustomerSection', $customerPlugins);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testGuestQuoteGetsMaskedId(): void
    {
        $quote = $this->getGuestQuote();
        $this->getCheckoutSession()->setQuoteId($quote->getId());

        $maskedId = $this->objectManager->get(QuoteIdToMaskedQuoteIdInterface::class)->execute((int)$quote->getId());
        $this->assertNotEmpty($maskedId);

        $plugin = $this->objectManager->get(AddCartTokenToCartSection::class);
        $result = $plugin->afterGetSectionData($this->objectManager->get(CartSection::class), []);
        $this->assertSame($maskedId, $result['masked_id'] ?? null);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testGuestQuoteGetsMaskedIdInSectionData(): void
    {
        $quote = $this->getGuestQuote();
        $this->getCheckoutSession()->setQuoteId($quote->getId());

        $cartSection = $this->getCartSectionData();
        $this->assertArrayHasKey('summary_count', $cartSection);
        $this->assertNotEmpty($cartSection['masked_id'] ?? null);

        $quoteId = $this->objectManager->get(MaskedQuoteIdToQuoteIdInterface::class)
            ->execute((string)$cartSection['masked_id']);
        $this->assertSame((int)$quote->getId(), $quoteId);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testGuestQuoteWithoutMaskGetsNewMaskedId(): void
    {
        $quote = $this->getGuestQuote();
        $this->objectManager->get(QuoteIdMaskResource::class)->delete($this->getQuoteIdMask((int)$quote->getId()));
        $this->assertSame('', $this->objectManager->get(QuoteIdToMaskedQuoteIdInterface::class)
            ->execute((int)$quote->getId()));

        $this->getCheckoutSession()->setQuoteId($quote->getId());
        $cartSection = $this->getCartSectionData();

        $this->assertNotEmpty($cartSection['masked_id'] ?? null);
        $this->assertSame($this->getQuoteIdMask((int)$quote->getId())->getMaskedId(), $cartSection['masked_id']);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote_with_customer.php
     */
    public function testLoggedInCustomerGetsNoMaskedId(): void
    {
        $quote = $this->getQuote('test01');
        $this->assertNotEmpty($this->getQuoteIdMask((int)$quote->getId())->getMaskedId());

        $this->objectManager->get(CustomerSession::class)->loginById((int)$quote->getCustomerId());
        $this->getCheckoutSession()->setQuoteId($quote->getId());

        $cartSection = $this->getCartSectionData();
        $this->assertArrayHasKey('summary_count', $cartSection);
        $this->assertArrayNotHasKey('masked_id', $cartSection);
    }

    /**
     * @magentoDataFixture Magento/Sales/_files/quote_with_customer.php
     */
    public function testCustomerQuoteWithoutLoginGetsNoMaskedId(): void
    {
        $quote = $this->getQuote('test01');
        $this->assertNotEmpty($this->getQuoteIdMask((int)$quote->getId())->getMaskedId());

        $this->getCheckoutSession()->setQuoteId($quote->getId());

        $cartSection = $this->getCartSectionData();
        $this->assertArrayHasKey('summary_count', $cartSection);
        $this->assertArrayNotHasKey('masked_id', $cartSection);
    }

    /**
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testInactiveGuestQuoteGetsNoMaskedId(): void
    {
        $quote = $this->getGuestQuote();
        $quote->setIsActive(false);
        $this->objectManager->get(QuoteResource::class)->save($quote);
        $this->assertNotEmpty($this->getQuoteIdMask((int)$quote->getId())->getMaskedId());

        $this->getCheckoutSession()->setQuoteId($quote->getId());

        $cartSection = $this->getCartSectionData();
        $this->assertArrayHasKey('summary_count', $cartSection);
        $this->assertArrayNotHasKey('masked_id', $cartSection);
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoDataFixture Magento/Checkout/_files/quote_with_address_saved.php
     */
    public function testGuestQuoteGetsNoMaskedIdAfterLogin(): void
    {
        $quote = $this->getGuestQuote();
        $checkoutSession = $this->getCheckoutSession();
        $checkoutSession->setQuoteId($quote->getId());
        $this->assertNotEmpty($this->getCartSectionData()['masked_id'] ?? null);

        $this->objectManager->get(CustomerSession::class)->loginById(1);
        $checkoutSession->loadCustomerQuote();

        $cartSection = $this->getCartSectionData();
        $this->assertArrayNotHasKey('masked_id', $cartSection);
        $this->assertSame(1, (int)$checkoutSession->getQuote()->getCustomerId());
    }

    private function getCheckoutSession(): CheckoutSession
    {
        return $this->objectManager->get(CheckoutSession::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function getCartSectionData(): array
    {
        $testObjectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $testObjectManager);
        $testObjectManager->removeSharedInstance(CartSection::class);
        $sectionsData = $this->objectManager->get(SectionPoolInterface::class)->getSectionsData(['cart']);
        $this->assertArrayHasKey('cart', $sectionsData);

        return $sectionsData['cart'];
    }

    private function getQuote(string $reservedOrderId): Quote
    {
        /** @var Quote $quote */
        $quote = $this->objectManager->create(QuoteCollection::class)
            ->addFieldToFilter('reserved_order_id', $reservedOrderId)
            ->getFirstItem();
        $this->assertNotEmpty($quote->getId(), 'Quote "' . $reservedOrderId . '" not found');

        return $quote;
    }

    private function getGuestQuote(): Quote
    {
        $quote = $this->getQuote('test_order_1');
        $quote->setCustomerId(null)->setCustomerIsGuest(true);
        $this->objectManager->get(QuoteResource::class)->save($quote);

        return $quote;
    }

    private function getQuoteIdMask(int $quoteId): QuoteIdMask
    {
        $quoteIdMask = $this->objectManager->get(QuoteIdMaskFactory::class)->create();
        $this->objectManager->get(QuoteIdMaskResource::class)->load($quoteIdMask, $quoteId, 'quote_id');

        return $quoteIdMask;
    }
}
