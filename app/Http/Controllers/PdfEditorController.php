<?php

namespace App\Http\Controllers;

use App\Http\Requests\PdfUploadRequest;
use App\Models\EditorSession;
use App\Models\UploadedFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfEditorController extends Controller
{
    public function upload(PdfUploadRequest $request): JsonResponse
    {
        $uploaded = $request->file('pdf');

        $storedName = Str::uuid()->toString().'.pdf';
        $storedPath = $uploaded->storeAs('uploads/'.now()->format('Y/m/d'), $storedName, 'public');

        $file = UploadedFile::create([
            'user_id' => $request->user()?->id,
            'original_name' => $uploaded->getClientOriginalName(),
            'stored_name' => $storedName,
            'path' => $storedPath,
            'mime_type' => $uploaded->getMimeType() ?: 'application/pdf',
            'size' => (int) $uploaded->getSize(),
            'expires_at' => now()->addHours((int) config('pdf.session_expiry_hours', 24)),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'File uploaded successfully.',
            'data' => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'size' => $file->size,
                'expires_at' => $file->expires_at?->toIso8601String(),
                'preview_url' => route('editor.file.show', $file, false),
                'download_url' => route('download', $file, false),
            ],
        ]);
    }

    public function saveSession(Request $request): JsonResponse
    {
        $payload = $request->validate([
            'uploaded_file_id' => ['required', 'exists:uploaded_files,id'],
            'session_data' => ['required', 'array'],
        ]);

        $file = UploadedFile::query()->findOrFail($payload['uploaded_file_id']);
        if ($file->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'This file has expired. Please upload it again.',
            ], 410);
        }

        $session = EditorSession::query()->updateOrCreate(
            [
                'uploaded_file_id' => $file->id,
                'user_id' => $request->user()?->id,
            ],
            [
                'session_data' => $payload['session_data'],
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Editor session saved.',
            'data' => [
                'id' => $session->id,
                'uploaded_file_id' => $session->uploaded_file_id,
            ],
        ]);
    }

    public function getSession(EditorSession $session): JsonResponse
    {
        if ($session->uploadedFile?->isExpired()) {
            return response()->json([
                'success' => false,
                'message' => 'Session file has expired.',
            ], 410);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $session->id,
                'uploaded_file_id' => $session->uploaded_file_id,
                'session_data' => $session->session_data,
                'updated_at' => $session->updated_at?->toIso8601String(),
            ],
        ]);
    }

    public function show(UploadedFile $file): BinaryFileResponse
    {
        $this->abortIfUnavailable($file);

        $fullPath = storage_path('app/public/'.$file->path);

        return response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$file->original_name.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function download(UploadedFile $file): BinaryFileResponse
    {
        $this->abortIfUnavailable($file);

        return response()->download(
            storage_path('app/public/'.$file->path),
            'docify-'.$file->original_name
        );
    }

    private function abortIfUnavailable(UploadedFile $file): void
    {
        abort_if($file->isExpired(), 410, 'This file has expired.');
        abort_unless(Storage::disk('public')->exists($file->path), 404, 'File not found.');
    }
}
