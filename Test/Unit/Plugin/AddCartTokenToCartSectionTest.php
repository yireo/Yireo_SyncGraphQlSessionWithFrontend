<?php

declare(strict_types=1);

namespace Yireo\SyncGraphQlSessionWithFrontend\Test\Unit\Plugin;

use Magento\Checkout\CustomerData\Cart as CartSection;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\SyncGraphQlSessionWithFrontend\Plugin\AddCartTokenToCartSection;

class AddCartTokenToCartSectionTest extends TestCase
{
    private CheckoutSession&MockObject $checkoutSession;
    private QuoteIdToMaskedQuoteIdInterface&MockObject $quoteIdToMaskedQuoteId;
    private CartSection&MockObject $cartSection;

    protected function setUp(): void
    {
        $this->checkoutSession = $this->createMock(CheckoutSession::class);
        $this->quoteIdToMaskedQuoteId = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $this->cartSection = $this->createMock(CartSection::class);
    }

    public function testWithoutQuoteId(): void
    {
        $this->checkoutSession->method('getQuoteId')->willReturn(null);
        $this->checkoutSession->expects($this->never())->method('getQuote');
        $this->quoteIdToMaskedQuoteId->expects($this->never())->method('execute');

        $this->assertSame(['foo' => 'bar'], $this->callPlugin(['foo' => 'bar']));
    }

    #[DataProvider('getEmptyQuoteIds')]
    public function testEmptyQuoteIdIsSkipped(mixed $quoteId): void
    {
        $this->checkoutSession->method('getQuoteId')->willReturn($quoteId);
        $this->checkoutSession->expects($this->never())->method('getQuote');
        $this->quoteIdToMaskedQuoteId->expects($this->never())->method('execute');

        $this->assertSame(['foo' => 'bar'], $this->callPlugin(['foo' => 'bar']));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function getEmptyQuoteIds(): array
    {
        return [
            'null' => [null],
            'zero' => [0],
            'zero string' => ['0'],
            'empty string' => [''],
            'negative' => [-1],
        ];
    }

    public function testGuestQuoteGetsMaskedId(): void
    {
        $this->setQuote(42, null);
        $this->quoteIdToMaskedQuoteId->method('execute')->with(42)->willReturn('abc123');

        $this->assertSame(['foo' => 'bar', 'masked_id' => 'abc123'], $this->callPlugin(['foo' => 'bar']));
    }

    public function testNumericStringQuoteIdIsCastToInteger(): void
    {
        $this->setQuote('42', null);
        $this->quoteIdToMaskedQuoteId->expects($this->once())->method('execute')->with(42)->willReturn('abc123');

        $this->assertSame('abc123', $this->callPlugin([])['masked_id'] ?? null);
    }

    public function testCustomerQuoteGetsNoMaskedId(): void
    {
        $this->setQuote(42, 7);
        $this->quoteIdToMaskedQuoteId->expects($this->never())->method('execute');

        $this->assertArrayNotHasKey('masked_id', $this->callPlugin([]));
    }

    public function testCustomerQuoteWithStringCustomerIdGetsNoMaskedId(): void
    {
        $this->setQuote(42, '7');
        $this->quoteIdToMaskedQuoteId->expects($this->never())->method('execute');

        $this->assertArrayNotHasKey('masked_id', $this->callPlugin([]));
    }

    public function testMissingQuoteGetsNoMaskedId(): void
    {
        $this->setQuote(42, null);
        $this->quoteIdToMaskedQuoteId->method('execute')->willThrowException(new NoSuchEntityException());

        $this->assertSame([], $this->callPlugin([]));
    }

    public function testFailingQuoteLoadGetsNoMaskedId(): void
    {
        $this->checkoutSession->method('getQuoteId')->willReturn(42);
        $this->checkoutSession->method('getQuote')->willThrowException(new NoSuchEntityException());
        $this->quoteIdToMaskedQuoteId->expects($this->never())->method('execute');

        $this->assertSame(['foo' => 'bar'], $this->callPlugin(['foo' => 'bar']));
    }

    public function testLocalizedExceptionGetsNoMaskedId(): void
    {
        $this->setQuote(42, null);
        $this->quoteIdToMaskedQuoteId->method('execute')
            ->willThrowException(new LocalizedException(new Phrase('Failure')));

        $this->assertSame(['foo' => 'bar'], $this->callPlugin(['foo' => 'bar']));
    }

    public function testEmptyMaskedIdIsSkipped(): void
    {
        $this->setQuote(42, null);
        $this->quoteIdToMaskedQuoteId->method('execute')->willReturn('');

        $this->assertArrayNotHasKey('masked_id', $this->callPlugin([]));
    }

    public function testExistingSectionDataIsKept(): void
    {
        $this->setQuote(42, null);
        $this->quoteIdToMaskedQuoteId->method('execute')->willReturn('abc123');

        $sectionData = [
            'summary_count' => 2,
            'subtotalAmount' => 20.0,
            'items' => [['item_id' => 1], ['item_id' => 2]],
            'website_id' => '1',
        ];

        $this->assertSame($sectionData + ['masked_id' => 'abc123'], $this->callPlugin($sectionData));
    }

    private function setQuote(int|string $quoteId, int|string|null $customerId): void
    {
        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $quote->setData('customer_id', $customerId);

        $this->checkoutSession->method('getQuoteId')->willReturn($quoteId);
        $this->checkoutSession->method('getQuote')->willReturn($quote);
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function callPlugin(array $result): array
    {
        $plugin = new AddCartTokenToCartSection($this->checkoutSession, $this->quoteIdToMaskedQuoteId);
        return $plugin->afterGetSectionData($this->cartSection, $result);
    }
}
