<?php
declare(strict_types=1);
namespace App\Modules\Projects;
use App\Core\{CatalogImport, HttpException};
final class ProjectImport extends CatalogImport
{
    protected const REPOSITORY = ProjectRepository::class;
    public static function columns(): array
    {
        $columns = parent::columns();
        foreach (ProjectRepository::REFERENCES as $key => $table) { $columns[$key]['help'] = $table === 'clients' ? 'Accessible client code or unambiguous name.' : 'Active user username, email or unambiguous name.'; }
        return $columns;
    }
    public static function childColumns(string $kind): array
    {
        $columns = ['project_code' => ['label' => 'Project code', 'required' => true, 'help' => 'Existing editable project code.']];
        foreach (ProjectRepository::childFields($kind) as $key => $f) { $columns[$key] = ['label' => $f['label'], 'required' => str_contains($f['rules'], 'required'), 'aliases' => [$key], 'help' => $f['help'] ?? '']; }
        if ($kind === 'zones') { $columns['parent_id']['help'] = 'Existing parent zone code in the same project. Import parents before children.'; }
        else { $columns['user_id']['help'] = 'Active user username, email or unambiguous name.'; }
        return $columns;
    }
    private static function childInput(array $row, string $kind): array
    {
        $id = ProjectRepository::resolve(trim((string) ($row['project_code'] ?? '')));
        if (!$id || !ProjectRepository::find($id, 'projects.edit')) { throw new HttpException(422, 'Choose an editable project.'); }
        $fields = ProjectRepository::childFields($kind);
        foreach ($fields as $key => $f) { if (isset($row[$key]) && is_scalar($row[$key]) && str_contains($f['rules'], 'string')) { $row[$key] = (string) $row[$key]; } }
        if ($kind === 'members') { $row['user_id'] = ProjectRepository::resolveReference('users', trim((string) ($row['user_id'] ?? ''))); }
        else {
            $parent = trim((string) ($row['parent_id'] ?? '')); $row['parent_id'] = null;
            foreach ($parent !== '' ? ProjectRepository::children($id, 'zones', 'projects.edit') : [] as $zone) { if (mb_strtolower($zone['code']) === mb_strtolower($parent)) { $row['parent_id'] = $zone['id']; break; } }
            if ($parent !== '' && !$row['parent_id']) { throw new HttpException(422, 'Parent zone must already exist in this project.'); }
        }
        return [$id, $row];
    }
    private static function validateChild(array $row, array &$ctx, string $kind): array
    {
        try { [$id, $input] = self::childInput($row, $kind); } catch (HttpException $e) { return ['reference' => $e->getMessage()]; }
        [, $errors] = ProjectRepository::validateChild($id, $kind, $input);
        $key = $id . ':' . mb_strtolower(trim((string) ($input[$kind === 'zones' ? 'code' : 'user_id'] ?? '')));
        if (isset($ctx[$kind][$key])) { $errors['duplicate'] = 'Repeated project record in the file.'; }
        $ctx[$kind][$key] = true; return $errors;
    }
    private static function saveChild(array $row, array &$ctx, string $kind): int
    {
        $errors = self::validateChild($row, $ctx, $kind);
        if ($errors) { throw new HttpException(422, implode(' ', $errors)); }
        [$id, $input] = self::childInput($row, $kind); return ProjectRepository::saveChild($id, $kind, $input);
    }
    public static function validateZones(array $row, array &$ctx): array { return self::validateChild($row, $ctx, 'zones'); }
    public static function saveZones(array $row, array &$ctx): int { return self::saveChild($row, $ctx, 'zones'); }
    public static function validateMembers(array $row, array &$ctx): array { return self::validateChild($row, $ctx, 'members'); }
    public static function saveMembers(array $row, array &$ctx): int { return self::saveChild($row, $ctx, 'members'); }
}
