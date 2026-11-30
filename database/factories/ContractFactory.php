<?php

namespace Database\Factories;

use App\Enums\ContractBilling;
use App\Models\Business;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Contract> */
class ContractFactory extends Factory
{
    public function definition(): array
    {
        $start = CarbonImmutable::parse(fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'));

        return [
            'business_id' => Business::factory(),
            'title' => fake()->randomElement(['Shop lease', 'Internet service', 'Cleaning services', 'Equipment maintenance']),
            'counterparty' => fake()->company(),
            'reference' => strtoupper(fake()->bothify('CT-####')),
            'start_date' => $start,
            'end_date' => $start->addYear()->subDay(),
            'auto_renews' => false,
            'renewal_months' => null,
            'notice_days' => null,
            'value_cents' => fake()->numberBetween(5_000, 200_000) * 100,
            'currency' => 'KES',
            'billing_period' => ContractBilling::Monthly,
        ];
    }

    public function renewing(int $noticeDays = 30, int $months = 12): static
    {
        return $this->state(['auto_renews' => true, 'renewal_months' => $months, 'notice_days' => $noticeDays]);
    }

    public function cancelled(): static
    {
        return $this->state(['cancelled_at' => now()]);
    }
}
