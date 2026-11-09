<?php

declare(strict_types=1);

namespace CompanyEnrich\Exception;

/** 402: the account is out of credits or its plan does not include this request. */
class PaymentRequiredException extends ApiException
{
}
