<?php

namespace App\Observers;

use App\Modules\Core\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Database\Eloquent\Model;

class AuditableObserver
{
    /** @var list<class-string<Model>> */
    protected array $watched = [];

    public function __construct()
    {
        $this->watched = config('audit.models', []);
    }

    public function created(Model $model): void
    {
        if (! $this->shouldAudit($model)) {
            return;
        }

        AuditService::logSensitiveAction(
            event: $this->eventName($model, 'created'),
            module: $this->moduleFor($model),
            model: $model,
            newValues: $this->filterAttributes($model, $model->getAttributes()),
        );
    }

    public function updated(Model $model): void
    {
        if (! $this->shouldAudit($model)) {
            return;
        }

        $changes = $model->getChanges();

        if ($changes === []) {
            return;
        }

        AuditService::logSensitiveAction(
            event: $this->eventName($model, 'updated'),
            module: $this->moduleFor($model),
            model: $model,
            oldValues: array_intersect_key($model->getOriginal(), $changes),
            newValues: $changes,
        );
    }

    public function deleted(Model $model): void
    {
        if (! $this->shouldAudit($model)) {
            return;
        }

        AuditService::logSensitiveAction(
            event: $this->eventName($model, 'deleted'),
            module: $this->moduleFor($model),
            model: $model,
            oldValues: $this->filterAttributes($model, $model->getAttributes()),
        );
    }

    protected function shouldAudit(Model $model): bool
    {
        return in_array($model::class, $this->watched, true);
    }

    protected function moduleFor(Model $model): string
    {
        return config('audit.modules.'.$model::class, 'core');
    }

    protected function eventName(Model $model, string $action): string
    {
        $base = class_basename($model);

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base)).'.'.$action;
    }

    /** @param  array<string, mixed>  $attributes */
    protected function filterAttributes(Model $model, array $attributes): array
    {
        unset($attributes['password'], $attributes['remember_token']);

        return $attributes;
    }
}
