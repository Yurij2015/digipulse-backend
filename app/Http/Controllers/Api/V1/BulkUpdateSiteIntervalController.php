<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Monitoring\Contracts\CachePortInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Sites\BulkUpdateSiteIntervalRequest;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class BulkUpdateSiteIntervalController extends Controller
{
    public function __construct(private readonly CachePortInterface $cachePort) {}

    #[OA\Patch(
        path: '/api/v1/sites/bulk-interval',
        summary: 'Change the check interval of several sites at once',
        security: [['frontendKey' => []], ['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/BulkUpdateSiteIntervalRequest')
        ),
        tags: ['Sites'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Number of the user\'s sites that were updated',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'updated', type: 'integer', example: 3),
                    new OA\Property(property: 'update_interval', type: 'integer', example: 900),
                ])
            ),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    /**
     * Only sites owned by the current user are touched; foreign ids are ignored.
     */
    public function __invoke(BulkUpdateSiteIntervalRequest $request): JsonResponse
    {
        $userId = $request->user()->id;
        $interval = $request->integer('update_interval');

        $updated = Site::query()
            ->where('user_id', $userId)
            ->whereIn('id', $request->validated('site_ids'))
            ->update(['update_interval' => $interval]);

        if ($updated > 0) {
            $this->cachePort->clearUserSitesCache($userId);
        }

        return response()->json([
            'updated' => $updated,
            'update_interval' => $interval,
        ]);
    }
}
