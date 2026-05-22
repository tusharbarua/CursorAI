<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DocumentResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Requests\UploadProjectDocumentRequest;
use App\Modules\Documents\Services\DocumentStorageService;
use App\Modules\Documents\Services\ProjectDocumentService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjectDocumentController extends ApiController
{
    public function __construct(
        protected ProjectDocumentService $documents,
        protected DocumentStorageService $storage,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $items = $this->documents->listForProject($project, $request->only([
            'category', 'folder_id', 'is_archived', 'search', 'q',
        ]));

        return $this->success(DocumentResource::collection($items));
    }

    public function upload(UploadProjectDocumentRequest $request, Project $project): JsonResponse
    {
        $files = $request->file('files', []);
        $uploaded = $this->documents->upload(
            $project,
            (int) $request->user()->id,
            is_array($files) ? $files : [$files],
            $request->validated()
        );

        return $this->created(DocumentResource::collection($uploaded));
    }

    public function show(Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        return $this->success(new DocumentResource(
            $document->load(['folder', 'tags', 'uploader', 'currentVersion', 'versions'])
        ));
    }

    public function download(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        if (! $this->canAccessDocument($request, $document)) {
            return $this->error('You do not have access to this document.', 403);
        }

        if (! $this->storage->exists($document)) {
            return $this->error('File not found in storage.', 404);
        }

        $this->documents->incrementDownloadCount($document, (int) $request->user()->id);
        $this->storage->logAccess($document, 'download');

        $minutes = (int) config('security.document_signed_url_minutes', 15);

        return $this->success([
            'url' => $this->storage->signedDownloadUrl($document, $minutes),
            'expires_at' => now()->addMinutes($minutes)->toIso8601String(),
            'filename' => $document->original_filename,
        ]);
    }

    public function preview(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        if (! $this->canAccessDocument($request, $document)) {
            return $this->error('You do not have access to this document.', 403);
        }

        if (! $this->storage->exists($document)) {
            return $this->error('File not found in storage.', 404);
        }

        $this->documents->recordActivity($document, (int) $request->user()->id, 'viewed');
        $this->storage->logAccess($document, 'preview');

        $minutes = (int) config('security.document_signed_url_minutes', 15);

        return $this->success([
            'url' => $this->storage->signedDownloadUrl($document, $minutes),
            'expires_at' => now()->addMinutes($minutes)->toIso8601String(),
            'filename' => $document->original_filename,
            'inline' => true,
        ]);
    }

    public function archive(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $document = $this->documents->archive($document, (int) $request->user()->id);

        return $this->success(new DocumentResource($document));
    }

    public function restore(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $document = $this->documents->restoreFromTrash($document, (int) $request->user()->id);

        return $this->success(new DocumentResource($document));
    }

    public function signedDownload(Request $request, Document $document): StreamedResponse
    {
        if (! $this->storage->exists($document)) {
            abort(404, 'File not found in storage.');
        }

        $this->storage->logAccess($document, 'signed_download');

        return response()->streamDownload(function () use ($document): void {
            $stream = $this->storage->streamContents($document);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, $document->original_filename, [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
        ]);
    }

    protected function canAccessDocument(Request $request, Document $document): bool
    {
        $user = $request->user();

        if ($user->hasRole('super-admin')) {
            return true;
        }

        if ($document->visibility === 'private' && $document->uploaded_by !== $user->id) {
            return false;
        }

        return true;
    }

    public function destroy(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $this->documents->softDelete($document, (int) $request->user()->id);

        return $this->success(null, 'Document deleted');
    }
}
