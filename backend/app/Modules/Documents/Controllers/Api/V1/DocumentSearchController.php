<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DocumentResource;
use App\Modules\Documents\Services\ProjectDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentSearchController extends ApiController
{
    public function __construct(
        protected ProjectDocumentService $documents,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $results = $this->documents->search(
            (int) $request->user()->organization_id,
            $request->only(['q', 'search', 'project_id', 'category', 'tags', 'is_archived'])
        );

        return $this->success(DocumentResource::collection($results));
    }
}
