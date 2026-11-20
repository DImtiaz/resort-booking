<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a Blade view to PDF with mPDF.
 *
 * Why mPDF and not dompdf: dompdf has no OpenType text shaping, so Bangla vowel signs and conjuncts
 * (হোটেল, ক্ষ, প্রাপ্তবয়স্ক) come out broken. mPDF shapes Bangla correctly with the bundled
 * Hind Siliguri font (resources/fonts, OFL licence), which also covers Latin text. Works offline.
 */
class PdfService
{
    public const FONT = 'hindsiliguri';

    public function make(string $view, array $data = [], string $orientation = 'P'): Mpdf
    {
        $tempDir = storage_path('app/mpdf-tmp');
        File::ensureDirectoryExists($tempDir);

        $defaultFontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $defaultFonts = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => $orientation,
            'tempDir' => $tempDir,
            'fontDir' => array_merge($defaultFontDirs, [resource_path('fonts')]),
            'fontdata' => $defaultFonts + [
                self::FONT => [
                    'R' => 'HindSiliguri-Regular.ttf',
                    'B' => 'HindSiliguri-Bold.ttf',
                    'useOTL' => 0xFF,   // OpenType layout = correct Bangla shaping
                    'useKashida' => 75,
                ],
            ],
            'default_font' => self::FONT,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 14,
        ]);
        $mpdf->SetTitle($data['title'] ?? config('app.name'));
        $mpdf->WriteHTML(view($view, $data + ['pdf' => true])->render());

        return $mpdf;
    }

    /** Inline = open in the browser's PDF viewer (phones can share/print from there). */
    public function response(string $view, array $data, string $filename, string $orientation = 'P', bool $download = false): Response
    {
        $content = $this->make($view, $data, $orientation)->Output('', Destination::STRING_RETURN);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }
}
