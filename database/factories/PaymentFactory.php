<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'user_id' => User::factory(),
            'amount' => fake()->randomFloat(2, 50000, 500000),
            'paid_at' => now()->toDateString(),
            'method' => fake()->randomElement(['Transfer Bank', 'Cash', 'QRIS']),
            'reference' => fake()->optional()->numerify('REF-####'),
            'note' => fake()->optional()->sentence(),
        ];
    }
}
