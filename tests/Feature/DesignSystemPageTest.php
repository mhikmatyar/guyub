<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DesignSystemPageTest extends TestCase
{
    public function test_component_page_is_available_outside_production(): void
    {
        $this->withoutVite();

        $this->get('/_ui')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dev/Components'));
    }
}
