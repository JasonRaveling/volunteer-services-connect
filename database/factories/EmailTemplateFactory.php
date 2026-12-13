<?php

namespace Database\Factories;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailTemplate>
 */
class EmailTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'boe',
            'subject' => fake()->sentence(),
            'body_html' => '<p>'.fake()->paragraph().'</p>{{ volunteer_list }}',
        ];
    }
}
