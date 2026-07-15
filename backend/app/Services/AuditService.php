<?php

namespace App\Services;

use App\Modules\Core\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AuditService
{
    public static function log(
        string $event,
        string $module,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?Request $request = null,
    ): AuditLog {
        $request ??= request();
        $user = $request?->user();
        $organizationId = app()->bound('current_organization_id')
            ? (int) app('current_organization_id')
            : ($user?->organization_id ?? $auditable?->getAttribute('organization_id'));

        $log = AuditLog::create([
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'event' => $event,
            'auditable_type' => $auditable ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'module' => $module,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'description' => $description,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
        ]);

        Log::channel('audit')->info($event, [
            'audit_id' => $log->id,
            'organization_id' => $organizationId,
            'user_id' => $user?->id,
            'module' => $module,
            'auditable_type' => $log->auditable_type,
            'auditable_id' => $log->auditable_id,
            'ip' => $request?->ip(),
        ]);

        return $log;
    }

    public static function logPermissionDenied(Request $request, ?string $permission): void
    {
        self::log(
            event: 'security.permission_denied',
            module: 'core',
            description: "Permission denied: {$permission}",
            request: $request,
        );
    }

    public static function logSensitiveAction(
        string $event,
        string $module,
        Model $model,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
    ): AuditLog {
        return self::log(
            event: $event,
            module: $module,
            auditable: $model,
            oldValues: $oldValues,
            newValues: $newValues,
            description: $description,
        );
    }

    public static function logDocumentAccess(Model $document, string $action): AuditLog
    {
        return self::log(
            event: "document.{$action}",
            module: 'documents',
            auditable: $document,
            description: "Document {$action}: {$document->getAttribute('name')}",
        );
    }
}
