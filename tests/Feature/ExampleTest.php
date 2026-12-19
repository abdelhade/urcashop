<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_central_landing_page_returns_a_successful_response(): void
    {
        $response = $this->get('http://localhost/');

        $response->assertStatus(200);
    }
}
