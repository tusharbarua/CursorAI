<?php

namespace App\Modules\Sales\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\QuotationTemplateResource;
use App\Modules\Sales\Models\QuotationTemplate;
use App\Modules\Sales\Services\QuotationTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class QuotationTemplateController extends ApiController
{
    public function __construct(
        protected QuotationTemplateService $templates
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->templates->paginate(
            $request->user()->organization_id,
            $request->only(['search', 'is_active']),
            $request->integer('per_page', 25)
        );

        return $this->paginated(
            $paginator->through(fn ($t) => new QuotationTemplateResource($t))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'header_title' => ['nullable', 'string', 'max:255'],
            'header_text' => ['nullable', 'string'],
            'office_address' => ['nullable', 'string'],
            'phone_numbers' => ['nullable', 'array'],
            'email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'social_links' => ['nullable', 'array'],
            'footer_thank_you' => ['nullable', 'string'],
            'bank_details' => ['nullable', 'array'],
            'payment_instructions' => ['nullable', 'string'],
            'signature_block' => ['nullable', 'string'],
            'warranty_notes' => ['nullable', 'string'],
            'disclaimer' => ['nullable', 'string'],
            'styling' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = $this->templates->create(
            $request->user()->organization_id,
            $validated
        );

        return $this->created(new QuotationTemplateResource($template));
    }

    public function show(QuotationTemplate $quotationTemplate): JsonResponse
    {
        return $this->success(new QuotationTemplateResource($quotationTemplate));
    }

    public function update(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
            'header_title' => ['nullable', 'string', 'max:255'],
            'header_text' => ['nullable', 'string'],
            'office_address' => ['nullable', 'string'],
            'phone_numbers' => ['nullable', 'array'],
            'email' => ['nullable', 'email'],
            'website' => ['nullable', 'string', 'max:255'],
            'social_links' => ['nullable', 'array'],
            'footer_thank_you' => ['nullable', 'string'],
            'bank_details' => ['nullable', 'array'],
            'payment_instructions' => ['nullable', 'string'],
            'signature_block' => ['nullable', 'string'],
            'warranty_notes' => ['nullable', 'string'],
            'disclaimer' => ['nullable', 'string'],
            'styling' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = $this->templates->update($quotationTemplate, $validated);

        return $this->success(new QuotationTemplateResource($template));
    }

    public function destroy(QuotationTemplate $quotationTemplate): JsonResponse
    {
        try {
            $this->templates->delete($quotationTemplate);

            return $this->success(null, 'Template deleted');
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function uploadLogo(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'image', 'max:5120'],
        ]);

        $template = $this->templates->uploadLogo($quotationTemplate, $request->file('logo'));

        return $this->success(new QuotationTemplateResource($template), 'Logo uploaded');
    }

    public function uploadCover(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $request->validate([
            'cover' => ['required', 'file', 'mimes:jpeg,jpg,png,gif', 'max:8192'],
        ]);

        $template = $this->templates->uploadCover($quotationTemplate, $request->file('cover'));

        return $this->success(new QuotationTemplateResource($template), 'Cover image uploaded');
    }

    public function uploadWatermark(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $request->validate([
            'watermark' => ['required', 'file', 'image', 'max:5120'],
        ]);

        $template = $this->templates->uploadWatermark($quotationTemplate, $request->file('watermark'));

        return $this->success(new QuotationTemplateResource($template), 'Watermark uploaded');
    }

    public function uploadSignature(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $request->validate([
            'signature' => ['required', 'file', 'mimes:jpeg,jpg,png,gif', 'max:4096'],
        ]);

        $template = $this->templates->uploadSignature($quotationTemplate, $request->file('signature'));

        return $this->success(new QuotationTemplateResource($template), 'Signature image uploaded');
    }

    public function uploadProposalSignature(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $request->validate([
            'signature' => ['required', 'file', 'mimes:jpeg,jpg,png', 'max:2048'],
        ]);

        try {
            $template = $this->templates->uploadProposalSignature(
                $quotationTemplate,
                $request->file('signature')
            );
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->success(new QuotationTemplateResource($template), 'Proposal signature uploaded');
    }

    public function removeProposalSignature(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $template = $this->templates->removeProposalSignature($quotationTemplate);

        return $this->success(new QuotationTemplateResource($template), 'Proposal signature removed');
    }

    public function updateProposalSignatureSettings(Request $request, QuotationTemplate $quotationTemplate): JsonResponse
    {
        $this->ensureSuperAdmin($request);

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:255'],
        ]);

        $template = $this->templates->updateProposalSignatureSettings($quotationTemplate, $validated);

        return $this->success(new QuotationTemplateResource($template), 'Proposal signature settings saved');
    }

    protected function ensureSuperAdmin(Request $request): void
    {
        if (! $request->user()->hasRole('super-admin')) {
            abort(Response::HTTP_FORBIDDEN, 'Only super administrators can manage proposal signatures.');
        }
    }
}
