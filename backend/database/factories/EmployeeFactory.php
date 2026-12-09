<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nip' => strtoupper(fake()->unique()->bothify('A####')),
            'name' => fake()->name(),
            'gender' => fake()->randomElement(['L', 'P']),
            'phone' => fake()->phoneNumber(),
            'department_id' => Department::factory(),
            'position_id' => Position::factory(),
            'area_id' => Area::factory(),
            'employment_status' => 'kontrak',
            'join_date' => now()->subYear(),
            'contract_start' => now()->subYear(),
            'contract_end' => now()->addYear(),
            'is_active' => true,
        ];
    }
}
