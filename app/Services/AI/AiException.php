<?php

namespace App\Services\AI;

use RuntimeException;

/**
 * Any problem talking to the AI (no key, timeout, error, bad JSON...).
 * Code that calls the AI catches this and uses a fallback, so the interview never gets stuck.
 */
class AiException extends RuntimeException
{
}