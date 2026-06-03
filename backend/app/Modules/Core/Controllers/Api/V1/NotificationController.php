<?php

namespace App\Modules\Core\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Modules\Core\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends ApiController
{
    public function __construct(
        protected NotificationService $notifications
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->notifications->paginateForUser(
            $request->user()->organization_id,
            $request->user()->id,
            min($request->integer('per_page', 20), 50)
        );

        return $this->paginated($paginator);
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = $this->notifications->unreadCount(
            $request->user()->organization_id,
            $request->user()->id
        );

        return $this->success(['unread_count' => $count]);
    }

    public function markRead(Request $request, string $notificationId): JsonResponse
    {
        $updated = $this->notifications->markRead(
            $request->user()->organization_id,
            $request->user()->id,
            $notificationId
        );

        abort_unless($updated, 404, 'Notification not found.');

        return $this->success(null, 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = $this->notifications->markAllRead(
            $request->user()->organization_id,
            $request->user()->id
        );

        return $this->success(['marked_read' => $count]);
    }
}
