<?php

namespace App\Modules\Accounting\Requests;

use App\Http\Requests\BaseFormRequest;
use App\Modules\Accounting\Models\ChartOfAccount;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\Invoice;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCustomerReceiptRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $orgId = (int) $this->user()?->organization_id;

        return [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where('organization_id', $orgId),
            ],
            'project_id' => [
                'nullable',
                'integer',
                Rule::exists('projects', 'id')->where('organization_id', $orgId),
            ],
            'receipt_type' => ['required', 'in:invoice_payment,customer_advance'],
            'invoice_id' => [
                'nullable',
                'integer',
                'required_if:receipt_type,invoice_payment',
                Rule::exists('invoices', 'id')->where('organization_id', $orgId),
            ],
            'deposit_account_id' => [
                'nullable',
                'integer',
                Rule::exists('chart_of_accounts', 'id')->where(function ($q) use ($orgId) {
                    $q->where('organization_id', $orgId)
                        ->where('is_group', false)
                        ->whereIn('account_type', ['bank', 'cash']);
                }),
            ],
            // Optional banking-module link (bank_accounts.id) — never a CoA id.
            'bank_account_id' => [
                'nullable',
                'integer',
                Rule::exists('bank_accounts', 'id')->where('organization_id', $orgId),
            ],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3', 'in:BDT'],
            'payment_method' => [
                'required',
                'string',
                'max:30',
                'in:cash,bank_transfer,cheque,bkash,nagad,card,other,mfs',
            ],
            'payment_date' => ['required', 'date'],
            'reference_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'client_request_id' => ['nullable', 'string', 'max:120'],
            'attachment' => ['nullable', 'file', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $orgId = (int) $this->user()?->organization_id;
            $customer = Customer::query()->find((int) $this->input('customer_id'));
            if (! $customer || (int) $customer->organization_id !== $orgId) {
                $validator->errors()->add('customer_id', 'Customer not found for this organization.');

                return;
            }

            if ($this->filled('project_id')) {
                $project = Project::query()->find((int) $this->input('project_id'));
                if (! $project || (int) $project->organization_id !== $orgId) {
                    $validator->errors()->add('project_id', 'Project not found for this organization.');
                } elseif ((int) $project->customer_id !== (int) $customer->id) {
                    $validator->errors()->add('project_id', 'Project does not belong to the selected customer.');
                }
            }

            if ($this->input('receipt_type') === 'invoice_payment') {
                $invoice = Invoice::query()->find((int) $this->input('invoice_id'));
                if (! $invoice || (int) $invoice->organization_id !== $orgId) {
                    $validator->errors()->add('invoice_id', 'Invoice not found for this organization.');
                } elseif ((int) $invoice->customer_id !== (int) $customer->id) {
                    $validator->errors()->add('invoice_id', 'Invoice does not belong to the selected customer.');
                } elseif ($invoice->status === 'draft' || empty($invoice->journal_entry_id)) {
                    $validator->errors()->add(
                        'invoice_id',
                        'Cannot record a bank receipt against a Draft/unposted invoice. Use Customer Advance, then allocate after posting.'
                    );
                }
            }

            if ($this->filled('deposit_account_id')) {
                $account = ChartOfAccount::query()
                    ->where('organization_id', $orgId)
                    ->whereKey((int) $this->input('deposit_account_id'))
                    ->where('is_group', false)
                    ->whereIn('account_type', ['bank', 'cash'])
                    ->first();
                if (! $account) {
                    $validator->errors()->add(
                        'deposit_account_id',
                        'Deposit account must be an eligible Bank or Cash chart-of-accounts ledger account.'
                    );
                }
            }
        });
    }
}
