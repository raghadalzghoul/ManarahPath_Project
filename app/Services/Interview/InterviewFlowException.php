<?php

namespace App\Services\Interview;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A rule of the interview was broken: starting twice, answering twice,
 * answering an old question, answering after the interview ended...
 */
class InterviewFlowException extends RuntimeException
{
    /** Laravel calls this automatically and sends it as the response. */
    public function render(): JsonResponse
    {
        // 409 Conflict = "your request conflicts with the current state"
        return response()->json(['message' => $this->getMessage()], 409);
    }
}