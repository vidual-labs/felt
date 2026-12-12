<?php

declare(strict_types=1);

namespace App\Projects;

use RuntimeException;

final class ProjectActionNotAllowed extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
