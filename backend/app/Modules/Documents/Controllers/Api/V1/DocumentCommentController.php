<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DocumentCommentResource;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\DocumentComment;
use App\Modules\Documents\Services\ProjectDocumentService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentCommentController extends ApiController
{
    public function __construct(
        protected ProjectDocumentService $documents,
    ) {}

    public function index(Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $comments = $document->comments()->with('user')->orderByDesc('created_at')->get();

        return $this->success(DocumentCommentResource::collection($comments));
    }

    public function store(Request $request, Project $project, Document $document): JsonResponse
    {
        if ($document->project_id !== $project->id) {
            return $this->error('Document does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'body' => ['required', 'string'],
            'markup_data' => ['nullable', 'array'],
        ]);

        $comment = DocumentComment::create([
            'organization_id' => $document->organization_id,
            'document_id' => $document->id,
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
            'markup_data' => $validated['markup_data'] ?? null,
        ]);

        $this->documents->recordActivity($document, (int) $request->user()->id, 'commented');

        return $this->created(new DocumentCommentResource($comment->load('user')));
    }
}
