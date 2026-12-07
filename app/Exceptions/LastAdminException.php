<?php

namespace App\Exceptions;

use DomainException;

class LastAdminException extends DomainException
{
    public function __construct()
    {
        parent::__construct('An ensemble must always have at least one active admin.');
    }
}
