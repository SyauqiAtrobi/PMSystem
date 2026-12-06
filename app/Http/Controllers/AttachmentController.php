<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\AttachmentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttachmentController extends Controller
{
    public function __construct(private AttachmentService $attachments) {}

    public function show(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        return Storage::disk('local')->response(
            $attachment->disk_path,
            $attachment->original_name,
            [
                'Content-Type' => $attachment->mime,
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline; filename="'.$attachment->original_name.'"',
                'Cache-Control' => 'private, no-store',
            ],
        );
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $attachment);

        return Storage::disk('local')->download($attachment->disk_path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, Attachment $attachment): JsonResponse
    {
        Gate::authorize('delete', $attachment);

        $this->attachments->delete($attachment);

        return ApiResponse::success('Lampiran dihapus.');
    }
}
