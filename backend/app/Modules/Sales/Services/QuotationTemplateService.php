<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\QuotationTemplate;
use App\Support\QuotationProposalSignature;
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

    public function uploadProposalSignature(QuotationTemplate $template, UploadedFile $file): QuotationTemplate
    {
        $this->assertValidProposalSignatureImage($file);

        $path = $file->store(
            'quotation-templates/' . $template->organization_id,
            'public'
        );

        $styling = $template->styling ?? [];
        $previousPath = $styling['proposal_signature_image_path'] ?? null;
        $styling['proposal_signature_image_path'] = $path;
        $template->update(['styling' => $styling]);

        $this->deleteStoredPublicFile($previousPath);

        return $template->fresh();
    }

    public function removeProposalSignature(QuotationTemplate $template): QuotationTemplate
    {
        $styling = $template->styling ?? [];
        $previousPath = $styling['proposal_signature_image_path'] ?? null;
        unset($styling['proposal_signature_image_path']);
        $template->update(['styling' => $styling]);

        $this->deleteStoredPublicFile($previousPath);

        return $template->fresh();
    }

    /**
     * @param  array{
     *     company_name?: string,
     *     name?: string|null,
     *     designation?: string,
     *     phone?: string|null,
     *     email?: string|null,
     *     website?: string|null,
     *     department?: string
     * }  $data
     */
    public function updateProposalSignatureSettings(QuotationTemplate $template, array $data): QuotationTemplate
    {
        $styling = $template->styling ?? [];

        if (array_key_exists('company_name', $data)) {
            $styling['proposal_signature_company_name'] = $data['company_name'];
        }
        if (array_key_exists('name', $data)) {
            $styling['proposal_signature_name'] = trim((string) ($data['name'] ?? ''));
        }
        if (array_key_exists('designation', $data)) {
            $styling['proposal_signature_designation'] = $data['designation'];
        }
        if (array_key_exists('phone', $data)) {
            $styling['proposal_signature_phone'] = trim((string) ($data['phone'] ?? ''));
        }
        if (array_key_exists('email', $data)) {
            $styling['proposal_signature_email'] = trim((string) ($data['email'] ?? ''));
        }
        if (array_key_exists('website', $data)) {
            $styling['proposal_signature_website'] = trim((string) ($data['website'] ?? ''));
        }
        if (array_key_exists('department', $data)) {
            $styling['proposal_signature_department'] = $data['department'];
        }

        $template->update(['styling' => $styling]);

        return $template->fresh();
    }

    protected function assertValidProposalSignatureImage(UploadedFile $file): void
    {
        $info = @getimagesize($file->getRealPath() ?: '');

        if ($info === false) {
            throw new \InvalidArgumentException('Invalid or corrupted signature image file.');
        }

        [$width, $height] = $info;

        if ($width < QuotationProposalSignature::MIN_WIDTH_PX || $height < QuotationProposalSignature::MIN_HEIGHT_PX) {
            throw new \InvalidArgumentException(
                'Signature image must be at least '
                . QuotationProposalSignature::MIN_WIDTH_PX
                . '×'
                . QuotationProposalSignature::MIN_HEIGHT_PX
                . ' pixels.'
            );
        }
    }

    protected function deleteStoredPublicFile(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }

        $absolute = storage_path('app/public/' . ltrim($relativePath, '/'));

        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    protected function clearDefault(int $organizationId, ?int $exceptId = null): void
    {
        QuotationTemplate::query()
            ->where('organization_id', $organizationId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->update(['is_default' => false]);
    }
}
