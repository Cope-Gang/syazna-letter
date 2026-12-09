<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TemplateContentUploadStore
{
    public const CHUNK_BYTES = 2_600;

    private const MAX_HTML_BYTES = 7_000_000;

    private const MAX_IMAGE_BYTES = 5_000_000;

    private const MAX_JSON_BYTES = 30_000;

    /**
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     */
    public function storeChunk(
        string $uploadId,
        int $chunkIndex,
        int $chunkCount,
        string $contentType,
        string $chunkData,
        array $identity,
    ): void {
        if (! Str::isUuid($uploadId)) {
            abort(404);
        }

        if (! \in_array($contentType, ['text/html', 'application/json', 'image/png', 'image/jpeg', 'image/webp'], true)) {
            $this->invalidUpload();
        }

        $maxBytes = match ($contentType) {
            'text/html' => self::MAX_HTML_BYTES,
            'application/json' => self::MAX_JSON_BYTES,
            default => self::MAX_IMAGE_BYTES,
        };
        $maxChunks = (int) ceil($maxBytes / self::CHUNK_BYTES);
        if ($chunkCount < 1
            || $chunkCount > $maxChunks
            || $chunkIndex < 0
            || $chunkIndex >= $chunkCount
            || $chunkData === ''
            || \strlen($chunkData) > self::CHUNK_BYTES
            || $chunkIndex < $chunkCount - 1 && \strlen($chunkData) !== self::CHUNK_BYTES) {
            $this->invalidUpload();
        }

        $connection = DB::connection('letter');
        $uploads = $connection->table('letter_template_upload_chunks');
        if ($chunkIndex === 0) {
            $uploads->where('expires_at', '<=', now())->delete();
        }

        $existing = $connection->table('letter_template_upload_chunks')
            ->where('upload_id', $uploadId)
            ->first();
        if ($existing !== null) {
            if ($existing->organization_id !== $identity['organization']['id']
                || $existing->uploaded_by_user_id !== $identity['user']['id']) {
                abort(403);
            }
        }

        if ($existing !== null
            && ((int) $existing->chunk_count !== $chunkCount
                || $existing->content_type !== $contentType)) {
            $this->invalidUpload();
        }

        $connection->table('letter_template_upload_chunks')->updateOrInsert(
            [
                'upload_id' => $uploadId,
                'chunk_index' => $chunkIndex,
            ],
            [
                'chunk_count' => $chunkCount,
                'content_type' => $contentType,
                'organization_id' => $identity['organization']['id'],
                'uploaded_by_user_id' => $identity['user']['id'],
                'chunk_data' => $chunkData,
                'created_at' => now(),
                'expires_at' => now()->addHours(2),
            ],
        );
    }

    /**
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     * @return array{html: array{header: string, body: string, footer: string}, upload_ids: list<string>}
     */
    public function resolveSections(array $validated, array $identity): array
    {
        $html = [];
        $consumedUploadIds = [];

        foreach (['header', 'body', 'footer'] as $section) {
            $field = "{$section}_html";
            $uploadField = "{$field}_upload_id";
            $uploadId = $validated[$uploadField] ?? null;

            if (\is_string($uploadId) && $uploadId !== '') {
                if (($validated[$field] ?? '') !== '') {
                    $this->invalidUpload();
                }

                $sectionContent = $this->assemble(
                    $uploadId,
                    ['text/html'],
                    self::MAX_HTML_BYTES,
                    $identity,
                    $field,
                );
                $html[$section] = $sectionContent['data'];
                $consumedUploadIds[] = $uploadId;
            } else {
                $html[$section] = $validated[$field] ?? '';
            }

            $html[$section] = $this->resolveImageReferences(
                $html[$section],
                $section,
                $identity,
                $consumedUploadIds,
            );
        }

        return [
            'html' => $html,
            'upload_ids' => array_values(array_unique($consumedUploadIds)),
        ];
    }

    /**
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     * @return array{content_type: string, data: string}
     */
    public function resolveTemplatePayload(string $uploadId, array $identity): array
    {
        return $this->assemble(
            $uploadId,
            ['application/json'],
            self::MAX_JSON_BYTES,
            $identity,
            'payload_upload_id',
        );
    }

    /**
     * @param  list<string>  $uploadIds
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     */
    public function deleteUploads(array $uploadIds, array $identity): void
    {
        if ($uploadIds === []) {
            return;
        }

        DB::connection('letter')->table('letter_template_upload_chunks')
            ->whereIn('upload_id', $uploadIds)
            ->where('organization_id', $identity['organization']['id'])
            ->where('uploaded_by_user_id', $identity['user']['id'])
            ->delete();
    }

    /**
     * @param  list<string>  $allowedTypes
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     * @return array{content_type: string, data: string}
     */
    private function assemble(
        string $uploadId,
        array $allowedTypes,
        int $maxBytes,
        array $identity,
        string $errorField,
    ): array {
        if (! Str::isUuid($uploadId)) {
            $this->incompleteUpload($errorField);
        }

        $chunks = DB::connection('letter')->table('letter_template_upload_chunks')
            ->where('upload_id', $uploadId)
            ->where('organization_id', $identity['organization']['id'])
            ->where('uploaded_by_user_id', $identity['user']['id'])
            ->where('expires_at', '>', now())
            ->orderBy('chunk_index')
            ->get(['chunk_index', 'chunk_count', 'content_type', 'chunk_data']);

        $firstChunk = $chunks->first();
        if ($firstChunk === null
            || ! \in_array($firstChunk->content_type, $allowedTypes, true)
            || (int) $firstChunk->chunk_count !== $chunks->count()
            || (int) $firstChunk->chunk_index !== 0) {
            $this->incompleteUpload($errorField);
        }

        $parts = [];
        $totalBytes = 0;
        foreach ($chunks as $index => $chunk) {
            if ((int) $chunk->chunk_index !== $index
                || (int) $chunk->chunk_count !== (int) $firstChunk->chunk_count
                || $chunk->content_type !== $firstChunk->content_type) {
                $this->incompleteUpload($errorField);
            }

            $data = $chunk->chunk_data;
            if (\is_resource($data)) {
                $data = stream_get_contents($data);
            }
            if (! \is_string($data)) {
                $this->incompleteUpload($errorField);
            }

            $totalBytes += \strlen($data);
            if ($totalBytes > $maxBytes) {
                $message = match ($maxBytes) {
                    self::MAX_IMAGE_BYTES => __('Choose a PNG, JPEG, or WebP image up to 5 MB.'),
                    self::MAX_JSON_BYTES => __('Template details are too large to save.'),
                    default => __('Template content must not exceed 7 MB in total.'),
                };
                throw ValidationException::withMessages([
                    $errorField => $message,
                ]);
            }
            $parts[] = $data;
        }

        return [
            'content_type' => $firstChunk->content_type,
            'data' => implode('', $parts),
        ];
    }

    /**
     * @param  array{user: array{id: string}, organization: array{id: string}}  $identity
     * @param  list<string>  $consumedUploadIds
     */
    private function resolveImageReferences(
        string $html,
        string $section,
        array $identity,
        array &$consumedUploadIds,
    ): string {
        $resolvedHtml = preg_replace_callback(
            '/\bsrc=(["\'])template-image-upload:([0-9a-f-]{36})\1/i',
            function (array $matches) use ($section, $identity, &$consumedUploadIds): string {
                $uploadId = $matches[2];
                $image = $this->assemble(
                    $uploadId,
                    ['image/png', 'image/jpeg', 'image/webp'],
                    self::MAX_IMAGE_BYTES,
                    $identity,
                    "{$section}_html",
                );
                $imageInfo = getimagesizefromstring($image['data']);
                if (! \is_array($imageInfo)
                    || ($imageInfo['mime'] ?? null) !== $image['content_type']
                    || ! \in_array($image['content_type'], ['image/png', 'image/jpeg', 'image/webp'], true)
                    || $imageInfo[0] > ($section === 'header' || $section === 'footer' ? 2480 : 2400)
                    || $imageInfo[1] > 2400) {
                    $this->incompleteUpload("{$section}_html");
                }

                $consumedUploadIds[] = $uploadId;
                $dataUri = 'data:'.$image['content_type'].';base64,'.base64_encode($image['data']);

                return 'src='.$matches[1].$dataUri.$matches[1];
            },
            $html,
        );

        if (! \is_string($resolvedHtml) || stripos($resolvedHtml, 'template-image-upload:') !== false) {
            $this->incompleteUpload("{$section}_html");
        }

        return $resolvedHtml;
    }

    private function invalidUpload(): never
    {
        throw ValidationException::withMessages([
            'image_uploads' => __('The image upload is invalid. Please try again.'),
        ]);
    }

    private function incompleteUpload(string $field): never
    {
        throw ValidationException::withMessages([
            $field => __('The image upload is incomplete or expired. Please upload it again.'),
        ]);
    }
}
