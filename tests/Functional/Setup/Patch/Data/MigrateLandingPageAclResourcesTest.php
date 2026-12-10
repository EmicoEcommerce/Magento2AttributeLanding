<?php

declare(strict_types=1);

namespace Tweakwise\Test\Functional\Setup\Patch\Data;

use Emico\AttributeLanding\Setup\Patch\Data\MigrateLandingPageAclResources;
use Emico\CodeCept\Test\Unit;
use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\ResourceModel\Role as RoleResource;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\RoleFactory;
use Magento\Authorization\Model\RulesFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder;
use Magento\Framework\Acl\Data\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManagerInterface;
use Tweakwise\Test\Support\FunctionalTester;

class MigrateLandingPageAclResourcesTest extends Unit
{
    private const PAGE_RESOURCES = [
        'Magento_Backend::content',
        'Emico_AttributeLanding::landingpages',
        'Emico_AttributeLanding::page_management',
    ];

    protected FunctionalTester $tester;

    private ObjectManagerInterface $objectManager;

    /**
     * @var int[]
     */
    private array $roleIds = [];

    protected function _before(): void
    {
        $this->objectManager = $this->tester->getObjectManager();
    }

    protected function _after(): void
    {
        $roleResource = $this->objectManager->get(RoleResource::class);
        foreach ($this->roleIds as $roleId) {
            $role = $this->objectManager->create(Role::class);
            $roleResource->load($role, $roleId);
            $roleResource->delete($role);
        }

        $this->objectManager->get(CacheInterface::class)->clean();
    }

    public function testRoleSavedBeforeGranularResourcesExistedKeepsPageAccess(): void
    {
        $roleId = $this->createRole(self::PAGE_RESOURCES);
        $this->removeRules($roleId, MigrateLandingPageAclResources::CHILD_RESOURCES);

        foreach (MigrateLandingPageAclResources::CHILD_RESOURCES as $resource) {
            $this->tester->assertFalse($this->isAllowed($roleId, $resource), $resource . ' before patch');
        }

        $this->applyPatch();

        foreach (MigrateLandingPageAclResources::CHILD_RESOURCES as $resource) {
            $this->tester->assertTrue($this->isAllowed($roleId, $resource), $resource . ' after patch');
        }
    }

    public function testExplicitRulesAreNotOverwritten(): void
    {
        $roleId = $this->createRole([...self::PAGE_RESOURCES, 'Emico_AttributeLanding::Page_view']);

        $this->applyPatch();

        $this->tester->assertTrue($this->isAllowed($roleId, 'Emico_AttributeLanding::Page_view'));
        $this->tester->assertFalse($this->isAllowed($roleId, 'Emico_AttributeLanding::Page_save'));
        $this->tester->assertFalse($this->isAllowed($roleId, 'Emico_AttributeLanding::Page_update'));
        $this->tester->assertFalse($this->isAllowed($roleId, 'Emico_AttributeLanding::Page_delete'));
    }

    public function testRoleWithoutPageManagementStaysDenied(): void
    {
        $roleId = $this->createRole(['Magento_Backend::dashboard']);
        $this->removeRules($roleId, MigrateLandingPageAclResources::CHILD_RESOURCES);

        $this->applyPatch();

        foreach (MigrateLandingPageAclResources::CHILD_RESOURCES as $resource) {
            $this->tester->assertFalse($this->isAllowed($roleId, $resource), $resource);
        }
    }

    /**
     * @param string[] $resources
     */
    private function createRole(array $resources): int
    {
        $role = $this->objectManager->get(RoleFactory::class)->create();
        $role->setRoleName('attributelanding_acl_test_' . uniqid())
            ->setRoleType(Group::ROLE_TYPE)
            ->setUserType((string)UserContextInterface::USER_TYPE_ADMIN)
            ->setParentId(0)
            ->save();

        $roleId = (int)$role->getId();
        $this->roleIds[] = $roleId;

        $this->objectManager->get(RulesFactory::class)->create()
            ->setRoleId($roleId)
            ->setResources($resources)
            ->saveRel();

        return $roleId;
    }

    /**
     * @param string[] $resources
     */
    private function removeRules(int $roleId, array $resources): void
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $resource->getConnection()->delete(
            $resource->getTableName('authorization_rule'),
            ['role_id = ?' => $roleId, 'resource_id IN (?)' => $resources]
        );
        $this->objectManager->get(CacheInterface::class)->clean();
    }

    private function applyPatch(): void
    {
        $this->objectManager->create(MigrateLandingPageAclResources::class)->apply();
    }

    private function isAllowed(int $roleId, string $resource): bool
    {
        $builder = $this->objectManager->get(Builder::class);
        $builder->resetRuntimeAcl();

        return $builder->getAcl()->isAllowed((string)$roleId, $resource);
    }
}
