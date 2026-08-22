<?php

declare(strict_types=1);

namespace App\Enums;

enum AdminExportTypeEnum: string
{
    case Products = 'products';
    case Orders = 'orders';
    case Customers = 'customers';
    case CustomReport = 'custom_report';
}
