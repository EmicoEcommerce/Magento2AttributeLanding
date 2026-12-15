<?php

declare(strict_types=1);

namespace Tweakwise\Test\Unit\Observer;

use Emico\AttributeLanding\Api\Data\LandingPageInterface;
use Emico\AttributeLanding\Api\Data\OverviewPageInterface;
use Emico\AttributeLanding\Block\OverviewPage\View as OverviewPageView;
use Emico\AttributeLanding\Model\Config;
use Emico\AttributeLanding\Model\LandingPage;
use Emico\AttributeLanding\Model\LandingPageContext;
use Emico\AttributeLanding\Observer\SeoObserver;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Framework\App\Request\Http as MagentoHttpRequest;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class SeoObserverTest extends TestCase
{
    private ?string $canonicalUrl = null;

    public function testStoreConfigurationIsPreservedWhenPageRobotsIsEmpty(): void
    {
        $pageConfig = $this->createPageConfig();
        $pageConfig->expects($this->never())->method('setRobots');

        $this->executeObserver($pageConfig, '');
    }

    public function testPageRobotsOverridesStoreConfigurationWhenConfigured(): void
    {
        $pageConfig = $this->createPageConfig();
        $pageConfig->expects($this->once())
            ->method('setRobots')
            ->with('NOINDEX,NOFOLLOW');

        $this->executeObserver($pageConfig, 'NOINDEX,NOFOLLOW');
    }

    public function testCanonicalUrlContainsCategoryUrlSuffixWhenAppendingIsEnabled(): void
    {
        $this->assertSame(
            'https://example.com/red-shoes.html',
            $this->getLandingPageCanonical($this->createLandingPage('red-shoes', true, '.html'))
        );
    }

    public function testCanonicalUrlHasNoSuffixWhenAppendingIsDisabled(): void
    {
        $this->assertSame(
            'https://example.com/red-shoes',
            $this->getLandingPageCanonical($this->createLandingPage('red-shoes', false, '.html'))
        );
    }

    public function testConfiguredCanonicalUrlIsUsedUnchanged(): void
    {
        $landingPage = $this->createLandingPage('red-shoes', true, '.html');
        $landingPage->method('getCanonicalUrl')->willReturn('https://example.com/custom');

        $this->assertSame('https://example.com/custom', $this->getLandingPageCanonical($landingPage));
    }

    public function testCanonicalUrlFallsBackToUrlPathForOtherLandingPageImplementations(): void
    {
        /** @var LandingPageInterface&MockObject $landingPage */
        $landingPage = $this->createMock(LandingPageInterface::class);
        $landingPage->method('getUrlPath')->willReturn('red-shoes');
        $landingPage->method('getRobots')->willReturn('');

        $this->assertSame('https://example.com/red-shoes', $this->getLandingPageCanonical($landingPage));
    }

    /**
     * @return LandingPage&MockObject
     */
    private function createLandingPage(string $urlPath, bool $appendSuffix, string $suffix): LandingPage
    {
        /** @var Config&MockObject $config */
        $config = $this->createMock(Config::class);
        $config->method('isAppendCategoryUrlSuffix')->willReturn($appendSuffix);
        $config->method('getCategoryUrlSuffix')->willReturn($suffix);

        /** @var LandingPage&MockObject $landingPage */
        $landingPage = $this->getMockBuilder(LandingPage::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getUrlPath', 'getCanonicalUrl', 'getCategoryId', 'getRobots'])
            ->getMock();
        $landingPage->method('getUrlPath')->willReturn($urlPath);
        $landingPage->method('getRobots')->willReturn('');

        $property = new ReflectionProperty(LandingPage::class, 'config');
        $property->setAccessible(true);
        $property->setValue($landingPage, $config);

        return $landingPage;
    }

    private function getLandingPageCanonical(LandingPageInterface $landingPage): ?string
    {
        $pageConfig = $this->createPageConfig();
        $pageConfig->method('addRemotePageAsset')
            ->with($this->anything(), 'canonical')
            ->willReturnCallback(function (string $url): void {
                $this->canonicalUrl = $url;
            });

        /** @var Store&MockObject $store */
        $store = $this->createMock(Store::class);
        $store->method('getUrl')->willReturnCallback(
            static fn (mixed ...$args): string => 'https://example.com/' . $args[1]['_direct']
        );

        /** @var StoreManagerInterface&MockObject $storeManager */
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        /** @var LandingPageContext&MockObject $landingPageContext */
        $landingPageContext = $this->createMock(LandingPageContext::class);
        $landingPageContext->method('getLandingPage')->willReturn($landingPage);

        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getBlock')->willReturn(false);
        $block = $this->createMock(OverviewPageView::class);
        $block->method('getLayout')->willReturn($layout);

        $observer = new SeoObserver(
            $pageConfig,
            $this->createMock(Config::class),
            $landingPageContext,
            $this->createMock(CategoryRepositoryInterface::class),
            $storeManager,
            $this->createMock(MagentoHttpRequest::class)
        );
        $observer->execute(new Observer(['block' => $block]));

        return $this->canonicalUrl;
    }

    private function createPageConfig(): PageConfig
    {
        /** @var PageConfig&MockObject $pageConfig */
        $pageConfig = $this->createMock(PageConfig::class);
        $pageConfig->method('getTitle')->willReturn($this->createMock(Title::class));

        return $pageConfig;
    }

    private function executeObserver(PageConfig $pageConfig, string $robots): void
    {
        /** @var OverviewPageInterface&MockObject $overviewPage */
        $overviewPage = $this->createMock(OverviewPageInterface::class);
        $overviewPage->method('getRobots')->willReturn($robots);

        /** @var LandingPageContext&MockObject $landingPageContext */
        $landingPageContext = $this->createMock(LandingPageContext::class);
        $landingPageContext->method('getLandingPage')->willReturn(null);
        $landingPageContext->method('getOverviewPage')->willReturn($overviewPage);

        /** @var LayoutInterface&MockObject $layout */
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getBlock')->with('page.main.title')->willReturn(false);

        /** @var OverviewPageView&MockObject $block */
        $block = $this->createMock(OverviewPageView::class);
        $block->method('getLayout')->willReturn($layout);

        $observer = new SeoObserver(
            $pageConfig,
            $this->createMock(Config::class),
            $landingPageContext,
            $this->createMock(CategoryRepositoryInterface::class),
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(MagentoHttpRequest::class)
        );

        $observer->execute(new Observer(['block' => $block]));
    }
}
