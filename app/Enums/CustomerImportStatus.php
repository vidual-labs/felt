<?php

declare(strict_types=1);

namespace App\Enums;

enum CustomerImportStatus: string
{
    case AwaitingMapping = 'awaiting_mapping';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingMapping => 'Check the columns',
            self::Processing => 'Aggregating',
            self::Ready => 'Ready',
            self::Failed => 'Failed',
        };
    }
}
