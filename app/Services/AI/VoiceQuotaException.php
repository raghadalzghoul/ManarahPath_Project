<?php

namespace App\Services\AI;

/**
 * ElevenLabs refused because of the account or the key, not because of this request:
 * no credits left (on the account OR on the key's own credit limit), an invalid key, or no payment.
 * Retrying won't help until someone fixes it in ElevenLabs.
 */
class VoiceQuotaException extends AiException
{
}
