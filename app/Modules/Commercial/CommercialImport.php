<?php
declare(strict_types=1);
namespace App\Modules\Commercial;
use App\Core\{CatalogImport, HttpException};
use App\Modules\Products\ProductRepository;
final class CommercialImport extends CatalogImport
{
    protected const REPOSITORY = LeadRepository::class;
    public static function columns(): array
    {
        $c = parent::columns(); $c['sales_user_id']['help'] = $c['estimator_user_id']['help'] = 'Active username, email or unambiguous name.'; return $c;
    }
    public static function itemColumns(): array
    {
        $c = ['number' => ['label' => 'Quotation number', 'required' => true], 'revision' => ['label' => 'Revision', 'required' => true]];
        foreach (QuotationRepository::itemFields() as $key => $f) { $c[$key] = ['label' => $f['label'], 'required' => str_contains($f['rules'], 'required'), 'aliases' => [$key], 'help' => $f['help'] ?? '']; }
        $c['product_id']['help'] = 'Accessible product code, or leave blank for a custom line.';
        $c['pricing_basis']['help'] = 'area (m²), length, perimeter, piece or manual. Blank means manual: the Billable quantity column is used.';
        return $c;
    }
    private static function itemInput(array $row): array
    {
        $q = self::quote($row); $value = trim((string) ($row['product_id'] ?? ''));
        $row['product_id'] = $value !== '' ? ProductRepository::resolve($value) : null;
        if ($value !== '' && !$row['product_id']) { throw new HttpException(422, 'Product is missing or inaccessible.'); }
        foreach (['description', 'unit', 'pricing_basis'] as $key) { if (isset($row[$key]) && is_scalar($row[$key])) { $row[$key] = (string) $row[$key]; } }
        if (isset($row['pricing_basis'])) {
            $basis = strtolower(trim($row['pricing_basis']));
            $row['pricing_basis'] = ['m2' => 'area', 'm²' => 'area', 'sqm' => 'area', 'm' => 'length', 'lm' => 'length', 'pcs' => 'piece', 'pieces' => 'piece', 'nr' => 'piece'][$basis] ?? $basis;
        }
        return [$q, $row];
    }
    private static function quote(array $row): int
    {
        $id = self::resolveQuote((string) ($row['number'] ?? ''), (string) ($row['revision'] ?? ''));
        if (!$id || !QuotationRepository::editable($id)) { throw new HttpException(422, 'Choose an editable draft quotation and revision.'); }
        return $id;
    }
    private static function resolveQuote(string $number, string $revision): ?int
    {
        // Lookup resides in the quotation repository.
        return QuotationRepository::resolve($number, $revision);
    }
    public static function validateItem(array $row, array &$ctx): array
    {
        try { [, $input] = self::itemInput($row); } catch (HttpException $e) { return ['quotation' => $e->getMessage()]; }
        [, $errors] = QuotationRepository::validateItem($input); return $errors;
    }
    public static function saveItem(array $row, array &$ctx): int
    {
        [$id, $input] = self::itemInput($row); return QuotationRepository::saveItem($id, $input);
    }
}
