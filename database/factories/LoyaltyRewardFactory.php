<?php

namespace Database\Factories;

use App\Enums\RewardKind;
use App\Models\LoyaltyReward;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LoyaltyReward> */
class LoyaltyRewardFactory extends Factory
{
    public function definition(): array
    {
        return ['name_ar' => 'بطاقة وقود', 'name_en' => 'Fuel card', 'kind' => RewardKind::Fuel, 'points' => 100, 'cost_usd' => '25'];
    }
}
