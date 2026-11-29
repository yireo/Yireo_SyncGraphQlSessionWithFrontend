<?php

declare(strict_types=1);

namespace Yireo\SyncGraphQlSessionWithFrontend\Test\Integration\Plugin;

use Magento\Checkout\CustomerData\Cart as CartSection;
use Magento\Framework\App\Area;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class PluginAreaTest extends TestCase
{
    #[AppArea(Area::AREA_GRAPHQL)]
    public function testPluginIsNotRegisteredInGraphQl(): void
    {
        $this->assertPluginIsNotRegistered();
    }

    #[AppArea(Area::AREA_ADMINHTML)]
    public function testPluginIsNotRegisteredInAdminhtml(): void
    {
        $this->assertPluginIsNotRegistered();
    }

    #[AppArea(Area::AREA_WEBAPI_REST)]
    public function testPluginIsNotRegisteredInRest(): void
    {
        $this->assertPluginIsNotRegistered();
    }

    private function assertPluginIsNotRegistered(): void
    {
        $plugins = Bootstrap::getObjectManager()->get(PluginList::class)->get(CartSection::class, []);
        $this->assertArrayNotHasKey('AddCartTokenToCartSection', $plugins);
    }
}
