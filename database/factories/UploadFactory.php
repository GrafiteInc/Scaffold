<?php

namespace Database\Factories;

use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    protected $model = Upload::class;

    public function definition(): array
    {
        return [
            'uuid' => $this->faker->uuid(),
            'user_id' => User::factory(),
            'disk' => 'local',
            'path' => 'uploads/'.$this->faker->uuid().'.jpg',
            'name' => $this->faker->word().'.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1024,
        ];
    }
}
