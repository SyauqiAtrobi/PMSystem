<?php

namespace Tests\Feature;

use App\Models\Order;
use Tests\ScenarioTestCase;

class SharedComponentTest extends ScenarioTestCase
{
    public function test_phone_is_stored_as_e164_for_local_and_foreign_numbers(): void
    {
        $cases = [
            '0812 3456 7890' => '+6281234567890',
            '+6281234567890' => '+6281234567890',
            '+60123456789' => '+60123456789',
            '+65 8123 4567' => '+6581234567',
        ];

        foreach ($cases as $input => $stored) {
            $this->send('POST', route('orders.store'), $this->orderPayload(['phone' => $input]))->assertCreated();
            $this->assertSame($stored, Order::query()->latest('id')->first()->phone);
        }
    }

    public function test_phone_rejects_foreign_numbers_that_are_too_short_or_not_numeric(): void
    {
        foreach (['+12', '+60abc', '+0123456789', '12345'] as $input) {
            $this->send('POST', route('orders.store'), $this->orderPayload(['phone' => $input]))
                ->assertStatus(422)->assertJsonValidationErrors('phone');
        }
    }

    public function test_order_form_selects_the_stored_country_code(): void
    {
        $order = $this->makeOrder();
        $this->assertSame('+6281234567890', $order->phone);

        $this->get(route('orders.create', $this->project))->assertOk()
            ->assertSee('data-phone-input', false)->assertSee('aria-label="Kode negara"', false)
            ->assertSee('<option value="62" data-iso="id" data-short="+62" selected>', false);
    }

    public function test_dropzone_offers_camera_and_progress_only_where_it_makes_sense(): void
    {
        $this->get(route('orders.show', $this->makeOrder()))->assertOk()
            ->assertSee('data-dropzone-progress', false);

        $images = view('components.file-dropzone', ['accept' => 'image/png,application/pdf'])->render();
        $pdfOnly = view('components.file-dropzone', ['accept' => 'application/pdf'])->render();

        $this->assertStringContainsString('capture="environment"', $images);
        $this->assertStringNotContainsString('capture="environment"', $pdfOnly);
        $this->assertStringContainsString('data-dropzone-remove', file_get_contents(resource_path('js/app.js')));
    }
}
