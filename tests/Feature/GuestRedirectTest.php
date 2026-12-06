<?php

namespace Tests\Feature;

use Tests\TestCase;

class GuestRedirectTest extends TestCase
{
    public function test_guest_opening_root_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }
}
