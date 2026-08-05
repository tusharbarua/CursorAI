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
     */
    public static function validation(string $message, array $errors, ?array $meta = null): self
    {
        return new self($message, $errors, $meta, 422);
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
