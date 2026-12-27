<?php

namespace App\Services\Billing;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** A free-plan limit was reached. Answers 402 with what was used, so the page can offer the upgrade. */
class LimitReachedException extends RuntimeException
{
    public function __construct(public string $feature, public int $limit, public int $used, string $message)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => 'limit_reached',
            'feature' => $this->feature,
            'limit' => $this->limit,
            'used' => $this->used,
        ], 402);
    }
}
