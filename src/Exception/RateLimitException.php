<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** 429: a rate limit was exceeded and automatic retries did not resolve it. */
class RateLimitException extends ApiException
{
}
