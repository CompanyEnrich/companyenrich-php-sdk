<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** 422: the request failed validation. See $errors. */
class ValidationException extends ApiException
{
}
