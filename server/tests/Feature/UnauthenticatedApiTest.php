<?php

namespace Tests\Feature;

use Tests\TestCase;

class UnauthenticatedApiTest extends TestCase
{
    public function test_api_guest_without_json_accept_receives_401_json(): void
    {
        $this->get('/api/production/state')->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }
}
