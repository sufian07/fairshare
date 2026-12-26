<?php

namespace App\Assignment;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class KeyUsedForSomethingElse extends UnprocessableEntityHttpException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used for a different request.');
    }
}
