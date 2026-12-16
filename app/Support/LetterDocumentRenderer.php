<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

final class LetterDocumentRenderer
{
    // Dompdf's line boxes differ from the browser's 1em line-height basis.
    private const DOMPDF_LINE_HEIGHT_SCALE = 1.28;

    private const DEFAULT_PAGE_MARGIN_MM = 22;

    private const SECTION_CONTENT_GAP_MM = 6;

    private const PDF_FONT_FAMILIES = [
        'times new roman' => 'Times',
        'arial' => 'Helvetica',
        'calibri' => 'DejaVu Sans',
        'georgia' => 'DejaVu Serif',
        'courier new' => 'Courier',
        'verdana' => 'DejaVu Sans',
    ];

    public function renderPdf(string $bodyHtml, string $headerHtml = '', string $footerHtml = ''): string
    {
        $bodyHtml = $this->addPdfListMarkers($bodyHtml);
        $bodyHtml = $this->normalizePdfFontFamilies($this->normalizePdfLineHeights($bodyHtml));
        $headerHtml = $this->normalizePdfFontFamilies($headerHtml);
        $footerHtml = $this->normalizePdfFontFamilies($footerHtml);
        $hasHeader = trim($headerHtml) !== '';
        $hasFooter = trim($footerHtml) !== '';
        $hasHeaderArtwork = str_contains($headerHtml, 'data-template-artwork="header"');
        $hasFooterArtwork = str_contains($footerHtml, 'data-template-artwork="footer"');
        $hasArtwork = $hasHeaderArtwork || $hasFooterArtwork;
        $sectionHeights = $hasHeader || $hasFooter
            ? $this->measureSectionHeights(
                $headerHtml,
                $footerHtml,
                $hasHeaderArtwork,
                $hasFooterArtwork,
                $hasArtwork,
            )
            : ['header' => 0.0, 'footer' => 0.0];
        $topMargin = $hasHeader
            ? max(self::DEFAULT_PAGE_MARGIN_MM, $this->pointsToMillimeters($sectionHeights['header']) + self::SECTION_CONTENT_GAP_MM)
            : self::DEFAULT_PAGE_MARGIN_MM;
        $bottomMargin = $hasFooter
            ? max(self::DEFAULT_PAGE_MARGIN_MM, $this->pointsToMillimeters($sectionHeights['footer']) + self::SECTION_CONTENT_GAP_MM)
            : self::DEFAULT_PAGE_MARGIN_MM;

        $renderer = new Dompdf($this->createOptions());
        $renderer->loadHtml($this->buildDocumentHtml(
            $bodyHtml,
            $headerHtml,
            $footerHtml,
            $hasHeader,
            $hasFooter,
            $hasHeaderArtwork,
            $hasFooterArtwork,
            $hasArtwork,
            $topMargin,
            $bottomMargin,
        ), 'UTF-8');
        $renderer->setPaper('A4', 'portrait');
        $renderer->render();

        return $renderer->output();
    }

    private function addPdfListMarkers(string $bodyHtml): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><div id="letter-pdf-body-content">'.$bodyHtml.'</div>',
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        if (! $loaded) {
            throw new RuntimeException('The letter body could not be prepared for PDF list numbering.');
        }

        $xpath = new DOMXPath($document);
        $container = $xpath->query('//*[@id="letter-pdf-body-content"]')->item(0);
        if (! $container) {
            throw new RuntimeException('The PDF letter body container is missing.');
        }

        foreach ($xpath->query(
            './/li[@data-letter-list-number and not(@data-letter-list-container="true")]',
            $container,
        ) as $listItem) {
            if (! $listItem instanceof DOMElement) {
                continue;
            }

            $marker = $document->createElement('span');
            $classes = ['letter-pdf-list-marker'];
            foreach ([
                'data-letter-marker-bold' => 'letter-pdf-list-marker-bold',
                'data-letter-marker-italic' => 'letter-pdf-list-marker-italic',
                'data-letter-marker-underline' => 'letter-pdf-list-marker-underline',
            ] as $attribute => $class) {
                if ($listItem->getAttribute($attribute) === 'true') {
                    $classes[] = $class;
                }
            }
            $marker->setAttribute('class', implode(' ', $classes));

            $marker->appendChild($document->createTextNode(
                $listItem->getAttribute('data-letter-list-number').".\u{00A0}\u{00A0}",
            ));
            $listItem->insertBefore($marker, $listItem->firstChild);
        }

        $html = '';
        foreach ($container->childNodes as $child) {
            $serialized = $document->saveHTML($child);
            if ($serialized === false) {
                throw new RuntimeException('The PDF letter body could not be serialized.');
            }
            $html .= $serialized;
        }

        return $html;
    }

    /**
     * @return array{header: float, footer: float}
     */
    private function measureSectionHeights(
        string $headerHtml,
        string $footerHtml,
        bool $hasHeaderArtwork,
        bool $hasFooterArtwork,
        bool $hasArtwork,
    ): array {
        $heights = ['header' => 0.0, 'footer' => 0.0];
        $renderer = new Dompdf($this->createOptions());
        $renderer->loadHtml($this->buildDocumentHtml(
            '',
            $headerHtml,
            $footerHtml,
            trim($headerHtml) !== '',
            trim($footerHtml) !== '',
            $hasHeaderArtwork,
            $hasFooterArtwork,
            $hasArtwork,
            self::DEFAULT_PAGE_MARGIN_MM,
            self::DEFAULT_PAGE_MARGIN_MM,
        ), 'UTF-8');
        $renderer->setPaper('A4', 'portrait');
        $renderer->setCallbacks([[
            'event' => 'begin_page_render',
            'f' => static function ($page) use (&$heights): void {
                foreach ($page->get_subtree() as $frame) {
                    $node = $frame->get_node();
                    if (! $node instanceof \DOMElement) {
                        continue;
                    }

                    $classes = preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [];
                    foreach (['header', 'footer'] as $section) {
                        if (\in_array('letter-pdf-'.$section, $classes, true)) {
                            $heights[$section] = max($heights[$section], $frame->get_margin_height());
                        }
                    }
                }
            },
        ]]);
        $renderer->render();

        return $heights;
    }

    private function createOptions(): Options
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isJavascriptEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setTempDir(storage_path('framework/cache/data'));
        // Embed full fonts instead of relying on Dompdf's temporary subset files.
        $options->setIsFontSubsettingEnabled(false);

        return $options;
    }

    private function buildDocumentHtml(
        string $bodyHtml,
        string $headerHtml,
        string $footerHtml,
        bool $hasHeader,
        bool $hasFooter,
        bool $hasHeaderArtwork,
        bool $hasFooterArtwork,
        bool $hasArtwork,
        float $topMargin,
        float $bottomMargin,
    ): string {
        $horizontalMargin = $hasArtwork ? '0' : '20mm';
        $header = $hasHeader
            ? '<header class="letter-pdf-header">'.$headerHtml.'</header>'
            : '';
        $footer = $hasFooter
            ? '<footer class="letter-pdf-footer">'.$footerHtml.'</footer>'
            : '';

        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            .'@page { margin: '.$this->formatMillimeters($topMargin).' '.$horizontalMargin.' '.$this->formatMillimeters($bottomMargin).'; }'
            .'body { margin: 0 '.($hasArtwork ? '20mm' : '0').'; color: #293650; font-family: "Times", serif; font-size: 11pt; line-height: '.number_format(1.55 / self::DOMPDF_LINE_HEIGHT_SCALE, 3, '.', '').'; }'
            .'img { max-width: 100%; height: auto; }'
            .($hasHeader ? '.letter-pdf-header { position: fixed; top: -'.$this->formatMillimeters($topMargin).'; left: '.($hasHeaderArtwork ? '0' : '20mm').'; right: '.($hasHeaderArtwork ? '0' : '20mm').'; width: '.($hasHeaderArtwork ? '210mm' : 'auto').'; overflow: visible; margin: 0; padding: 0; font-family: "Times", serif; font-size: 10pt; line-height: 1.3; }' : '')
            .($hasFooter ? '.letter-pdf-footer { position: fixed; right: '.($hasFooterArtwork ? '0' : '20mm').'; bottom: -'.$this->formatMillimeters($bottomMargin).'; left: '.($hasFooterArtwork ? '0' : '20mm').'; width: '.($hasFooterArtwork ? '210mm' : 'auto').'; overflow: visible; margin: 0; padding: 0; font-family: "Times", serif; font-size: 10pt; line-height: 1.3; }' : '')
            .'.letter-pdf-header *, .letter-pdf-footer * { margin: 0; padding: 0; }'
            .($hasHeaderArtwork ? '.letter-pdf-header img[data-template-artwork="header"] { display: block; width: 100%; max-width: none; height: auto; margin: 0; padding: 0; }' : '')
            .($hasFooterArtwork ? '.letter-pdf-footer img[data-template-artwork="footer"] { display: block; width: 100%; max-width: none; height: auto; margin: 0; padding: 0; }' : '')
            .'.letter-pdf-body * { margin: 0; padding: 0; }'
            .'.letter-pdf-body p { margin-bottom: 7.8pt; }'
            .'.letter-pdf-body ul, .letter-pdf-body ol { max-width: 100%; margin: 0 0 7.8pt; padding-left: 18pt; list-style-position: outside; }'
            .'.letter-pdf-body ul { list-style-type: disc; }'
            .'.letter-pdf-body ol { list-style: none; }'
            .'.letter-pdf-body ol li { position: relative; }'
            .'.letter-pdf-body .letter-pdf-list-marker { position: relative; left: -3pt; display: inline-block; width: 0; text-align: right; white-space: nowrap; }'
            .'.letter-pdf-body .letter-pdf-list-marker-bold { font-weight: 700; }'
            .'.letter-pdf-body .letter-pdf-list-marker-italic { font-style: italic; }'
            .'.letter-pdf-body .letter-pdf-list-marker-underline { text-decoration: underline; }'
            .'.letter-pdf-body blockquote { margin: 0 0 7.8pt 18pt; }'
            .'.letter-pdf-body ul ul, .letter-pdf-body ul ol, .letter-pdf-body ol ul, .letter-pdf-body ol ol { margin-bottom: 0; }'
            .'.letter-pdf-body li { margin: 0; padding: 0; page-break-inside: avoid; }'
            .'.letter-pdf-body img { display: block; margin: 4.8pt 0; }'
            .'table { border-collapse: collapse; width: 100%; }'
            .'th, td { border: 1px solid #cbd2df; padding: 6px; }'
            .'.letter-template-table { width: 100%; max-width: 100%; table-layout: fixed; border-collapse: collapse; margin: 0 0 7.8pt; }'
            .'.letter-template-table td { min-width: 0; border: 1px solid #cbd2df; padding: 3pt; vertical-align: top; overflow-wrap: anywhere; }'
            .'.letter-details-table { table-layout: fixed; border-collapse: collapse; margin: 0 0 7.8pt; }'
            .'.letter-details-table th, .letter-details-table td { border: 0; padding: 0; vertical-align: top; }'
            .'.letter-details-table th { width: 30%; font-weight: bold; text-align: right; }'
            .'.letter-space-between { table-layout: fixed; border-collapse: collapse; margin: 0 0 7.8pt; }'
            .'.letter-space-between td { border: 0; padding: 0; vertical-align: top; }'
            .'.letter-space-between td:first-child { text-align: left; }'
            .'.letter-space-between td:last-child { text-align: right; }'
            .'blockquote { border-left: 3px solid #9aa4b4; margin-left: 0; padding-left: 12px; }'
            .'</style></head><body>'.$header.'<main class="letter-pdf-body">'.$bodyHtml.'</main>'.$footer.'</body></html>';
    }

    private function pointsToMillimeters(float $points): float
    {
        return $points * 25.4 / 72;
    }

    private function formatMillimeters(float $millimeters): string
    {
        return rtrim(rtrim(number_format($millimeters, 2, '.', ''), '0'), '.').'mm';
    }

    private function normalizePdfFontFamilies(string $html): string
    {
        $normalizedHtml = preg_replace_callback(
            '/(font-family\s*:\s*)([^;]+)/i',
            static function (array $declaration): string {
                $family = strtolower(trim(trim($declaration[2]), "\"'"));
                $pdfFamily = self::PDF_FONT_FAMILIES[$family] ?? null;

                return $pdfFamily === null
                    ? $declaration[0]
                    : $declaration[1].$pdfFamily;
            },
            $html,
        );
        if (! \is_string($normalizedHtml)) {
            throw new \RuntimeException('The letter font family could not be prepared for PDF export.');
        }

        return $normalizedHtml;
    }

    private function normalizePdfLineHeights(string $html): string
    {
        $normalizedHtml = preg_replace_callback(
            '/\sstyle="([^"]*)"/i',
            static function (array $attribute): string {
                $normalizedStyle = preg_replace_callback(
                    '/(line-height\s*:\s*)(1(?:\.15|\.5)?|2)(?=\s*(?:;|$))/i',
                    static function (array $declaration): string {
                        $lineHeight = (float) $declaration[2] / self::DOMPDF_LINE_HEIGHT_SCALE;

                        return $declaration[1].rtrim(rtrim(number_format($lineHeight, 4, '.', ''), '0'), '.');
                    },
                    $attribute[1],
                );
                if (! \is_string($normalizedStyle)) {
                    throw new \RuntimeException('The letter line spacing could not be prepared for PDF export.');
                }

                return ' style="'.$normalizedStyle.'"';
            },
            $html,
        );
        if (! \is_string($normalizedHtml)) {
            throw new \RuntimeException('The letter line spacing could not be prepared for PDF export.');
        }

        return $normalizedHtml;
    }
}
