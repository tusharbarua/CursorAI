<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class QuotationTermsResource extends BaseApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->category,
            'is_default' => $this->is_default,
            'intro' => $this->intro,
            'is_active' => $this->is_active,
            'include_in_pdf' => $this->include_in_pdf ?? true,
            'clauses' => $this->whenLoaded('clauses', fn () => $this->clauses->map(fn ($c) => [
                'id' => $c->id,
                'title' => $c->title,
                'content' => $c->content,
                'sort_order' => $c->sort_order,
                'is_enabled' => $c->is_enabled,
            ])),
            'clauses_count' => $this->when(isset($this->clauses_count), $this->clauses_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
