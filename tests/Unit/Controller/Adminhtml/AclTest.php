<?php

declare(strict_types=1);

namespace Tweakwise\Test\Unit\Controller\Adminhtml;

use Emico\AttributeLanding\Controller\Adminhtml\OverviewPage\Delete as OverviewPageDelete;
use Emico\AttributeLanding\Controller\Adminhtml\OverviewPage\Edit as OverviewPageEdit;
use Emico\AttributeLanding\Controller\Adminhtml\OverviewPage\Index as OverviewPageIndex;
use Emico\AttributeLanding\Controller\Adminhtml\OverviewPage\NewAction as OverviewPageNewAction;
use Emico\AttributeLanding\Controller\Adminhtml\OverviewPage\Save as OverviewPageSave;
use Emico\AttributeLanding\Controller\Adminhtml\Page\Delete as PageDelete;
use Emico\AttributeLanding\Controller\Adminhtml\Page\Duplicate as PageDuplicate;
use Emico\AttributeLanding\Controller\Adminhtml\Page\Edit as PageEdit;
use Emico\AttributeLanding\Controller\Adminhtml\Page\Index as PageIndex;
use Emico\AttributeLanding\Controller\Adminhtml\Page\NewAction as PageNewAction;
use Emico\AttributeLanding\Controller\Adminhtml\Page\Save as PageSave;
use Emico\AttributeLanding\Controller\Adminhtml\Page\UploadHeaderImage as PageUploadHeaderImage;
use Emico\AttributeLanding\Controller\Adminhtml\Page\UploadImage as PageUploadImage;
use Emico\CodeCept\Test\Unit;
use Magento\Backend\App\AbstractAction;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Mockery;
use Mockery\MockInterface;
use ReflectionClass;
use Tweakwise\Test\Support\UnitTester;

class AclTest extends Unit
{
    protected UnitTester $tester;

    /**
     * @dataProvider controllerProvider
     * @param class-string<AbstractAction> $controllerClass
     * @param array<string, mixed> $params
     * @param string[] $grantedResources
     */
    public function testControllerIsAllowedWithRequiredResource(
        string $controllerClass,
        array $params,
        array $grantedResources,
        bool $expected
    ): void {
        $authorization = Mockery::mock(AuthorizationInterface::class);
        $authorization->shouldReceive('isAllowed')
            ->andReturnUsing(static fn (string $resource): bool => in_array($resource, $grantedResources, true));

        $request = Mockery::mock(RequestInterface::class);
        $request->shouldReceive('getParam')
            ->andReturnUsing(static fn (string $key) => $params[$key] ?? null);

        $this->assertSame($expected, $this->isAllowed($controllerClass, $authorization, $request));
    }

    /**
     * @return array<string, array{class-string, array<string, mixed>, string[], bool}>
     */
    public static function controllerProvider(): array
    {
        $admin = ['Magento_Backend::admin'];
        $view = 'Emico_AttributeLanding::Page_view';
        $update = 'Emico_AttributeLanding::Page_update';
        $save = 'Emico_AttributeLanding::Page_save';
        $delete = 'Emico_AttributeLanding::Page_delete';
        $overview = 'Emico_AttributeLanding::overviewpage_management';

        return [
            'page index denied for admin-only role' => [PageIndex::class, [], $admin, false],
            'page index allowed with view' => [PageIndex::class, [], [$view], true],
            'page edit denied for admin-only role' => [PageEdit::class, [], $admin, false],
            'page edit allowed with view' => [PageEdit::class, [], [$view], true],
            'page new denied with view' => [PageNewAction::class, [], [$view], false],
            'page new allowed with save' => [PageNewAction::class, [], [$save], true],
            'page duplicate denied with update' => [PageDuplicate::class, ['page_id' => 1], [$update], false],
            'page duplicate allowed with save' => [PageDuplicate::class, ['page_id' => 1], [$save], true],
            'page delete denied for admin-only role' => [PageDelete::class, ['page_id' => 1], $admin, false],
            'page delete denied with save' => [PageDelete::class, ['page_id' => 1], [$save, $update], false],
            'page delete allowed with delete' => [PageDelete::class, ['page_id' => 1], [$delete], true],
            'page save new denied for admin-only role' => [PageSave::class, [], $admin, false],
            'page save new denied with update' => [PageSave::class, [], [$update], false],
            'page save new allowed with save' => [PageSave::class, [], [$save], true],
            'page save existing denied with save' => [PageSave::class, ['page_id' => 1], [$save], false],
            'page save existing allowed with update' => [PageSave::class, ['page_id' => 1], [$update], true],
            'page upload image denied for admin-only role' => [PageUploadImage::class, [], $admin, false],
            'page upload image allowed with save' => [PageUploadImage::class, [], [$save], true],
            'page upload image allowed with update' => [PageUploadImage::class, [], [$update], true],
            'page upload header denied with view' => [PageUploadHeaderImage::class, [], [$view], false],
            'page upload header allowed with save' => [PageUploadHeaderImage::class, [], [$save], true],
            'page upload header allowed with update' => [PageUploadHeaderImage::class, [], [$update], true],
            'overview index denied for admin-only role' => [OverviewPageIndex::class, [], $admin, false],
            'overview index allowed' => [OverviewPageIndex::class, [], [$overview], true],
            'overview edit allowed' => [OverviewPageEdit::class, [], [$overview], true],
            'overview new allowed' => [OverviewPageNewAction::class, [], [$overview], true],
            'overview delete denied for admin-only role' => [OverviewPageDelete::class, [], $admin, false],
            'overview delete allowed' => [OverviewPageDelete::class, [], [$overview], true],
            'overview save denied for admin-only role' => [OverviewPageSave::class, [], $admin, false],
            'overview save allowed' => [OverviewPageSave::class, [], [$overview], true],
        ];
    }

    /**
     * @param class-string<AbstractAction> $controllerClass
     */
    private function isAllowed(
        string $controllerClass,
        AuthorizationInterface|MockInterface $authorization,
        RequestInterface|MockInterface $request
    ): bool {
        $reflection = new ReflectionClass($controllerClass);
        $controller = $reflection->newInstanceWithoutConstructor();

        $reflection->getProperty('_authorization')->setValue($controller, $authorization);
        $reflection->getProperty('_request')->setValue($controller, $request);

        return $reflection->getMethod('_isAllowed')->invoke($controller);
    }
}
