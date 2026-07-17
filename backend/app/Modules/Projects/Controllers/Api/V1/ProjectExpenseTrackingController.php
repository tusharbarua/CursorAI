<?php

namespace App\Modules\Projects\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ProjectExpenseEntryResource;
use App\Http\Resources\ProjectReceivedEntryResource;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectExpenseAttachment;
use App\Modules\Projects\Models\ProjectExpenseEntry;
use App\Modules\Projects\Models\ProjectExpenseNote;
use App\Modules\Projects\Models\ProjectExpenseReport;
use App\Modules\Projects\Models\ProjectReceivedEntry;
use App\Modules\Projects\Services\ProjectExpenseFileService;
use App\Modules\Projects\Services\ProjectExpenseReportPdfService;
use App\Modules\Projects\Services\ProjectExpenseTrackingService;
use App\Support\ProjectExpenseAuthorization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectExpenseTrackingController extends ApiController
{
    public function __construct(
        protected ProjectExpenseTrackingService $tracking,
        protected ProjectExpenseReportPdfService $pdf
    ) {}

    public function dashboard(Request $request, Project $project): JsonResponse
    {
        $this->authorizeView($request, $project);
        $project->loadMissing('customer');

        return $this->success($this->tracking->dashboard($project, $request->only(['from', 'to'])));
    }

    public function daily(Request $request, Project $project): JsonResponse
    {
        $this->authorizeView($request, $project);

        return $this->success($this->tracking->dailyTable($project, $request->only(['from', 'to'])));
    }

    public function expenseDetails(Request $request, Project $project, string $date): JsonResponse
    {
        $this->authorizeView($request, $project);

        return $this->success($this->tracking->expenseDetailsForDate($project, $date));
    }

    public function receivedDetails(Request $request, Project $project, string $date): JsonResponse
    {
        $this->authorizeView($request, $project);

        return $this->success($this->tracking->receivedDetailsForDate($project, $date));
    }

    public function storeExpense(Request $request, Project $project): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        $data = $this->validateExpense($request);

        try {
            $entry = $this->tracking->createExpense(
                $project,
                $data,
                (int) $request->user()->id,
                $this->extractLineReceipts($request),
                $request->boolean('force')
            );
        } catch (InvalidArgumentException $e) {
            if ($e->getMessage() === 'duplicate_expense_warning') {
                return $this->error('This may be a duplicate expense. Do you still want to save?', 409, [
                    'duplicate_warning' => true,
                ]);
            }
            throw $e;
        }

        return $this->created(new ProjectExpenseEntryResource($entry));
    }

    public function updateExpense(Request $request, Project $project, ProjectExpenseEntry $expense): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        abort_if((int) $expense->project_id !== (int) $project->id, 404);

        $entry = $this->tracking->updateExpense(
            $expense,
            $this->validateExpense($request, false),
            (int) $request->user()->id,
            $this->extractLineReceipts($request)
        );

        return $this->success(new ProjectExpenseEntryResource($entry));
    }

    public function destroyExpense(Request $request, Project $project, ProjectExpenseEntry $expense): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        abort_if((int) $expense->project_id !== (int) $project->id, 404);

        try {
            $this->tracking->deleteExpense($expense, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 403);
        }

        return $this->success(null, 'Expense archived');
    }

    public function verifyExpense(Request $request, Project $project, ProjectExpenseEntry $expense): JsonResponse
    {
        $this->authorizeApprove($request, $project);
        abort_if((int) $expense->project_id !== (int) $project->id, 404);

        $entry = $this->tracking->verifyExpense($expense, (int) $request->user()->id);

        return $this->success(new ProjectExpenseEntryResource($entry));
    }

    public function rejectExpense(Request $request, Project $project, ProjectExpenseEntry $expense): JsonResponse
    {
        $this->authorizeApprove($request, $project);
        abort_if((int) $expense->project_id !== (int) $project->id, 404);

        $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $entry = $this->tracking->rejectExpense($expense, (int) $request->user()->id, $request->string('reason')->toString());

        return $this->success(new ProjectExpenseEntryResource($entry));
    }

    public function storeReceived(Request $request, Project $project): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'medium' => ['required', 'in:cash,bkash,bank,cheque,old_balance,other'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'client_request_id' => ['nullable', 'uuid'],
        ]);

        $entry = $this->tracking->createReceived(
            $project,
            $data,
            (int) $request->user()->id,
            $request->file('receipt')
        );

        return $this->created(new ProjectReceivedEntryResource($entry));
    }

    public function updateReceived(Request $request, Project $project, ProjectReceivedEntry $received): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        abort_if((int) $received->project_id !== (int) $project->id, 404);

        $data = $request->validate([
            'entry_date' => ['sometimes', 'date'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'medium' => ['sometimes', 'in:cash,bkash,bank,cheque,old_balance,other'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string'],
        ]);

        $entry = $this->tracking->updateReceived($received, $data, (int) $request->user()->id);

        return $this->success(new ProjectReceivedEntryResource($entry));
    }

    public function destroyReceived(Request $request, Project $project, ProjectReceivedEntry $received): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        abort_if((int) $received->project_id !== (int) $project->id, 404);
        $this->tracking->deleteReceived($received);

        return $this->success(null, 'Received entry archived');
    }

    public function upsertProgress(Request $request, Project $project): JsonResponse
    {
        $this->authorizeCreate($request, $project);
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'remarks' => ['nullable', 'string'],
        ]);

        try {
            $entry = $this->tracking->upsertProgress($project, $data, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($entry);
    }

    public function storeNote(Request $request, Project $project): JsonResponse
    {
        if (! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
        if (! ProjectExpenseAuthorization::canCreate($request->user())
            && ! ProjectExpenseAuthorization::canApprove($request->user())) {
            abort(403);
        }

        $data = $request->validate(['note' => ['required', 'string']]);
        $note = $this->tracking->saveNote($project, $data, (int) $request->user()->id);

        return $this->created($note);
    }

    public function updateNote(Request $request, Project $project, ProjectExpenseNote $note): JsonResponse
    {
        abort_if((int) $note->project_id !== (int) $project->id, 404);
        if (! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
        if (! ProjectExpenseAuthorization::canManageAll($request->user())
            && (int) $note->created_by !== (int) $request->user()->id) {
            abort(403);
        }

        $data = $request->validate(['note' => ['required', 'string']]);
        $note = $this->tracking->saveNote($project, $data, (int) $request->user()->id, $note);

        return $this->success($note);
    }

    public function destroyNote(Request $request, Project $project, ProjectExpenseNote $note): JsonResponse
    {
        abort_if((int) $note->project_id !== (int) $project->id, 404);
        if (! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
        if (! ProjectExpenseAuthorization::canManageAll($request->user())
            && (int) $note->created_by !== (int) $request->user()->id) {
            abort(403);
        }
        $this->tracking->deleteNote($note);

        return $this->success(null, 'Note deleted');
    }

    public function exportCsv(Request $request, Project $project): StreamedResponse
    {
        $this->authorizeView($request, $project);
        $csv = $this->tracking->exportCsv($project, $request->only(['from', 'to']));

        return response()->streamDownload(
            fn () => print($csv),
            "project-{$project->id}-expenses.csv",
            ['Content-Type' => 'text/csv']
        );
    }

    public function generatePdf(Request $request, Project $project): JsonResponse
    {
        $this->authorizeView($request, $project);
        $report = $this->tracking->generateReport(
            $project,
            (int) $request->user()->id,
            $request->input('from'),
            $request->input('to')
        );
        $report->load('generator');

        return $this->created([
            'id' => $report->id,
            'report_no' => $report->report_no,
            'pdf_url' => url("/api/v1/projects/{$project->id}/expense-tracking/reports/{$report->id}/pdf"),
        ]);
    }

    public function downloadPdf(Request $request, Project $project, ProjectExpenseReport $report)
    {
        $this->authorizeView($request, $project);
        abort_if((int) $report->project_id !== (int) $project->id, 404);
        $report->load('generator');

        try {
            return $this->pdf->download($project, $report);
        } catch (Throwable $e) {
            Log::error('project_expense_pdf.download_failed', [
                'project_id' => $project->id,
                'report_id' => $report->id,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return $this->error(
                'Failed to generate project expense PDF. Please try again or contact support if the problem continues.',
                500
            );
        }
    }

    public function downloadAttachment(Request $request, Project $project, ProjectExpenseAttachment $attachment): StreamedResponse|JsonResponse
    {
        return $this->serveAttachment($request, $project, $attachment, true);
    }

    public function previewAttachment(Request $request, Project $project, ProjectExpenseAttachment $attachment): StreamedResponse|JsonResponse
    {
        return $this->serveAttachment($request, $project, $attachment, false);
    }

    protected function serveAttachment(
        Request $request,
        Project $project,
        ProjectExpenseAttachment $attachment,
        bool $download
    ): StreamedResponse|JsonResponse {
        $this->authorizeView($request, $project);
        $this->assertAttachmentBelongsToProject($project, $attachment);

        if (! Storage::disk(ProjectExpenseFileService::STORAGE_DISK)->exists($attachment->file_path)) {
            return $this->error('File not found', 404);
        }

        $disk = Storage::disk(ProjectExpenseFileService::STORAGE_DISK);

        if ($download) {
            return $disk->download($attachment->file_path, $this->safeDownloadName($attachment->original_file_name));
        }

        $inlineName = $this->safeDownloadName($attachment->original_file_name);

        return response()->stream(function () use ($disk, $attachment) {
            echo $disk->get($attachment->file_path);
        }, 200, [
            'Content-Type' => $attachment->mime_type ?? 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$inlineName.'"',
        ]);
    }

    protected function safeDownloadName(?string $name): string
    {
        $candidate = trim((string) $name);
        $candidate = str_replace(["\r", "\n", '"', ';'], '', $candidate);
        $candidate = basename($candidate);

        if ($candidate === '') {
            return 'attachment';
        }

        return Str::limit($candidate, 180, '');
    }

    protected function assertAttachmentBelongsToProject(Project $project, ProjectExpenseAttachment $attachment): void
    {
        if ((int) $attachment->project_id === (int) $project->id) {
            return;
        }

        $belongs = ProjectExpenseEntry::query()
            ->where('project_id', $project->id)
            ->where('id', $attachment->expense_entry_id)
            ->exists()
            || ProjectReceivedEntry::query()
                ->where('project_id', $project->id)
                ->where('id', $attachment->received_entry_id)
                ->exists();

        abort_unless($belongs, 404);
    }

    /** @return array<int, \Illuminate\Http\UploadedFile> */
    protected function extractLineReceipts(Request $request): array
    {
        $files = $request->file('line_receipts', []);
        if (! is_array($files)) {
            return [];
        }

        return array_filter($files, fn ($file) => $file instanceof \Illuminate\Http\UploadedFile);
    }

    protected function validateExpense(Request $request, bool $requireAll = true): array
    {
        return $request->validate([
            'entry_date' => [$requireAll ? 'required' : 'sometimes', 'date'],
            'expense_type' => [$requireAll ? 'required' : 'sometimes', 'in:material,transport,accessories,manpower,fooding,hotel,others'],
            'remarks' => ['nullable', 'string'],
            'status' => ['nullable', 'in:draft,submitted'],
            'lines' => [$requireAll ? 'required' : 'sometimes', 'array', 'min:1'],
            'lines.*.person_name' => ['nullable', 'string', 'max:255'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:500'],
            'lines.*.amount' => ['required_with:lines', 'numeric', 'min:0'],
            'line_receipts' => ['nullable', 'array'],
            'line_receipts.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'force' => ['nullable', 'boolean'],
            'client_request_id' => ['nullable', 'uuid'],
        ]);
    }

    protected function authorizeView(Request $request, ?Project $project = null): void
    {
        if (! ProjectExpenseAuthorization::canView($request->user())) {
            abort(403, 'You are not allowed to view project expenses.');
        }

        if ($project && ! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
    }

    protected function authorizeCreate(Request $request, ?Project $project = null): void
    {
        if (! ProjectExpenseAuthorization::canCreate($request->user())) {
            abort(403, 'You are not allowed to manage project expenses.');
        }

        if ($project && ! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
    }

    protected function authorizeApprove(Request $request, ?Project $project = null): void
    {
        if (! ProjectExpenseAuthorization::canApprove($request->user())) {
            abort(403, 'You are not allowed to verify project expenses.');
        }

        if ($project && ! ProjectExpenseAuthorization::canAccessProject($request->user(), $project)) {
            abort(403, 'You are not allowed to access this expense project.');
        }
    }
}
