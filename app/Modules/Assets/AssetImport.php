<?php
declare(strict_types=1);
namespace App\Modules\Assets;
use App\Core\CatalogImport;
final class AssetImport extends CatalogImport
{
    protected const REPOSITORY = AssetRepository::class;
    public static function columns(): array
    {
        $columns = parent::columns();
        $columns['name']['aliases'] = ['name'];
        $columns['custodian_user_id']['aliases'] = ['custodian', 'custodian username', 'custodian email'];
        $columns['warranty_until']['aliases'] = ['warranty end date', 'warranty end'];
        $columns['next_maintenance_at']['aliases'] = ['next maintenance date', 'next maintenance'];
        return $columns;
    }
    protected static function input(array $row): array
    {
        if (isset($row['status']) && mb_strtolower(trim((string) $row['status'])) === 'under maintenance') { $row['status'] = 'maintenance'; }
        return parent::input($row);
    }
}
