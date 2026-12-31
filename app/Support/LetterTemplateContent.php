<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Validation\ValidationException;
use JsonException;

final class LetterTemplateContent
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
        'h1', 'h2', 'h3', 'h4', 'table', 'thead', 'tbody', 'tfoot',
        'tr', 'th', 'td', 'blockquote', 'hr', 'sub', 'sup', 'img',
    ];

    private const MAX_HTML_BYTES = 7_000_000;

    private const MAX_IMAGE_BYTES = 5_000_000;

    private const MAX_IMAGES_PER_SECTION = 2;

    private const MEMBER_DATA_FIELD_TYPES = [
        'employee_no' => 'text',
        'job_title' => 'text',
        'department' => 'text',
        'probation_end_date' => 'date',
        'join_date' => 'date',
        'gender' => 'text',
        'marital_status' => 'text',
        'home_address' => 'textarea',
        'address_line_1' => 'text',
        'address_line_2' => 'text',
        'address_line_3' => 'text',
        'last_working_date' => 'date',
        'phone_number' => 'tel',
        'identification_number' => 'text',
    ];

    private const OPTIONAL_MEMBER_DATA_FIELDS = [
        'address_line_1',
        'address_line_2',
        'address_line_3',
    ];

    private const MEMBER_DATA_FIELD_ALIASES = [
        'staff_id' => 'employee_no',
        'ic_number' => 'identification_number',
    ];

    private const ALLOWED_FONT_FAMILIES = [
        'times new roman', 'arial', 'calibri', 'georgia', 'courier new', 'verdana',
    ];

    public function assertTemplateContentFitsRequest(string $headerHtml, string $bodyHtml, string $footerHtml): void
    {
        if (\strlen($headerHtml) + \strlen($bodyHtml) + \strlen($footerHtml) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages([
                'body_html' => __('Template content must not exceed 7 MB in total.'),
            ]);
        }
    }

    /**
     * @return list<array{key: string, label: string, type: string, required: bool}>
     */
    public function fieldsFromJson(mixed $json): array
    {
        if (! \is_string($json)) {
            throw ValidationException::withMessages([
                'fields_json' => __('Enter template fields as a JSON array.'),
            ]);
        }

        try {
            $fields = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'fields_json' => __('Template fields must be valid JSON.'),
            ]);
        }

        if (! \is_array($fields) || ! array_is_list($fields) || \count($fields) > 40) {
            throw ValidationException::withMessages([
                'fields_json' => __('Template fields must be a JSON array with no more than 40 fields.'),
            ]);
        }

        $normalized = [];
        $keys = [];
        foreach ($fields as $index => $field) {
            $path = 'fields_json.'.$index;
            if (! \is_array($field)
                || ! \is_string($field['key'] ?? null)
                || preg_match('/^[a-z][a-z0-9_]{0,49}$/D', $field['key']) !== 1
                || ! \is_string($field['label'] ?? null)
                || trim($field['label']) === ''
                || mb_strlen($field['label']) > 100
                || ! \in_array($field['type'] ?? null, ['text', 'textarea', 'date', 'number', 'tel'], true)
                || ! \is_bool($field['required'] ?? null)
                || array_diff(array_keys($field), ['key', 'label', 'type', 'required']) !== []) {
                throw ValidationException::withMessages([
                    $path => __('Each field needs a unique key, label, supported type, and boolean required value.'),
                ]);
            }

            if (isset($keys[$field['key']])) {
                throw ValidationException::withMessages([
                    $path => __('Template field keys must be unique.'),
                ]);
            }
            if ($field['key'] === 'reference_number') {
                throw ValidationException::withMessages([
                    $path => __('The reference number is a system value and cannot be a requester field.'),
                ]);
            }

            $keys[$field['key']] = true;
            $memberDataSourceKey = self::MEMBER_DATA_FIELD_ALIASES[$field['key']] ?? $field['key'];
            $memberDataType = self::MEMBER_DATA_FIELD_TYPES[$memberDataSourceKey] ?? null;
            $optionalMemberDataField = \in_array($field['key'], self::OPTIONAL_MEMBER_DATA_FIELDS, true);
            $normalized[] = [
                'key' => $field['key'],
                'label' => trim($field['label']),
                'type' => $memberDataType ?? $field['type'],
                'required' => $optionalMemberDataField
                    ? false
                    : isset(self::MEMBER_DATA_FIELD_TYPES[$field['key']]) || $field['required'],
            ];
        }

        $recipientNameField = null;
        foreach ($normalized as $field) {
            if ($field['key'] === 'recipient_name') {
                $recipientNameField = $field;

                break;
            }
        }

        if ($recipientNameField !== null
            && ($recipientNameField['type'] !== 'text' || ! $recipientNameField['required'])) {
            throw ValidationException::withMessages([
                'fields_json' => __('A required Recipient name field must be included when the template uses member data or a reference number.'),
            ]);
        }

        return $normalized;
    }

    /**
     * @return array<string, string>
     */
    public function memberDataFieldTypes(): array
    {
        return self::MEMBER_DATA_FIELD_TYPES;
    }

    public function memberDataFieldSourceKey(string $key): ?string
    {
        if (isset(self::MEMBER_DATA_FIELD_TYPES[$key])) {
            return $key;
        }

        return self::MEMBER_DATA_FIELD_ALIASES[$key] ?? null;
    }

    /**
     * @param  list<array{key: string, label: string, type: string, required: bool}>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool}>
     */
    public function fieldsForRequest(array $fields, string $html): array
    {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]{0,49})\s*\}\}/', $html, $matches);
        $usedKeys = array_fill_keys($matches[1], true);

        return array_values(array_filter(
            $fields,
            static fn (array $field): bool => $field['key'] === 'recipient_name'
                || ! isset(self::MEMBER_DATA_FIELD_TYPES[$field['key']])
                || isset($usedKeys[$field['key']]),
        ));
    }

    public function sanitizeHtml(string $html, string $attribute = 'body_html'): string
    {
        if (\strlen($html) > self::MAX_HTML_BYTES) {
            throw ValidationException::withMessages([
                $attribute => __('Each template section must not exceed 7 MB.'),
            ]);
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previousErrorMode = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadHTML(
                '<!doctype html><html><head><meta charset="UTF-8"></head><body><div id="letter-content">'.$html.'</div></body></html>',
                LIBXML_NONET,
            );
            if (! $loaded) {
                throw ValidationException::withMessages([
                    $attribute => __('Template content could not be parsed.'),
                ]);
            }

            $containers = $document->getElementsByTagName('div');
            $container = $containers->item(0);
            if (! $container instanceof DOMElement) {
                throw ValidationException::withMessages([
                    $attribute => __('Template content could not be parsed.'),
                ]);
            }

            $this->normalizeListNesting($container);
            $this->sanitizeChildren($container, $attribute);
            $this->normalizeContentFontSizes($container);
            $this->normalizeListNesting($container);
            $this->promoteEmptyOrderedListContainers($container);
            $this->normalizeOrderedListStarts($container);
            $this->syncListMarkers($container);
            if ($container->getElementsByTagName('img')->length > self::MAX_IMAGES_PER_SECTION) {
                throw ValidationException::withMessages([
                    $attribute => __('Each template section can contain up to two images.'),
                ]);
            }

            $sanitized = '';
            foreach (iterator_to_array($container->childNodes) as $child) {
                $sanitized .= $document->saveHTML($child);
            }

            return $sanitized;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }

    /**
     * @param  list<array{key: string, label: string, type: string, required: bool}>  $fields
     */
    public function assertPublishable(string $html, array $fields): void
    {
        if (trim(strip_tags($html)) === '') {
            throw ValidationException::withMessages([
                'body_html' => __('Add letter content before publishing this template.'),
            ]);
        }

        $definedKeys = array_fill_keys(array_column($fields, 'key'), true);
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]{0,49})\s*\}\}/', $html, $matches);

        $requiresRecipient = false;
        foreach (array_unique($matches[1]) as $placeholder) {
            if ($placeholder === 'reference_number' || $this->memberDataFieldSourceKey($placeholder) !== null) {
                $requiresRecipient = true;

                break;
            }
        }

        if ($requiresRecipient && ! isset($definedKeys['recipient_name'])) {
            throw ValidationException::withMessages([
                'fields_json' => __('A required Recipient name field must be included when the template uses member data or a reference number.'),
            ]);
        }

        foreach (array_unique($matches[1]) as $placeholder) {
            if (! isset($definedKeys[$placeholder]) && $placeholder !== 'reference_number') {
                throw ValidationException::withMessages([
                    'body_html' => __('Every {{placeholder}} in the content must match a defined field key.'),
                ]);
            }
        }
    }

    /**
     * @param  list<array{key: string, label: string, type: string, required: bool}>  $fields
     * @return array<string, string>
     */
    public function validatedValues(array $fields, mixed $inputValues): array
    {
        if (! \is_array($inputValues)) {
            throw ValidationException::withMessages([
                'field_values' => __('Enter values for the template fields.'),
            ]);
        }

        $values = [];
        $errors = [];
        $definedKeys = array_fill_keys(array_column($fields, 'key'), true);

        foreach (array_keys($inputValues) as $key) {
            if (! \is_string($key) || ! isset($definedKeys[$key])) {
                $errors['field_values'] = __('The submitted data contains an unknown template field.');
                break;
            }
        }

        foreach ($fields as $field) {
            $value = $inputValues[$field['key']] ?? '';
            if (! \is_string($value) && ! is_numeric($value)) {
                $errors['field_values.'.$field['key']] = __('Enter a valid value.');

                continue;
            }

            $value = trim((string) $value);
            if ($field['required'] && $value === '') {
                $errors['field_values.'.$field['key']] = __('This field is required.');

                continue;
            }

            $maxLength = $field['type'] === 'textarea' ? 5000 : 255;
            if (mb_strlen($value) > $maxLength) {
                $errors['field_values.'.$field['key']] = __('This field exceeds the maximum length.');

                continue;
            }

            if ($value !== '' && $field['type'] === 'date') {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (! $date || $date->format('Y-m-d') !== $value) {
                    $errors['field_values.'.$field['key']] = __('Enter a valid date.');

                    continue;
                }
            }

            if ($value !== '' && $field['type'] === 'number' && ! is_numeric($value)) {
                $errors['field_values.'.$field['key']] = __('Enter a valid number.');

                continue;
            }

            $values[$field['key']] = $value;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $values
     * @param  list<array{key: string, label: string, type: string, required: bool}>  $fields
     */
    public function render(string $html, array $values, array $fields, string $locale): string
    {
        $fieldTypes = array_column($fields, 'type', 'key');

        return preg_replace_callback(
            '/\{\{\s*([a-z][a-z0-9_]{0,49})\s*\}\}/',
            function (array $match) use ($values, $fieldTypes, $locale): string {
                $key = $match[1];
                $value = $values[$key] ?? '';

                if ($value !== '' && ($fieldTypes[$key] ?? null) === 'date') {
                    $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
                    if ($date === false || $date->format('Y-m-d') !== $value) {
                        throw new \LogicException('Validated date fields must use the Y-m-d format.');
                    }

                    $value = $date->locale($locale)->translatedFormat('j F Y');
                }

                return htmlspecialchars(
                    $value,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8',
                );
            },
            $html,
        ) ?? $html;
    }

    private function normalizeContentFontSizes(DOMElement $container): void
    {
        $stripFontSize = function (DOMElement $element, bool $preserveSelf) use (&$stripFontSize): void {
            if (! $preserveSelf) {
                $this->removeFontSizeStyle($element);
            }
            foreach (iterator_to_array($element->childNodes) as $child) {
                if ($child instanceof DOMElement) {
                    $stripFontSize($child, false);
                }
            }
        };

        foreach (iterator_to_array($container->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }
            $style = $child->getAttribute('style');
            $preserveFontSize = strtolower($child->tagName) === 'div'
                && preg_match('/(?:^|;)\s*font-family\s*:/i', $style) === 1
                && preg_match('/(?:^|;)\s*font-size\s*:/i', $style) === 1;
            $stripFontSize($child, $preserveFontSize);
        }
    }

    private function removeFontSizeStyle(DOMElement $element): void
    {
        $style = $element->getAttribute('style');
        if ($style === '' || preg_match('/(?:^|;)\s*font-size\s*:/i', $style) !== 1) {
            return;
        }

        $declarations = [];
        foreach (explode(';', $style) as $declaration) {
            if (trim($declaration) === '' || preg_match('/^\s*font-size\s*:/i', $declaration) === 1) {
                continue;
            }
            $declarations[] = trim($declaration);
        }
        if ($declarations === []) {
            $element->removeAttribute('style');
        } else {
            $element->setAttribute('style', implode(';', $declarations));
        }
    }

    private function normalizeListNesting(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $this->normalizeListNesting($child);
            }
        }

        if (! $parent instanceof DOMElement || ! \in_array(strtolower($parent->tagName), ['ol', 'ul'], true)) {
            return;
        }

        $previousListItem = null;
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'li') {
                $previousListItem = $child;
            } elseif ($previousListItem instanceof DOMElement
                && $child instanceof DOMElement
                && \in_array(strtolower($child->tagName), ['ol', 'ul'], true)) {
                $previousListItem->appendChild($child);
            }
        }
    }

    private function promoteEmptyOrderedListContainers(DOMElement $container): void
    {
        $lists = [];
        foreach ($container->getElementsByTagName('ol') as $list) {
            if ($list instanceof DOMElement) {
                $lists[] = $list;
            }
        }

        foreach (array_reverse($lists) as $list) {
            $changed = true;
            while ($changed) {
                $changed = false;
                foreach (iterator_to_array($list->childNodes) as $item) {
                    if (! $item instanceof DOMElement || strtolower($item->tagName) !== 'li') {
                        continue;
                    }
                    if ($this->hasMeaningfulListItemContent($item)) {
                        continue;
                    }
                    $hasNestedUnorderedList = false;
                    $promotedItems = [];
                    foreach ($item->childNodes as $child) {
                        if (! $child instanceof DOMElement) {
                            continue;
                        }
                        $childTag = strtolower($child->tagName);
                        if ($childTag === 'ul') {
                            $hasNestedUnorderedList = true;

                            break;
                        }
                        if ($childTag !== 'ol') {
                            continue;
                        }
                        foreach ($child->childNodes as $nestedItem) {
                            if ($nestedItem instanceof DOMElement && strtolower($nestedItem->tagName) === 'li') {
                                $promotedItems[] = $nestedItem;
                            }
                        }
                    }
                    if ($hasNestedUnorderedList || $promotedItems === []) {
                        continue;
                    }

                    foreach ($promotedItems as $promotedItem) {
                        $list->insertBefore($promotedItem, $item);
                    }
                    $list->removeChild($item);
                    $changed = true;

                    break;
                }
            }
        }
    }

    private function normalizeOrderedListStarts(DOMElement $container): void
    {
        $contexts = [];
        foreach (iterator_to_array($container->getElementsByTagName('ol')) as $list) {
            if (! $list instanceof DOMElement) {
                continue;
            }

            $parentItem = null;
            $boundary = null;
            $depth = 0;
            for ($ancestor = $list->parentNode; $ancestor instanceof DOMElement && $ancestor !== $container; $ancestor = $ancestor->parentNode) {
                $tag = strtolower($ancestor->tagName);
                if ($parentItem === null && $tag === 'li') {
                    $parentItem = $ancestor;
                }
                if ($boundary === null && \in_array($tag, ['td', 'th', 'blockquote'], true)) {
                    $boundary = $ancestor;
                }
                if (\in_array($tag, ['ol', 'ul'], true)) {
                    $depth++;
                }
            }

            $previousIndex = null;
            foreach ($contexts as $contextIndex => $entry) {
                if ($entry['depth'] === $depth
                    && $entry['parentItem'] === $parentItem
                    && $entry['boundary'] === $boundary) {
                    $previousIndex = $contextIndex;

                    break;
                }
            }
            $previous = $previousIndex === null ? null : $contexts[$previousIndex];
            $startAttribute = $this->safeListNumber($list->getAttribute('start'));
            $itemCount = 0;
            foreach ($list->childNodes as $child) {
                if ($child instanceof DOMElement && strtolower($child->tagName) === 'li') {
                    $itemCount++;
                }
            }
            $nestedUnderParentItem = $list->parentNode instanceof DOMElement
                && strtolower($list->parentNode->tagName) === 'li';

            if ($previous === null) {
                $nextStart = 1;
            } elseif ($nestedUnderParentItem) {
                $nextStart = $previous['end'] + 1;
            } elseif ($startAttribute !== null && $startAttribute > 1) {
                $nextStart = max($startAttribute, $previous['end'] + 1);
            } elseif (! $this->orderedListHasContentBetween($previous['list'], $list)) {
                $nextStart = $previous['end'] + 1;
            } else {
                $nextStart = 1;
            }

            if ($nextStart > 1) {
                $list->setAttribute('start', (string) $nextStart);
            } else {
                $list->removeAttribute('start');
            }

            $nextEntry = [
                'depth' => $depth,
                'parentItem' => $parentItem,
                'boundary' => $boundary,
                'list' => $list,
                'end' => $nextStart + $itemCount - 1,
            ];
            if ($previousIndex === null) {
                $contexts[] = $nextEntry;
            } else {
                $contexts[$previousIndex] = $nextEntry;
            }
        }
    }

    private function orderedListHasContentBetween(DOMElement $previousList, DOMElement $currentList): bool
    {
        if ($previousList->parentNode !== $currentList->parentNode) {
            return true;
        }

        for ($node = $previousList->nextSibling; $node !== null && $node !== $currentList; $node = $node->nextSibling) {
            if ($node instanceof \DOMText) {
                if (trim($node->textContent ?? '') !== '') {
                    return true;
                }
            } elseif ($node instanceof DOMElement && $this->hasMeaningfulListItemContent($node)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<int>  $parentNumbers
     */
    private function syncListMarkers(DOMNode $parent, array $parentNumbers = []): void
    {
        if ($parent instanceof DOMElement
            && \in_array(strtolower($parent->tagName), ['ol', 'ul'], true)) {
            $isOrdered = strtolower($parent->tagName) === 'ol';
            $nextNumber = $this->safeListNumber($parent->getAttribute('start')) ?? 1;

            foreach (iterator_to_array($parent->childNodes) as $child) {
                if (! $child instanceof DOMElement) {
                    continue;
                }

                if (strtolower($child->tagName) !== 'li') {
                    $this->syncListMarkers($child, $parentNumbers);

                    continue;
                }

                $childNumbers = $parentNumbers;
                if ($isOrdered) {
                    $childNumbers[] = $nextNumber;
                    $child->setAttribute('data-letter-list-number', implode('.', $childNumbers));
                    $nextNumber++;
                } else {
                    $child->removeAttribute('data-letter-list-number');
                }

                $hasNestedList = $child->getElementsByTagName('ol')->length > 0
                    || $child->getElementsByTagName('ul')->length > 0;
                if ($isOrdered && $hasNestedList && ! $this->hasMeaningfulListItemContent($child)) {
                    $child->setAttribute('data-letter-list-container', 'true');
                } else {
                    $child->removeAttribute('data-letter-list-container');
                }

                $this->syncListMarkers($child, $childNumbers);
            }

            return;
        }

        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $this->syncListMarkers($child, $parentNumbers);
            }
        }
    }

    private function hasMeaningfulListItemContent(DOMNode $node): bool
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return preg_match('/\S/u', $node->textContent ?? '') === 1;
        }

        if (! $node instanceof DOMElement) {
            return false;
        }

        $tag = strtolower($node->tagName);
        if (\in_array($tag, ['ol', 'ul', 'br'], true)) {
            return false;
        }
        if (\in_array($tag, ['img', 'hr', 'table'], true)) {
            return true;
        }

        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($this->hasMeaningfulListItemContent($child)) {
                return true;
            }
        }

        return false;
    }

    private function safeListNumber(string $value): ?int
    {
        return preg_match('/^[1-9]\d{0,5}$/D', $value) === 1 ? (int) $value : null;
    }

    private function sanitizeChildren(DOMNode $parent, string $sectionAttribute): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (\in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'], true)) {
                    $parent->removeChild($child);

                    continue;
                }

                if (! \in_array($tag, self::ALLOWED_TAGS, true)) {
                    $this->sanitizeChildren($child, $sectionAttribute);
                    foreach (iterator_to_array($child->childNodes) as $grandchild) {
                        $parent->insertBefore($grandchild, $child);
                    }
                    $parent->removeChild($child);

                    continue;
                }

                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    $value = trim($attribute->value);

                    if ($name === 'style') {
                        $style = $this->sanitizeStyle($value);
                        if ($style !== '') {
                            $child->setAttribute('style', $style);

                            continue;
                        }
                    } elseif ($tag === 'ol' && $name === 'start'
                        && $this->safeListNumber($value) !== null) {
                        continue;
                    } elseif ($tag === 'li'
                        && \in_array($name, [
                            'data-letter-marker-bold',
                            'data-letter-marker-italic',
                            'data-letter-marker-underline',
                        ], true)
                        && $value === 'true') {
                        continue;
                    } elseif ($tag === 'table' && $name === 'class'
                        && \in_array($value, ['letter-details-table', 'letter-space-between', 'letter-template-table'], true)) {
                        continue;
                    } elseif ($tag === 'img' && $name === 'src'
                        && $this->isSafeImageDataUri($value, \in_array($sectionAttribute, ['header_html', 'footer_html'], true))) {
                        continue;
                    } elseif ($tag === 'img' && $name === 'data-template-artwork'
                        && $value === ($sectionAttribute === 'header_html' ? 'header' : ($sectionAttribute === 'footer_html' ? 'footer' : ''))) {
                        continue;
                    } elseif ($tag === 'img' && $name === 'alt' && mb_strlen($value) <= 200) {
                        continue;
                    }

                    $child->removeAttribute($name);
                }

                if ($tag === 'img' && ! $child->hasAttribute('src')) {
                    $parent->removeChild($child);

                    continue;
                }

                $this->sanitizeChildren($child, $sectionAttribute);

                continue;
            }

            if ($child instanceof \DOMText) {
                continue;
            }

            $parent->removeChild($child);
        }
    }

    private function isSafeImageDataUri(string $value, bool $isLetterheadSection): bool
    {
        if (\strlen($value) > 4 * (int) ceil(self::MAX_IMAGE_BYTES / 3) + 32
            || preg_match('/\Adata:image\/(png|jpeg|webp);base64,([A-Za-z0-9+\/]+={0,2})\z/D', $value, $matches) !== 1) {
            return false;
        }

        $imageBytes = base64_decode($matches[2], true);
        if (! \is_string($imageBytes) || \strlen($imageBytes) > self::MAX_IMAGE_BYTES) {
            return false;
        }

        $mime = match ($matches[1]) {
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };
        $detectedMime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($imageBytes);
        $imageInfo = getimagesizefromstring($imageBytes);

        $maxWidth = $isLetterheadSection ? 2480 : 2400;
        $imageWidth = $imageInfo[0] ?? 0;
        $imageHeight = $imageInfo[1] ?? 0;

        return $detectedMime === $mime
            && \is_array($imageInfo)
            && ($imageInfo['mime'] ?? null) === $mime
            && $imageWidth <= $maxWidth
            && $imageHeight <= 2400;
    }

    private function sanitizeStyle(string $style): string
    {
        $safeStyles = [];
        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }

            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $property = strtolower($property);
            $value = strtolower($value);

            $safe = match ($property) {
                'text-align' => \in_array($value, ['left', 'center', 'right', 'justify'], true),
                'line-height' => $this->isSafeLineHeight($value),
                'font-family' => \in_array(trim($value, "\"'"), self::ALLOWED_FONT_FAMILIES, true),
                'font-size' => preg_match('/^(?:[1-6]?\d(?:\.\d+)?)(?:pt|px|em|%)$/D', $value) === 1,
                'width', 'max-width' => preg_match('/^(?:100|[1-9]?\d)(?:\.\d+)?%$|^(?:[1-9]\d{0,2}|1[01]\d{2}|1200)px$|^auto$/D', $value) === 1,
                'height' => preg_match('/^(?:[1-9]\d{0,2}|1[0-5]\d{2}|1600)px$|^auto$/D', $value) === 1,
                default => false,
            };

            if ($safe) {
                $safeStyles[] = $property.':'.$value;
            }
        }

        return implode(';', $safeStyles);
    }

    private function isSafeLineHeight(string $value): bool
    {
        if (\in_array($value, ['1', '1.15', '1.5', '2'], true)) {
            return true;
        }

        if (preg_match('/^(\d+(?:\.\d+)?)pt$/D', $value, $match) !== 1) {
            return false;
        }

        $points = (float) $match[1];

        return $points >= 6 && $points <= 100;
    }
}
