<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DraftClarityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        \App\Support\Company::refresh();
        parent::tearDown();
    }

    public function test_discount_is_next_to_live_totals_and_missing_warranty_cannot_be_submitted(): void
    {
        $this->seed();
        $this->actingAs(User::firstOrFail());
        $this->get('/invoices?new=1')->assertOk()
            ->assertSeeInOrder(['Bill summary', 'TP discount, all lines (%)', 'data-bill-result'])
            ->assertSee('disabled aria-describedby="warranty-help"', false)
            ->assertSee('Set up invoice warranty')
            ->assertDontSee('name="warranty"', false);
        $this->put('/company', ['name' => 'Demo', 'warranty_text' => 'Example terms'])->assertSessionHasNoErrors();
        $this->get('/invoices?new=1')->assertOk()->assertSee('name="warranty"', false)
            ->assertSee('Example terms')->assertDontSee('Set up invoice warranty');
    }
}
