<?php

namespace Tests\Feature\Controllers\User;

use Tests\TestCase;

class DestroyControllerTest extends TestCase
{
    public function test_destroy()
    {
        $response = $this->delete(route('user.destroy'));

        $response->assertStatus(302);
        $response->assertRedirect('/');

        $this->assertModelMissing($this->user);
        $this->assertGuest();
    }
}
