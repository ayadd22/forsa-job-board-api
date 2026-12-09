<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Services\Files\FileUploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CvController extends Controller
{
    public function store(
        Request $request,
        Application $application,
        FileUploadService $fileUploadService
    ) {
        if ($application->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'You are not authorized to upload a CV for this application.',
            ], 403);
        }

        $validated = $request->validate([
            'cv' => ['required', 'file', 'max:5120'],
        ]);

        $attachment = $fileUploadService->upload(
            $validated['cv'],
            $application,
            $request->user()
        );

        return response()->json([
            'message' => 'CV uploaded successfully.',
            'cv' => [
                'id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime_type' => $attachment->mime_type,
                'size' => $attachment->size,
                'created_at' => $attachment->created_at,
            ],
        ], 201);
    }

    public function download(Request $request, Application $application)
    {
        $this->authorize('downloadCv', $application);

        $attachment = $application->attachments()
            ->where('collection', 'cv')
            ->latest()
            ->first();

        if (! $attachment) {
            return response()->json([
                'message' => 'CV not found.',
            ], 404);
        }

        if ($attachment->disk !== 'private') {
            abort(404);
        }

        $disk = Storage::disk('private');

        if (! $disk->exists($attachment->path)) {
            abort(404);
        }

        return response()->download(
            $disk->path($attachment->path),
            $attachment->original_name,
            ['Content-Type' => 'application/pdf']
        );
    }
}
