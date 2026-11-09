<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** The request never produced a complete response, for example because of a DNS or socket failure. */
class ApiConnectionException extends CompanyEnrichException
{
}
