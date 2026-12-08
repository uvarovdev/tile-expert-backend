<?php
declare(strict_types=1);
namespace App;

/** An error safe to expose to API clients. */
final class ApiException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
