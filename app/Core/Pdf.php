<?php
declare(strict_types=1);

namespace App\Core;

use Mpdf\Mpdf;

/** mPDF factory with the house style (header/footer, fonts, temp dir inside storage/). */
final class Pdf
{
    public static function make(string $format = 'A4', array $config = []): Mpdf
    {
        $tmp = BASE_PATH . '/storage/tmp/mpdf';
        if (!is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        $pdf = new Mpdf($config + [
            'format' => $format,
            'tempDir' => $tmp,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 22,
            'margin_bottom' => 14,
            'margin_header' => 6,
            'margin_footer' => 6,
            'default_font' => 'dejavusans',
            'default_font_size' => 8,
        ]);
        $logo = BASE_PATH . '/public/assets/img/logo.png';
        $pdf->SetHTMLHeader('<table width="100%" style="border-bottom:1px solid #CACAC5;"><tr>'
            . '<td width="50%"><img src="' . $logo . '" height="22"></td>'
            . '<td width="50%" style="text-align:right;color:#6B6B68;font-size:7pt;">' . e(setting('company.name', 'ALU ADAMS')) . '</td>'
            . '</tr></table>');
        $pdf->SetHTMLFooter('<table width="100%" style="color:#6B6B68;font-size:7pt;"><tr>'
            . '<td>Printed by ' . e(user('name') ?? 'system') . ' · ' . date('d-M-Y H:i') . '</td>'
            . '<td style="text-align:right;">Page {PAGENO} of {nbpg}</td></tr></table>');
        return $pdf;
    }

    /**
     * Company paper-form frame (doc 10 §2): the body draws the title band (View pdf/title), so there is no
     * running header; the footer carries the reference, revision, form number (setting pdf.<type>.form_no) and pages.
     */
    public static function document(string $type, string $reference, ?string $revision = null, string $format = 'A4'): Mpdf
    {
        $pdf = self::make($format, ['margin_top' => 8, 'margin_bottom' => 16, 'margin_footer' => 5]);
        $pdf->SetHTMLHeader('');
        $formNo = (string) setting('pdf.' . $type . '.form_no', '');
        $pdf->SetHTMLFooter('<table width="100%" style="color:#6B6B68;font-size:7pt;border-top:0.5px solid #CACAC5;"><tr>'
            . '<td width="40%">' . e($reference) . ($revision !== null ? ' · ' . e(t('Rev')) . ' ' . e($revision) : '') . '</td>'
            . '<td width="30%" style="text-align:center;">' . ($formNo !== '' ? e(t('Form #')) . ' ' . e($formNo) : '') . '</td>'
            . '<td width="30%" style="text-align:right;">' . e(t('Page')) . ' {PAGENO} / {nbpg}</td></tr>'
            . '<tr><td colspan="3">' . e(t('Printed by')) . ' ' . e(user('name') ?? 'system') . ' · ' . date('d-M-Y H:i') . '</td></tr></table>');
        return $pdf;
    }
}
