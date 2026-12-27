<?php

namespace App\Services\Github;

use RuntimeException;

/** A GitHub problem with a message the candidate can read (no user, rate limit...). */
class GithubException extends RuntimeException
{
}
