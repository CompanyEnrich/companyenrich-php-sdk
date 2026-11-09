<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** 403: the API key may not perform this request. */
class PermissionDeniedException extends ApiException
{
}
