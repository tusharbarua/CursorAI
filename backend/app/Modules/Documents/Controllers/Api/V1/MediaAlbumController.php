<?php

namespace App\Modules\Documents\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\MediaAlbumResource;
use App\Modules\Documents\Models\ProjectMediaAlbum;
use App\Modules\Documents\Services\MediaAlbumService;
use App\Modules\Projects\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaAlbumController extends ApiController
{
    public function __construct(
        protected MediaAlbumService $albums,
    ) {}

    public function index(Request $request, Project $project): JsonResponse
    {
        $items = $this->albums->listForProject($project, $request->only(['album_type']));

        return $this->success(MediaAlbumResource::collection($items));
    }

    public function store(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'album_type' => ['nullable', 'in:site_progress,drone,thermal,before_after,general'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'captured_date' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
        ]);

        $album = $this->albums->create($project, (int) $request->user()->id, $validated);

        return $this->created(new MediaAlbumResource($album));
    }

    public function show(Project $project, ProjectMediaAlbum $album): JsonResponse
    {
        if ($album->project_id !== $project->id) {
            return $this->error('Album does not belong to this project.', 404);
        }

        return $this->success(new MediaAlbumResource($this->albums->show($album)));
    }

    public function addItems(Request $request, Project $project, ProjectMediaAlbum $album): JsonResponse
    {
        if ($album->project_id !== $project->id) {
            return $this->error('Album does not belong to this project.', 404);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.document_id' => ['required', 'exists:documents,id'],
            'items.*.caption' => ['nullable', 'string', 'max:255'],
            'items.*.comparison_role' => ['nullable', 'in:before,after,none'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $album = $this->albums->addItems($album, $validated['items']);

        return $this->success(new MediaAlbumResource($album));
    }
}
