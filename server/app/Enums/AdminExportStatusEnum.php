<?php

declare(strict_types=1);

namespace App\Enums;

enum AdminExportStatusEnum: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'W kolejce',
            self::Processing => 'Przetwarzanie',
            self::Ready => 'Gotowy',
            self::Failed => 'Błąd',
        };
    }
}
