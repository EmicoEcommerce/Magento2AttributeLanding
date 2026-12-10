<?php

declare(strict_types=1);

namespace Emico\AttributeLanding\Setup\Patch\Data;

use Magento\Framework\Acl\Data\CacheInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Roles saved before the granular page resources existed have no rule rows for them, which Magento treats as
 * denied. Copy the role's "Manage pages" permission onto those missing rows so existing roles keep their access
 * now that the admin controllers check the granular resources.
 */
class MigrateLandingPageAclResources implements DataPatchInterface
{
    public const PARENT_RESOURCE = 'Emico_AttributeLanding::page_management';
    public const CHILD_RESOURCES = [
        'Emico_AttributeLanding::Page_view',
        'Emico_AttributeLanding::Page_update',
        'Emico_AttributeLanding::Page_save',
        'Emico_AttributeLanding::Page_delete',
    ];

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param CacheInterface $aclDataCache
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CacheInterface $aclDataCache
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): MigrateLandingPageAclResources
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('authorization_rule');

        $parentRules = $connection->fetchAll(
            $connection->select()
                ->from($table, ['role_id', 'permission'])
                ->where('resource_id = ?', self::PARENT_RESOURCE)
        );

        $existingRules = $connection->fetchAll(
            $connection->select()
                ->from($table, ['role_id', 'resource_id'])
                ->where('resource_id IN (?)', self::CHILD_RESOURCES)
        );

        $existing = [];
        foreach ($existingRules as $rule) {
            $existing[$rule['role_id']][$rule['resource_id']] = true;
        }

        $rows = [];
        foreach ($parentRules as $parentRule) {
            foreach (self::CHILD_RESOURCES as $resource) {
                if (isset($existing[$parentRule['role_id']][$resource])) {
                    continue;
                }

                $rows[] = [
                    'role_id' => $parentRule['role_id'],
                    'resource_id' => $resource,
                    'privileges' => null,
                    'permission' => $parentRule['permission'],
                ];
            }
        }

        if ($rows) {
            $connection->insertMultiple($table, $rows);
            $this->aclDataCache->clean();
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
