<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function submitCheckout(array $input): TestResponse
    {
        $quote = $this->get('/checkout')->assertOk()->inertiaProps('quote');

        return $this->post('/checkout', [...$input, 'quote' => $quote]);
    }
}
