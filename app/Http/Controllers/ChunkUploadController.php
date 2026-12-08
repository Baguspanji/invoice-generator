<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChunkUploadController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'string', 'max:100'],
            'chunk_index' => ['required', 'integer', 'min:0'],
            'total_chunks' => ['required', 'integer', 'min:1', 'max:5000'],
            'file_name' => ['required', 'string', 'max:255'],
            'chunk' => ['required', 'file', 'max:10240'],
        ]);

        $uploadId = preg_replace('/[^a-zA-Z0-9_-]/', '', $validated['upload_id']);
        $index = (int) $validated['chunk_index'];
        $total = (int) $validated['total_chunks'];
        $fileName = $validated['file_name'];

        $chunkDir = "chunks/{$uploadId}";
        Storage::disk('local')->makeDirectory($chunkDir);
        $chunkPath = "{$chunkDir}/{$index}.part";
        Storage::disk('local')->put($chunkPath, file_get_contents($request->file('chunk')->getRealPath()));

        $metaPath = "{$chunkDir}/meta.json";
        $meta = Storage::disk('local')->exists($metaPath)
            ? json_decode((string) Storage::disk('local')->get($metaPath), true)
            : [];
        $meta['file_name'] = $fileName;
        $meta['total_chunks'] = $total;
        $meta['mime_type'] = $request->file('chunk')->getClientMimeType();
        $meta['chunks'][$index] = true;
        Storage::disk('local')->put($metaPath, json_encode($meta));

        $allPresent = count($meta['chunks'] ?? []) === $total;
        if (! $allPresent) {
            return response()->json([
                'completed' => false,
                'upload_id' => $uploadId,
                'chunk_index' => $index,
            ]);
        }

        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        $safeName = Str::uuid()->toString().($extension ? ".{$extension}" : '');
        $finalPath = "task-attachments/{$safeName}";
        $fullPath = Storage::disk('public')->path($finalPath);
        Storage::disk('public')->makeDirectory('task-attachments');

        $out = fopen($fullPath, 'wb');
        for ($i = 0; $i < $total; $i++) {
            $part = Storage::disk('local')->get("{$chunkDir}/{$i}.part");
            fwrite($out, $part);
        }
        fclose($out);

        $size = Storage::disk('public')->size($finalPath);
        $mime = mime_content_type($fullPath) ?: ($meta['mime_type'] ?? null);

        Storage::disk('local')->deleteDirectory($chunkDir);

        return response()->json([
            'completed' => true,
            'upload_id' => $uploadId,
            'file_name' => $fileName,
            'file_path' => $finalPath,
            'file_size' => $size,
            'mime_type' => $mime,
            'url' => Storage::disk('public')->url($finalPath),
        ]);
    }
}
