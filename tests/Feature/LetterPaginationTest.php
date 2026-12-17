<?php

namespace Tests\Feature;

use App\Support\LetterDocumentRenderer;
use App\Support\LetterTemplateContent;
use Tests\TestCase;

class LetterPaginationTest extends TestCase
{
    public function test_nested_ordered_list_markers_keep_their_hierarchy(): void
    {
        $html = app(LetterTemplateContent::class)->sanitizeHtml(
            '<ol start="12"><li>Primary item<ol start="4"><li>Nested item<ol><li>Deepest item</li></ol></li>'
            .'<li>Second nested item</li></ol></li>'
            .'<li>Next primary item</li></ol>',
        );

        $this->assertStringContainsString('data-letter-list-number="1"', $html);
        $this->assertStringContainsString('data-letter-list-number="1.1"', $html);
        $this->assertStringContainsString('data-letter-list-number="1.1.1"', $html);
        $this->assertStringContainsString('data-letter-list-number="1.2"', $html);
        $this->assertStringContainsString('data-letter-list-number="2"', $html);
    }

    public function test_mixed_content_letter_renders_to_approximately_seven_pages(): void
    {
        $bodyHtml = $this->createLongMixedContentLetter();
        $pdf = app(LetterDocumentRenderer::class)->renderPdf(
            $bodyHtml,
            '<p>Workspace notice: this document is confidential.</p>',
            '<p>Prepared for the employee relations team.</p>',
        );

        preg_match_all('/\/Type\s*\/Pages\b[\s\S]*?\/Count\s+(\d+)/', $pdf, $matches);
        $pageCounts = array_map('intval', $matches[1] ?? []);
        $pageCount = max($pageCounts ?: [0]);

        $this->assertSame(7, $pageCount);
    }

    private function createLongMixedContentLetter(): string
    {
        $paragraph = 'The employee is expected to follow the applicable workplace policies, maintain accurate records, '
            .'and contact the responsible manager promptly whenever a decision or supporting information is needed.';
        $longTableCell = str_repeat(
            'Review the supporting information, confirm the applicable requirement, and record the outcome. ',
            10,
        );
        $body = '';

        for ($section = 1; $section <= 7; $section++) {
            $body .= '<h2>Section '.$section.': Responsibilities and review</h2>';
            for ($paragraphNumber = 0; $paragraphNumber < 6; $paragraphNumber++) {
                $body .= '<p>'.$paragraph.' Reference '.$section.'.'.$paragraphNumber
                    .' ends here.Continue with the next sentence without a separating space to exercise a page boundary.</p>';
            }

            $body .= '<ol start="'.($section + 2).'"><li>Primary requirement for section '.$section
                .'<ol><li>Confirm the records and supporting evidence.</li><li>Discuss any exception with the responsible manager.</li></ol>'
                .'</li><li>Record the review decision and its date.</li><li>Provide a clear follow-up action.</li></ol>';
            $body .= '<ul><li>Keep the relevant records current.</li><li>Raise unresolved questions without delay.</li></ul>';
            $body .= '<table class="letter-template-table"><thead><tr><th>Review item</th><th>Required action</th></tr></thead><tbody>'
                .'<tr><td>Section '.$section.'</td><td>Verify the supporting information.</td></tr>'
                .'<tr><td>Follow-up</td><td>'.$longTableCell.'</td></tr></tbody></table>';
        }

        return app(LetterTemplateContent::class)->sanitizeHtml($body);
    }
}
