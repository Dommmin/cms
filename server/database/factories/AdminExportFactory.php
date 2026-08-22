<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AdminExportStatusEnum;
use App\Enums\AdminExportTypeEnum;
use App\Models\AdminExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminExport>
 */
class AdminExportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => fake()->randomElement(AdminExportTypeEnum::cases()),
            'filters' => [],
            'status' => AdminExportStatusEnum::Pending,
            'file_name' => fake()->slug().'.xlsx',
        ];
    }
}
