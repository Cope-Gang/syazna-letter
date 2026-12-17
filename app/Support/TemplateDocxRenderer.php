<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Image as ImageElement;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Html;
use PhpOffice\PhpWord\Style\Frame;
use PhpOffice\PhpWord\Style\Image as ImageStyle;
use RuntimeException;

final class TemplateDocxRenderer
{
    private const A4_PAGE_WIDTH_PT = 595.28;

    private const DEFAULT_PAGE_MARGIN_TWIPS = 1440;

    private const HEADER_FOOTER_DISTANCE_TWIPS = 720;

    private const SECTION_CONTENT_GAP_TWIPS = 340;

    private const ALLOWED_FONT_FAMILIES = [
        'times new roman', 'arial', 'calibri', 'georgia', 'courier new', 'verdana',
    ];

    private float $bodyFontSizePoints = 11.0;

    public function render(string $bodyHtml, string $headerHtml = '', string $footerHtml = ''): string
    {
        $cacheDirectory = storage_path('framework/cache/data');
        if (! is_dir($cacheDirectory) || ! is_writable($cacheDirectory)) {
            throw new RuntimeException('The DOCX export cache directory is not writable.');
        }

        $tempDirectory = $cacheDirectory.DIRECTORY_SEPARATOR.'template-docx-'.Str::random(32);
        if (! mkdir($tempDirectory, 0700) && ! is_dir($tempDirectory)) {
            throw new RuntimeException('A DOCX export workspace could not be created.');
        }

        $previousTempDirectory = Settings::getTempDir();
        Settings::setTempDir($tempDirectory);
        $this->bodyFontSizePoints = 11.0;

        try {
            $headerArtworkFlags = $this->artworkImageFlags($headerHtml, 'header');
            $footerArtworkFlags = $this->artworkImageFlags($footerHtml, 'footer');
            $document = new PhpWord;
            $document->setDefaultFontName('Times New Roman');
            $document->setDefaultFontSize(11);
            $section = $document->addSection([
                'paperSize' => 'A4',
                'orientation' => 'portrait',
                'marginTop' => $this->sectionPageMarginTwips($headerHtml, $headerArtworkFlags),
                'marginBottom' => $this->sectionPageMarginTwips($footerHtml, $footerArtworkFlags),
            ]);

            if (trim($headerHtml) !== '') {
                $header = $section->addHeader();
                Html::addHtml(
                    $header,
                    '<div style="font-family:Times New Roman;font-size:10pt;line-height:13pt">'.$this->prepareHtml($headerHtml).'</div>',
                    false,
                    true,
                );
                $imageIndex = 0;
                $this->positionArtworkImages($header, $headerArtworkFlags, $imageIndex, true);
            }

            Html::addHtml($section, $this->prepareHtml($bodyHtml, true), false, true);

            if (trim($footerHtml) !== '') {
                $footer = $section->addFooter();
                Html::addHtml(
                    $footer,
                    '<div style="font-family:Times New Roman;font-size:10pt;line-height:13pt">'.$this->prepareHtml($footerHtml).'</div>',
                    false,
                    true,
                );
                $imageIndex = 0;
                $this->positionArtworkImages($footer, $footerArtworkFlags, $imageIndex, false);
            }

            $writer = IOFactory::createWriter($document, 'Word2007');
            $docxPath = $tempDirectory.DIRECTORY_SEPARATOR.'template.docx';
            $writer->save($docxPath);
            $this->applyHierarchicalListNumbering($docxPath, $this->bodyFontSizePoints);
            $docx = file_get_contents($docxPath);

            if (! \is_string($docx) || ! str_starts_with($docx, "PK\x03\x04")) {
                throw new RuntimeException('The DOCX document could not be generated.');
            }

            return $docx;
        } finally {
            Settings::setTempDir($previousTempDirectory);
            if (! File::deleteDirectory($tempDirectory)) {
                throw new RuntimeException('The temporary DOCX export data could not be cleared.');
            }
        }
    }

    private function applyHierarchicalListNumbering(string $docxPath, float $fontSizePoints): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($docxPath) !== true) {
            throw new RuntimeException('The DOCX numbering data could not be opened.');
        }

        $closeSucceeded = false;
        try {
            $numberingXml = $zip->getFromName('word/numbering.xml');
            if (\is_string($numberingXml)) {
                $document = new DOMDocument('1.0', 'UTF-8');
                if (! $document->loadXML($numberingXml, LIBXML_NONET)) {
                    throw new RuntimeException('The DOCX numbering data could not be parsed.');
                }

                $namespace = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
                $abstractNumbers = $document->getElementsByTagNameNS($namespace, 'abstractNum');
                foreach ($abstractNumbers as $abstractNumber) {
                    if (! $abstractNumber instanceof DOMElement) {
                        continue;
                    }

                    $levels = $abstractNumber->getElementsByTagNameNS($namespace, 'lvl');
                    $firstLevel = $levels->item(0);
                    if (! $firstLevel instanceof DOMElement || $firstLevel->getAttributeNS($namespace, 'ilvl') !== '0') {
                        continue;
                    }

                    $firstLevelFormat = $firstLevel->getElementsByTagNameNS($namespace, 'numFmt')->item(0);
                    $firstLevelFormatValue = $firstLevelFormat instanceof DOMElement
                        ? $firstLevelFormat->getAttributeNS($namespace, 'val')
                        : '';
                    if (! \in_array($firstLevelFormatValue, ['decimal', 'bullet'], true)) {
                        continue;
                    }
                    $isOrdered = $firstLevelFormatValue === 'decimal';

                    foreach ($levels as $level) {
                        if (! $level instanceof DOMElement) {
                            continue;
                        }

                        $levelIndex = filter_var(
                            $level->getAttributeNS($namespace, 'ilvl'),
                            FILTER_VALIDATE_INT,
                        );
                        if (! \is_int($levelIndex) || $levelIndex < 0 || $levelIndex > 8) {
                            continue;
                        }

                        $indent = $level->getElementsByTagNameNS($namespace, 'ind')->item(0);
                        if (! $indent instanceof DOMElement) {
                            if ($isOrdered) {
                                throw new RuntimeException('The DOCX numbering level could not be updated.');
                            }

                            continue;
                        }

                        $levelIndentTwips = (int) round(1.75 * $fontSizePoints * 20 * ($levelIndex + 1));
                        $hangingTwips = (int) round(1.5 * $fontSizePoints * 20);
                        $indent->setAttributeNS($namespace, 'w:left', (string) $levelIndentTwips);
                        $indent->setAttributeNS($namespace, 'w:hanging', (string) $hangingTwips);
                        foreach ($level->getElementsByTagNameNS($namespace, 'tab') as $tab) {
                            if ($tab instanceof DOMElement) {
                                $tab->setAttributeNS($namespace, 'w:pos', (string) $levelIndentTwips);
                            }
                        }

                        if (! $isOrdered) {
                            continue;
                        }

                        $format = $level->getElementsByTagNameNS($namespace, 'numFmt')->item(0);
                        $label = $level->getElementsByTagNameNS($namespace, 'lvlText')->item(0);
                        $suffix = $level->getElementsByTagNameNS($namespace, 'suff')->item(0);
                        $justification = $level->getElementsByTagNameNS($namespace, 'lvlJc')->item(0);
                        if (! $format instanceof DOMElement || ! $label instanceof DOMElement
                            || ! $suffix instanceof DOMElement || ! $justification instanceof DOMElement) {
                            throw new RuntimeException('The DOCX numbering level could not be updated.');
                        }

                        $format->setAttributeNS($namespace, 'w:val', 'decimal');
                        $label->setAttributeNS(
                            $namespace,
                            'w:val',
                            '%'.implode('.%', range(1, $levelIndex + 1)).'.  ',
                        );
                        $suffix->setAttributeNS($namespace, 'w:val', 'nothing');
                        $justification->setAttributeNS($namespace, 'w:val', 'right');
                    }
                }

                $updatedNumberingXml = $document->saveXML();
                if (! \is_string($updatedNumberingXml)
                    || ! $zip->deleteName('word/numbering.xml')
                    || ! $zip->addFromString('word/numbering.xml', $updatedNumberingXml)) {
                    throw new RuntimeException('The DOCX numbering data could not be saved.');
                }
            }
        } finally {
            $closeSucceeded = $zip->close();
        }

        if (! $closeSucceeded) {
            throw new RuntimeException('The DOCX numbering data could not be finalized.');
        }
    }

    private function prepareHtml(string $html, bool $isBody = false): string
    {
        if ($isBody) {
            $html = $this->prepareBodyHtml($html);
        }

        $html = $this->convertWebpImages($html);

        $preparedHtml = preg_replace_callback('/<img\b[^>]*>/i', function (array $match): string {
            $tag = $match[0];
            if (preg_match('/\swidth\s*=/i', $tag) === 1
                || preg_match('/\bsrc="data:image\/(?:png|jpeg);base64,([^"]+)"/i', $tag, $sourceMatch) !== 1) {
                return $tag;
            }

            $imageBytes = base64_decode($sourceMatch[1], true);
            $imageSize = \is_string($imageBytes) ? getimagesizefromstring($imageBytes) : false;
            if (! \is_array($imageSize)) {
                throw new RuntimeException('A template image could not be prepared for DOCX export.');
            }

            $maxWidth = 600;
            if (preg_match('/(?<![a-z-])width\s*:\s*(\d+(?:\.\d+)?)%/i', $tag, $widthMatch) === 1) {
                $maxWidth = max(1, (int) floor($maxWidth * min(100, (float) $widthMatch[1]) / 100));
            } elseif (preg_match('/(?<![a-z-])width\s*:\s*(\d+(?:\.\d+)?)px/i', $tag, $widthMatch) === 1) {
                $maxWidth = min($maxWidth, (int) round((float) $widthMatch[1]));
            }

            $width = min((int) $imageSize[0], $maxWidth);

            return substr($tag, 0, -1).' width="'.$width.'">';
        }, $html);

        if (! \is_string($preparedHtml)) {
            throw new RuntimeException('The template HTML could not be prepared for DOCX export.');
        }

        $xmlSafeHtml = preg_replace_callback('/<(img|br|hr)\b([^>]*)>/i', static function (array $match): string {
            $attributes = rtrim($match[2]);

            return '<'.$match[1].rtrim($attributes, '/').' />';
        }, $preparedHtml);

        if (! \is_string($xmlSafeHtml)) {
            throw new RuntimeException('The template HTML could not be formatted for DOCX export.');
        }

        return $xmlSafeHtml;
    }

    private function prepareBodyHtml(string $html): string
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        $fontFamily = 'Times New Roman';
        $fontSize = '11pt';
        $lineHeight = '17.05pt';

        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><body><div id="template-body">'.$html.'</div></body></html>',
                LIBXML_NONET,
            );
            $container = $document->getElementsByTagName('div')->item(0);
            if (! $loaded || ! $container instanceof DOMElement) {
                throw new RuntimeException('The template body could not be prepared for DOCX export.');
            }

            $contentContainer = $container;
            $sectionWrapper = $container->childNodes->length === 1
                ? $container->firstChild
                : null;
            if ($sectionWrapper instanceof DOMElement && strtolower($sectionWrapper->tagName) === 'div') {
                $style = $sectionWrapper->getAttribute('style');
                $family = null;
                $size = null;
                if (preg_match('/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', $style, $familyMatch) === 1) {
                    $candidate = strtolower(trim(trim($familyMatch[1]), "\"'"));
                    if (\in_array($candidate, self::ALLOWED_FONT_FAMILIES, true)) {
                        $family = $candidate;
                    }
                }
                if (preg_match('/(?:^|;)\s*font-size\s*:\s*([^;]+)/i', $style, $sizeMatch) === 1) {
                    $candidate = trim($sizeMatch[1]);
                    if (preg_match('/^(?:[1-6]?\d(?:\.\d+)?)(?:pt|px|em|%)$/iD', $candidate) === 1) {
                        $size = $candidate;
                    }
                }

                if ($family !== null && $size !== null) {
                    $fontFamily = match ($family) {
                        'times new roman' => 'Times New Roman',
                        'courier new' => 'Courier New',
                        default => ucfirst($family),
                    };
                    $fontSize = $size;
                    $lineHeight = $this->lineHeightForFontSize($fontSize);
                    if (preg_match('/(?:^|;)\s*line-height\s*:\s*([^;]+)/i', $style, $lineHeightMatch) === 1) {
                        $candidate = trim($lineHeightMatch[1]);
                        if ($this->isSafeLineHeight($candidate)) {
                            $lineHeight = $candidate;
                        }
                    }
                    $contentContainer = $sectionWrapper;
                }
            }

            foreach (iterator_to_array($contentContainer->childNodes) as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'div') {
                    $this->normalizeBodyDiv($child, $lineHeight);
                }
            }

            $bodyHtml = '';
            foreach (iterator_to_array($contentContainer->childNodes) as $child) {
                $bodyHtml .= $document->saveHTML($child);
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }

        $styledHtml = preg_replace_callback('/<p\b([^>]*)>/i', static function (array $match): string {
            $attributes = $match[1];
            if (preg_match('/\sstyle="([^"]*)"/i', $attributes, $styleMatch, PREG_OFFSET_CAPTURE) === 1) {
                if (preg_match('/(?:^|;)\s*margin(?:-[a-z]+)?\s*:/i', $styleMatch[1][0]) === 1) {
                    return '<p'.$attributes.'>';
                }

                $styleAttribute = $styleMatch[0][0];
                $style = rtrim($styleMatch[1][0], ';').';margin-top:0;margin-bottom:7.8pt';
                $attributes = substr_replace(
                    $attributes,
                    ' style="'.$style.'"',
                    $styleMatch[0][1],
                    \strlen($styleAttribute),
                );
            } else {
                $attributes .= ' style="margin-top:0;margin-bottom:7.8pt"';
            }

            return '<p'.$attributes.'>';
        }, $bodyHtml);
        if (! \is_string($styledHtml)) {
            throw new RuntimeException('The template body spacing could not be prepared for DOCX export.');
        }

        $this->bodyFontSizePoints = match (true) {
            preg_match('/^(\d+(?:\.\d+)?)pt$/iD', $fontSize, $pointMatch) === 1 => (float) $pointMatch[1],
            preg_match('/^(\d+(?:\.\d+)?)px$/iD', $fontSize, $pixelMatch) === 1 => (float) $pixelMatch[1] * 0.75,
            default => 11.0,
        };

        return '<div style="font-family: '.$fontFamily.'; font-size: '.$fontSize.'; line-height: '.$lineHeight.'; color: #293650;">'
            .$styledHtml
            .'</div>';
    }

    private function normalizeBodyDiv(DOMElement $div, string $lineHeight): void
    {
        $parent = $div->parentNode;
        if ($parent === null) {
            return;
        }

        $document = $div->ownerDocument;
        $children = iterator_to_array($div->childNodes);
        $hasBlockChildren = false;
        foreach ($children as $child) {
            if ($child instanceof DOMElement && $this->isBodyBlockElement($child)) {
                $hasBlockChildren = true;

                break;
            }
        }

        if (! $hasBlockChildren) {
            $paragraph = $this->createBodyParagraph($div, $children, $lineHeight);
            $parent->replaceChild($paragraph, $div);

            return;
        }

        $fragment = $document->createDocumentFragment();
        $inlineNodes = [];
        foreach ($children as $child) {
            if ($child instanceof DOMElement && $this->isBodyBlockElement($child)) {
                $this->appendInlineParagraph($fragment, $div, $inlineNodes, $lineHeight);
                $inlineNodes = [];
                if (strtolower($child->tagName) === 'div') {
                    $this->normalizeBodyDiv($child, $lineHeight);
                }
                $fragment->appendChild($child);

                continue;
            }

            $inlineNodes[] = $child;
        }
        $this->appendInlineParagraph($fragment, $div, $inlineNodes, $lineHeight);
        $parent->replaceChild($fragment, $div);
    }

    /**
     * @param  list<\DOMNode>  $nodes
     */
    private function appendInlineParagraph(
        \DOMDocumentFragment $fragment,
        DOMElement $source,
        array $nodes,
        string $lineHeight,
    ): void {
        $hasContent = false;
        foreach ($nodes as $node) {
            if ($node instanceof \DOMText && trim($node->textContent) === '') {
                continue;
            }
            $hasContent = true;

            break;
        }
        if (! $hasContent) {
            return;
        }

        $fragment->appendChild($this->createBodyParagraph($source, $nodes, $lineHeight));
    }

    /**
     * @param  list<\DOMNode>  $nodes
     */
    private function createBodyParagraph(DOMElement $source, array $nodes, string $lineHeight): DOMElement
    {
        $document = $source->ownerDocument;
        $paragraph = $document->createElement('p');
        foreach ($source->attributes as $attribute) {
            $paragraph->setAttribute($attribute->name, $attribute->value);
        }

        $style = trim($paragraph->getAttribute('style'));
        $style = ($style === '' ? '' : rtrim($style, ';').';').'margin:0';
        if (preg_match('/(?:^|;)\s*line-height\s*:/i', $style) !== 1) {
            $style .= ';line-height:'.$lineHeight;
        }
        $paragraph->setAttribute('style', $style);

        foreach ($nodes as $node) {
            $paragraph->appendChild($node);
        }

        return $paragraph;
    }

    private function lineHeightForFontSize(string $fontSize): string
    {
        if (preg_match('/^(\d+(?:\.\d+)?)pt$/iD', $fontSize, $match) !== 1) {
            return '17.05pt';
        }

        $points = rtrim(rtrim(number_format((float) $match[1] * 1.55, 2, '.', ''), '0'), '.');

        return $points.'pt';
    }

    private function isSafeLineHeight(string $value): bool
    {
        if (preg_match('/^(\d+(?:\.\d+)?)pt$/iD', $value, $match) !== 1) {
            return false;
        }

        $points = (float) $match[1];

        return $points >= 6 && $points <= 100;
    }

    private function isBodyBlockElement(DOMElement $element): bool
    {
        return \in_array(strtolower($element->tagName), [
            'blockquote', 'div', 'h1', 'h2', 'h3', 'h4', 'hr', 'ol', 'p', 'table', 'ul',
        ], true);
    }

    /**
     * @param  list<bool>  $artworkFlags
     */
    private function sectionPageMarginTwips(string $html, array $artworkFlags): int
    {
        if (trim($html) === '') {
            return self::DEFAULT_PAGE_MARGIN_TWIPS;
        }

        [$textHeightPoints, $artworkHeightPoints] = $this->estimateSectionHeightPoints($html);
        $textReserve = $textHeightPoints > 0
            ? self::HEADER_FOOTER_DISTANCE_TWIPS + (int) ceil($textHeightPoints * 20)
            : 0;
        $artworkReserve = (int) ceil($artworkHeightPoints * 20);
        $requiredMargin = max($textReserve, $artworkReserve) + self::SECTION_CONTENT_GAP_TWIPS;

        return \in_array(true, $artworkFlags, true)
            ? $requiredMargin
            : max(self::DEFAULT_PAGE_MARGIN_TWIPS, $requiredMargin);
    }

    /**
     * @return array{float, float}
     */
    private function estimateSectionHeightPoints(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><body><div id="section-metrics">'.$html.'</div></body></html>',
                LIBXML_NONET,
            );
            $container = $document->getElementById('section-metrics');
            if (! $loaded || ! $container instanceof DOMElement) {
                throw new RuntimeException('The template section height could not be calculated.');
            }

            $sectionWrapper = $container->firstElementChild;
            $style = $sectionWrapper instanceof DOMElement ? $sectionWrapper->getAttribute('style') : '';
            $fontSize = 10.0;
            if (preg_match('/(?:^|;)\s*font-size\s*:\s*(\d+(?:\.\d+)?)pt/i', $style, $sizeMatch) === 1) {
                $fontSize = (float) $sizeMatch[1];
            }
            $lineHeight = $fontSize * 1.3;
            if (preg_match('/(?:^|;)\s*line-height\s*:\s*(\d+(?:\.\d+)?)pt/i', $style, $lineMatch) === 1) {
                $lineHeight = (float) $lineMatch[1];
            }

            $family = 'Times';
            if (preg_match('/(?:^|;)\s*font-family\s*:\s*([^;]+)/i', $style, $familyMatch) === 1) {
                $family = match (strtolower(trim(trim($familyMatch[1]), "\"'"))) {
                    'arial' => 'Helvetica',
                    'calibri', 'verdana' => 'DejaVu Sans',
                    'courier new' => 'Courier',
                    'georgia' => 'DejaVu Serif',
                    default => 'Times',
                };
            }

            $metrics = (new Dompdf)->getFontMetrics();
            $font = $metrics->getFont($family, 'normal');
            if (! \is_string($font)) {
                throw new RuntimeException('The template section font could not be measured.');
            }

            $textWidth = self::A4_PAGE_WIDTH_PT - 144;
            $markup = $document->saveHTML($container);
            if (! \is_string($markup)) {
                throw new RuntimeException('The template section text could not be measured.');
            }
            $artworkHeight = 0.0;
            $flowImageHeight = 0.0;
            $markup = preg_replace_callback(
                '/<img\b([^>]*)>/i',
                function (array $match) use (&$artworkHeight, &$flowImageHeight, $textWidth): string {
                    $attributes = $match[1];
                    if (preg_match('/\bsrc="data:image\/[a-z0-9.+-]+;base64,([^"]+)"/i', $attributes, $sourceMatch) !== 1) {
                        throw new RuntimeException('A template section image could not be measured.');
                    }

                    $imageBytes = base64_decode($sourceMatch[1], true);
                    $imageSize = \is_string($imageBytes) ? getimagesizefromstring($imageBytes) : false;
                    if (! \is_array($imageSize) || $imageSize[0] < 1 || $imageSize[1] < 1) {
                        throw new RuntimeException('A template section image has invalid dimensions.');
                    }

                    $isArtwork = preg_match('/\bdata-template-artwork="/i', $attributes) === 1;
                    if ($isArtwork) {
                        $artworkHeight = max(
                            $artworkHeight,
                            $imageSize[1] * self::A4_PAGE_WIDTH_PT / $imageSize[0],
                        );

                        return '';
                    }

                    $imageWidth = min(450, $textWidth, (float) $imageSize[0] * 0.75);
                    if (preg_match('/\bwidth="(\d+(?:\.\d+)?)"/i', $attributes, $widthMatch) === 1) {
                        $imageWidth = min($textWidth, (float) $widthMatch[1] * 0.75);
                    } elseif (preg_match('/(?<![a-z-])width\s*:\s*(\d+(?:\.\d+)?)%/i', $attributes, $widthMatch) === 1) {
                        $imageWidth = min($textWidth, $imageWidth * (float) $widthMatch[1] / 100);
                    }
                    $flowImageHeight += $imageSize[1] * $imageWidth / $imageSize[0];

                    return "\n";
                },
                $markup,
            );
            if (! \is_string($markup)) {
                throw new RuntimeException('The template section images could not be measured.');
            }

            $markup = preg_replace('/<br\b[^>]*>/i', "\n", $markup);
            $markup = preg_replace('/<\/(?:p|div|li|h[1-6]|tr|td|th)\s*>/i', "\n", $markup);
            if (! \is_string($markup)) {
                throw new RuntimeException('The template section line breaks could not be measured.');
            }
            $text = html_entity_decode(strip_tags($markup), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = str_replace("\u{00A0}", ' ', $text);
            $lineCount = 0;
            foreach (preg_split('/\R/u', $text) ?: [] as $line) {
                $line = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
                if ($line !== '') {
                    $lineCount += $this->wrappedLineCount($line, $metrics, $font, $fontSize, $textWidth);
                }
            }

            return [$lineCount * $lineHeight + $flowImageHeight, $artworkHeight];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    private function wrappedLineCount(
        string $text,
        FontMetrics $metrics,
        string $font,
        float $fontSize,
        float $availableWidth,
    ): int {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $spaceWidth = $metrics->getTextWidth(' ', $font, $fontSize);
        $lineCount = 1;
        $lineWidth = 0.0;

        foreach ($words as $word) {
            $wordWidth = $metrics->getTextWidth($word, $font, $fontSize);
            if ($lineWidth > 0 && $lineWidth + $spaceWidth + $wordWidth > $availableWidth) {
                $lineCount++;
                $lineWidth = $wordWidth;

                continue;
            }

            $lineWidth += ($lineWidth > 0 ? $spaceWidth : 0) + $wordWidth;
        }

        return $lineCount;
    }

    /**
     * @return list<bool>
     */
    private function artworkImageFlags(string $html, string $section): array
    {
        $imageCount = preg_match_all('/<img\b([^>]*)>/i', $html, $matches);
        if ($imageCount === false) {
            throw new RuntimeException('Template artwork could not be identified for DOCX export.');
        }

        return array_map(
            static fn (string $attributes): bool => preg_match(
                '/\bdata-template-artwork="'.preg_quote($section, '/').'"/i',
                $attributes,
            ) === 1,
            $matches[1],
        );
    }

    /**
     * @param  list<bool>  $artworkFlags
     */
    private function positionArtworkImages(
        AbstractContainer $container,
        array $artworkFlags,
        int &$imageIndex,
        bool $isHeader,
    ): void {
        foreach ($container->getElements() as $element) {
            if ($element instanceof ImageElement) {
                if ($artworkFlags[$imageIndex] ?? false) {
                    $this->positionArtworkImage($element, $isHeader);
                }
                $imageIndex++;

                continue;
            }

            if ($element instanceof AbstractContainer) {
                $this->positionArtworkImages($element, $artworkFlags, $imageIndex, $isHeader);
            }
        }
    }

    private function positionArtworkImage(ImageElement $image, bool $isHeader): void
    {
        $imageSize = getimagesize($image->getSource());
        if (! \is_array($imageSize) || $imageSize[0] < 1) {
            throw new RuntimeException('A template artwork image could not be positioned for DOCX export.');
        }

        $width = self::A4_PAGE_WIDTH_PT;
        $height = round($imageSize[1] * $width / $imageSize[0], 2);
        $style = $image->getStyle();
        if (! $style instanceof ImageStyle) {
            throw new RuntimeException('A template artwork image has invalid DOCX layout data.');
        }

        $style->setUnit(Frame::UNIT_PT);
        $style->setWidth($width);
        $style->setHeight($height);
        $style->setPositioning(ImageStyle::POSITION_ABSOLUTE);
        $style->setPosHorizontal(ImageStyle::POSITION_HORIZONTAL_LEFT);
        $style->setPosHorizontalRel(ImageStyle::POSITION_RELATIVE_TO_PAGE);
        $style->setPosVertical(
            $isHeader ? ImageStyle::POSITION_VERTICAL_TOP : ImageStyle::POSITION_VERTICAL_BOTTOM,
        );
        $style->setPosVerticalRel(ImageStyle::POSITION_RELATIVE_TO_PAGE);
        $style->setLeft(0);
        $style->setTop(0);
        $style->setWrappingStyle(ImageStyle::WRAPPING_STYLE_BEHIND);
    }

    private function convertWebpImages(string $html): string
    {
        if (! str_contains($html, 'data:image/webp')) {
            return $html;
        }

        $convertedHtml = preg_replace_callback(
            '/data:image\/webp;base64,([A-Za-z0-9+\/]+={0,2})/',
            static function (array $match): string {
                $imageBytes = base64_decode($match[1], true);
                $image = \is_string($imageBytes) ? imagecreatefromstring($imageBytes) : false;
                if ($image === false) {
                    throw new RuntimeException('A WebP template image could not be decoded for DOCX export.');
                }

                ob_start();
                try {
                    if (! imagepng($image)) {
                        throw new RuntimeException('A WebP template image could not be converted for DOCX export.');
                    }

                    $pngBytes = ob_get_contents();
                } finally {
                    ob_end_clean();
                    imagedestroy($image);
                }

                if (! \is_string($pngBytes) || $pngBytes === '') {
                    throw new RuntimeException('A WebP template image could not be converted for DOCX export.');
                }

                return 'data:image/png;base64,'.base64_encode($pngBytes);
            },
            $html,
        );

        if (! \is_string($convertedHtml)) {
            throw new RuntimeException('The template image data could not be prepared for DOCX export.');
        }

        return $convertedHtml;
    }
}
