<?php

namespace App\Http\Controllers\Letter;

use App\Http\Controllers\Controller;
use App\Support\TemplateContentUploadStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TemplateContentUploadController extends Controller
{
    public function storeChunk(
        Request $request,
        string $uploadId,
        int $chunkIndex,
        int $chunkCount,
        TemplateContentUploadStore $uploads,
    ): JsonResponse {
        $validated = $request->validate([
            'chunk_data' => ['required', 'string', 'max:3504', 'regex:/\A[A-Za-z0-9_-]+\z/'],
        ]);
        $identity = $request->attributes->get('letter.identity');
        $encodedChunk = strtr($validated['chunk_data'], '-_', '+/');
        $encodedChunk .= str_repeat('=', (4 - \strlen($encodedChunk) % 4) % 4);
        $protectedChunk = base64_decode($encodedChunk, true);
        abort_if($protectedChunk === false || \strlen($protectedChunk) < 28, 400, __('The image upload is invalid. Please try again.'));

        $csrfToken = (string) $request->header('X-CSRF-TOKEN', '');
        abort_if($csrfToken === '', 403);
        $encryptionKey = hash('sha256', 'template-content-upload:'.$csrfToken, true);
        $initializationVector = substr($protectedChunk, 0, 12);
        $authenticationTag = substr($protectedChunk, -16);
        $cipherText = substr($protectedChunk, 12, -16);
        $chunkData = openssl_decrypt(
            $cipherText,
            'aes-256-gcm',
            $encryptionKey,
            OPENSSL_RAW_DATA,
            $initializationVector,
            $authenticationTag,
            'template-content-upload',
        );
        abort_if($chunkData === false, 400, __('The image upload is invalid. Please try again.'));

        $uploads->storeChunk(
            $uploadId,
            $chunkIndex,
            $chunkCount,
            (string) $request->header('X-Upload-Content-Type', ''),
            $chunkData,
            $identity,
        );

        return response()->json(['stored' => true]);
    }

    public function destroy(
        Request $request,
        string $uploadId,
        TemplateContentUploadStore $uploads,
    ): JsonResponse {
        $identity = $request->attributes->get('letter.identity');
        $uploads->deleteUploads([$uploadId], $identity);

        return response()->json(['deleted' => true]);
    }
}
