<?php

namespace App\Modules\HR\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Controlled onboarding failures with field-level guidance (never stack traces).
 */
class EmployeeOnboardingException extends Exception
{
    /**
     * @param  array<string, list<string>|string>  $errors
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        string $message,
        protected array $errors = [],
        protected ?array $meta = null,
        int $code = 422
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @param  array<string, list<string>|string>  $errors
     * @param  array<string, mixed>|null  $meta
     */
    public static function validation(string $message, array $errors, ?array $meta = null): self
    {
        return new self($message, $errors, $meta, 422);
    }

    /**
     * @return array<string, list<string>|string>
     */
    public function fieldErrors(): array
    {
        return $this->errors;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function meta(): ?array
    {
        return $this->meta;
    }

    public function withCorrelationId(string $correlationId): self
    {
        $meta = $this->meta ?? [];
        $meta['correlation_id'] = $correlationId;
        $meta['rolled_back'] = $meta['rolled_back'] ?? true;

        $message = $this->getMessage();
        if (! str_contains($message, $correlationId) && ! str_contains(strtolower($message), 'reference:')) {
            $message = rtrim($message, '.').". Reference: {$correlationId}";
        }

        $errors = $this->errors;
        if ($errors === []) {
            $errors = ['employee' => ["Employee creation failed. No new User or Employee record was created. Reference: {$correlationId}"]];
        }

        return new self($message, $errors, $meta, $this->getCode() ?: 422);
    }

    public function toValidationException(): ValidationException
    {
        $normalized = [];
        foreach ($this->errors as $field => $messages) {
            $normalized[$field] = is_array($messages) ? $messages : [$messages];
        }

        $exception = ValidationException::withMessages($normalized !== [] ? $normalized : [
            'employee' => [$this->getMessage()],
        ]);

        if ($this->meta !== null) {
            $exception->response = response()->json([
                'success' => false,
                'message' => $this->getMessage(),
                'errors' => (object) $normalized,
                'meta' => (object) $this->meta,
            ], 422);
        }

        return $exception;
    }

    public function render(): JsonResponse
    {
        $normalized = [];
        foreach ($this->errors as $field => $messages) {
            $normalized[$field] = is_array($messages) ? $messages : [$messages];
        }

        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'errors' => (object) $normalized,
            'meta' => (object) ($this->meta ?? []),
        ], $this->getCode() >= 400 ? $this->getCode() : 422);
    }
}
