<?php

namespace Database\Factories;

use App\Services\FileUploadService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $channelName = fake()->unique()->company();

        $fileUpload = new FileUploadService('public_path');

        return [
            'channel_name' => $channelName,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => bcrypt('12345678'),
            'role' => fake()->randomElement(['USER', 'ADMIN']),
            'contact' => fake()->phoneNumber(),
            'bio' => fake()->sentence(),

            'locations' => json_encode([
                [
                    'type' => 'head-office',
                    'location' => 'Dhaka, Bangladesh',
                    'lat' => '23.8103',
                    'long' => '90.4125',
                ],
                [
                    'type' => 'branch',
                    'location' => 'Chittagong, Bangladesh',
                    'lat' => '22.3569',
                    'long' => '91.7832',
                ],
            ]),

            'services' => json_encode([
                'service1',
                'service2',
                'service3',
                'service4',
                'service5',
            ]),

            'avatar' => $fileUpload
                ->setPath('uploads/user/')
                ->generateUserAvatar($channelName),

            'cover_image' => 'default_cover_image.jpg',

            'registration_type' => 'normal',
            'is_pay' => fake()->randomElement([0, 1]),
            'pause_watch_history' => 0,
            'status' => 'active',

            'remember_token' => Str::random(10),

            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn(array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
