<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PdaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }

    public function with(Request $request): array
    {
        return ['status' => 'success'];
    }
}
