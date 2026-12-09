<?php

namespace App\Http\Controllers\Letter;

use App\Http\Controllers\Controller;
use App\Models\LetterTemplate;
use App\Support\LetterDocumentRenderer;
use App\Support\LetterTemplateContent;
use App\Support\TemplateDocxRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TemplateDownloadController extends Controller
{
    public function __invoke(
        Request $request,
        string $template,
        string $format,
        LetterTemplateContent $content,
        LetterDocumentRenderer $pdfRenderer,
        TemplateDocxRenderer $docxRenderer,
    ): StreamedResponse {
        $identity = $request->attributes->get('letter.identity');
        $organizationId = $identity['organization']['id'];
        $letterTemplate = LetterTemplate::query()
            ->where('organization_id', $organizationId)
            ->whereKey($template)
            ->firstOrFail();
        $version = DB::connection('letter')->table('letter_template_versions')
            ->where('organization_id', $organizationId)
            ->where('template_id', $letterTemplate->getKey())
            ->orderByDesc('version_no')
            ->first();
        abort_if($version === null, 404);

        $headerHtml = $content->sanitizeHtml((string) ($version->header_html ?? ''), 'header_html');
        $bodyHtml = $content->sanitizeHtml((string) $version->body_html, 'body_html');
        $footerHtml = $content->sanitizeHtml((string) ($version->footer_html ?? ''), 'footer_html');

        [$document, $mimeType] = match ($format) {
            'pdf' => [
                $pdfRenderer->renderPdf($bodyHtml, $headerHtml, $footerHtml),
                'application/pdf',
            ],
            'docx' => [
                $docxRenderer->render($bodyHtml, $headerHtml, $footerHtml),
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ],
            default => abort(404),
        };
        $filename = (Str::slug((string) $letterTemplate->getAttribute('title')) ?: 'template').'.'.$format;

        return response()->streamDownload(
            static function () use ($document): void {
                echo $document;
            },
            $filename,
            ['Content-Type' => $mimeType],
        );
    }
}
