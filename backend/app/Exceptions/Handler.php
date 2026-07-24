<?php

namespace App\Exceptions;

use App\Modules\Inventory\Exceptions\DeletedProductSkuConflictException;
use App\Modules\Inventory\Models\Product;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function renderApi(Request $request, Throwable $e): ?JsonResponse
    {
        if ($e instanceof ValidationException) {
            return response()->json([
                'success' => false,
                'message' => 'The request could not be processed because some information is invalid.',
                'errors' => $e->errors(),
            ], 422);
        }

        if ($e instanceof \InvalidArgumentException) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'The request could not be processed.',
                'errors' => (object) [],
            ], 422);
        }

        if ($e instanceof DeletedProductSkuConflictException) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'code' => 'DELETED_PRODUCT_EXISTS',
                'deleted_product' => $e->payload(),
                'actions' => ['restore', 'change_sku'],
                'errors' => [
                    'sku' => [$e->getMessage()],
                ],
            ], 409);
        }

        if ($e instanceof UniqueConstraintViolationException) {
            $skuConflict = $this->productSkuUniqueConflictResponse($e);
            if ($skuConflict !== null) {
                return $skuConflict;
            }
        }

        if ($e instanceof AuthenticationException) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated',
            ], 401);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return response()->json([
                'success' => false,
                'message' => 'Resource not found',
            ], 404);
        }

        if ($e instanceof HttpException) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() ?: 'HTTP Error',
            ], $e->getStatusCode());
        }

        $status = method_exists($e, 'getStatusCode') ? $e->getStatusCode() : 500;
        $message = config('app.debug') ? $e->getMessage() : 'Internal server error';

        return response()->json([
            'success' => false,
            'message' => $message,
            'errors' => config('app.debug') ? [
                'exception' => get_class($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ] : [],
        ], $status >= 100 && $status < 600 ? $status : 500);
    }

    /**
     * Map products SKU unique violations to structured API errors instead of a generic 500.
     */
    protected function productSkuUniqueConflictResponse(UniqueConstraintViolationException $e): ?JsonResponse
    {
        $message = $e->getMessage();
        $isProductSku = str_contains($message, 'products_organization_id_sku')
            || str_contains($message, 'products_organization_id_sku_unique')
            || str_contains($message, 'products_organization_id_sku_active_unique');

        if (! $isProductSku) {
            return null;
        }

        $organizationId = null;
        $sku = null;
        if (preg_match('/Key \(organization_id, sku\)=\((\d+),\s*([^)]+)\)/i', $message, $matches)) {
            $organizationId = (int) $matches[1];
            $sku = trim($matches[2], " '\"");
        }

        if ($organizationId && $sku !== null && $sku !== '') {
            $deleted = Product::onlyTrashed()
                ->where('organization_id', $organizationId)
                ->where('sku', $sku)
                ->first();

            if ($deleted) {
                $conflict = new DeletedProductSkuConflictException($deleted);

                return response()->json([
                    'success' => false,
                    'message' => $conflict->getMessage(),
                    'code' => 'DELETED_PRODUCT_EXISTS',
                    'deleted_product' => $conflict->payload(),
                    'actions' => ['restore', 'change_sku'],
                    'errors' => [
                        'sku' => [$conflict->getMessage()],
                    ],
                ], 409);
            }

            return response()->json([
                'success' => false,
                'message' => 'The product could not be created because some information is invalid.',
                'errors' => [
                    'sku' => ["An active product already uses SKU {$sku}."],
                ],
            ], 422);
        }

        return response()->json([
            'success' => false,
            'message' => 'The product could not be created because some information is invalid.',
            'errors' => [
                'sku' => ['An active product already uses this SKU.'],
            ],
        ], 422);
    }
}
