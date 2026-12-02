<?php

namespace App\Http\Requests\Api\Sites;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BulkUpdateSiteIntervalRequest',
    required: ['site_ids', 'update_interval'],
    properties: [
        new OA\Property(property: 'site_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [1, 2, 3]),
        new OA\Property(property: 'update_interval', description: 'Interval in seconds', type: 'integer', example: 900),
    ]
)]
class BulkUpdateSiteIntervalRequest extends FormRequest
{
    public const MAX_SITES = 1000;

    public function authorize(): bool
    {
        return $this->user()?->hasVerifiedEmail() ?? false;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'site_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_SITES],
            'site_ids.*' => ['integer', 'distinct'],
            'update_interval' => ['required', 'integer', 'min:60', 'max:86400'],
        ];
    }
}
