<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** The request, or a waitForCompletion call, ran out of time. */
class ApiTimeoutException extends CompanyEnrichException
{
}
