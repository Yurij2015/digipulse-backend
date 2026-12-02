<?php

namespace App\Http\Requests\Api\Sites;

use App\Models\Site;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'BulkUpdateSiteIntervalRequest',
    description: 'Either pass `site_ids`, or `all: true` with the same filters as the sites list (optionally excluding some ids).',
    required: ['update_interval'],
    properties: [
        new OA\Property(property: 'update_interval', description: 'Interval in seconds', type: 'integer', example: 900),
        new OA\Property(property: 'site_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [1, 2, 3]),
        new OA\Property(property: 'all', description: 'Apply to every site matching the filters below', type: 'boolean', example: true),
        new OA\Property(property: 'project_id', type: 'integer', nullable: true, example: 4),
        new OA\Property(property: 'status', type: 'string', enum: Site::LIST_STATUSES, nullable: true),
        new OA\Property(property: 'search', type: 'string', nullable: true, example: 'shop'),
        new OA\Property(property: 'exclude_ids', type: 'array', items: new OA\Items(type: 'integer'), example: [7]),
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
            'update_interval' => ['required', 'integer', 'min:60', 'max:86400'],

            'all' => ['sometimes', 'boolean'],
            'site_ids' => ['required_unless:all,true', 'prohibited_if:all,true', 'array', 'min:1', 'max:'.self::MAX_SITES],
            'site_ids.*' => ['integer', 'distinct'],

            'project_id' => [
                'nullable',
                'integer',
                Rule::exists('projects', 'id')->where('user_id', $this->user()?->id),
            ],
            'status' => ['nullable', Rule::in(Site::LIST_STATUSES)],
            'search' => ['nullable', 'string', 'max:255'],
            'exclude_ids' => ['sometimes', 'array'],
            'exclude_ids.*' => ['integer'],
        ];
    }

    public function appliesToAllMatching(): bool
    {
        return $this->boolean('all');
    }
}
