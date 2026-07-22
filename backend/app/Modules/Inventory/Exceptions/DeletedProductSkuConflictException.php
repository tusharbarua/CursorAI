<?php

namespace App\Modules\Inventory\Exceptions;

use App\Modules\Inventory\Models\Product;
use Exception;

class DeletedProductSkuConflictException extends Exception
{
    public function __construct(
        public readonly Product $deletedProduct
    ) {
        $sku = $deletedProduct->sku;

        parent::__construct(
            "A deleted product with SKU {$sku} already exists. Restore the deleted product or use a different SKU."
        );
    }

    /** @return array{id:int,name:string,sku:string,brand:?string,model:?string,deleted_at:?string} */
    public function payload(): array
    {
        return [
            'id' => (int) $this->deletedProduct->id,
            'name' => (string) $this->deletedProduct->name,
            'sku' => (string) $this->deletedProduct->sku,
            'brand' => $this->deletedProduct->brand,
            'model' => $this->deletedProduct->model,
            'deleted_at' => $this->deletedProduct->deleted_at?->toIso8601String(),
        ];
    }
}
