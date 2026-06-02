<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\QuotationTemplate;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class QuotationTemplateService
{
    public function paginate(int $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = QuotationTemplate::query()
            ->where('organization_id', $organizationId);

        if ($filters['is_active'] ?? null) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOLEAN));
        }

        if ($search = $filters['search'] ?? null) {
            $query->where('name', 'ilike', "%{$search}%");
        }

        return $query->orderByDesc('is_default')->orderBy('name')->paginate($perPage);
    }

    public function getDefault(int $organizationId): ?QuotationTemplate
    {
        return QuotationTemplate::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where('is_default', true)
            ->first()
            ?? QuotationTemplate::query()
                ->where('organization_id', $organizationId)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
    }

    public function create(int $organizationId, array $data): QuotationTemplate
    {
        return DB::transaction(function () use ($organizationId, $data) {
            $data['organization_id'] = $organizationId;

            if (! empty($data['is_default'])) {
                $this->clearDefault($organizationId);
            }

            return QuotationTemplate::create($data);
        });
    }

    public function update(QuotationTemplate $template, array $data): QuotationTemplate
    {
        return DB::transaction(function () use ($template, $data) {
            if (! empty($data['is_default'])) {
                $this->clearDefault($template->organization_id, $template->id);
            }

            $template->update($data);

            return $template->fresh();
        });
    }

    public function delete(QuotationTemplate $template): void
    {
        if ($template->is_default) {
            throw new \InvalidArgumentException('Cannot delete the default quotation template.');
        }

        $template->delete();
    }

    public function uploadLogo(QuotationTemplate $template, UploadedFile $file): QuotationTemplate
    {
        $path = $file->store(
            'quotation-templates/' . $template->organization_id,
            'public'
        );

        $template->update(['logo_path' => $path]);

        return $template->fresh();
    }

    public function uploadCover(QuotationTemplate $template, UploadedFile $file): QuotationTemplate
    {
        $path = $file->store(
            'quotation-templates/' . $template->organization_id,
            'public'
        );

        $styling = $template->styling ?? [];
        $styling['cover_image_path'] = $path;
        $template->update(['styling' => $styling]);

        return $template->fresh();
    }

    public function uploadWatermark(QuotationTemplate $template, UploadedFile $file): QuotationTemplate
    {
        $path = $file->store(
            'quotation-templates/' . $template->organization_id,
            'public'
        );

        $styling = $template->styling ?? [];
        $styling['watermark_path'] = $path;
        $template->update(['styling' => $styling]);

        return $template->fresh();
    }

    public function uploadSignature(QuotationTemplate $template, UploadedFile $file): QuotationTemplate
    {
        $path = $file->store(
            'quotation-templates/' . $template->organization_id,
            'public'
        );

        $styling = $template->styling ?? [];
        $styling['signature_image_path'] = $path;
        $template->update(['styling' => $styling]);

        return $template->fresh();
    }

    protected function clearDefault(int $organizationId, ?int $exceptId = null): void
    {
        QuotationTemplate::query()
            ->where('organization_id', $organizationId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->update(['is_default' => false]);
    }
}
