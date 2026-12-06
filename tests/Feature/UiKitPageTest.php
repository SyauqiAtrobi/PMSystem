<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\ScenarioTestCase;

class UiKitPageTest extends ScenarioTestCase
{
    /**
     * Memuat ulang berkas route seolah aplikasi berjalan di environment local.
     */
    private function registerLocalRoutes(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        Route::middleware('web')->group(base_path('routes/web.php'));
        Route::getRoutes()->refreshNameLookups();
        $this->app->detectEnvironment(fn (): string => 'testing');
    }

    public function test_ui_kit_is_not_registered_outside_local(): void
    {
        $this->assertFalse(Route::has('ui-kit'));
        $this->assertFalse(Route::has('ui-kit.data'));
        $this->get('/ui-kit')->assertNotFound();
        $this->getJson('/ui-kit/data')->assertNotFound();
    }

    public function test_page_shows_every_shared_component(): void
    {
        $this->registerLocalRoutes();
        $response = $this->get('/ui-kit')->assertOk()->assertDontSee('onclick=', false)->assertDontSee('style="', false);
        $markers = [
            'attachment-list' => 'contoh-dokumen', 'confirm' => 'id="confirm-dialog"', 'data-table' => 'data-datatable',
            'file-dropzone' => 'data-dropzone', 'filter-chips' => 'class="filter-chip', 'form-field' => 'id="kit-text"', 'modal' => 'id="kit-modal-lg"',
            'money-input' => 'data-money-input', 'password-input' => 'data-password-toggle', 'phone-input' => 'data-phone-input',
            'searchable-select' => 'data-searchable-source', 'segmented' => 'data-segmented', 'stat-card' => 'class="stat-card',
            'status-badge' => 'badge-neutral', 'tabs' => 'data-tabs', 'toast' => 'id="toast-region"',
        ];

        foreach ($markers as $marker) {
            $response->assertSee($marker, false);
        }

        // Komponen baru harus ikut ditampilkan. Modal modul ditinjau di halamannya masing-masing.
        $components = collect(File::files(resource_path('views/components')))
            ->map(fn ($file) => $file->getBasename('.blade.php'))
            ->diff(['loss-modal', 'receipt-modal', 'return-modals', 'stock-modals']);
        $this->assertSame(array_keys($markers), $components->sort()->values()->all());
    }

    public function test_guest_is_redirected_and_table_states_are_available(): void
    {
        $this->registerLocalRoutes();
        $data = fn (array $query) => $this->getJson('/ui-kit/data?'.http_build_query($query));

        foreach (['0' => 1, '1' => 1, '25' => 1, '26' => 2, '250' => 10] as $total => $pages) {
            $data(['status' => $total])->assertOk()->assertJsonPath('data.meta.total', (int) $total)->assertJsonPath('data.meta.last_page', $pages);
        }

        $data(['sort' => '-number'])->assertJsonPath('data.items.0.number', 250);
        $data(['page' => 2])->assertJsonPath('data.items.0.number', 26);
        $data(['search' => 'contoh 25'])->assertJsonPath('data.meta.total', 2);
        $data(['status' => 'gagal'])->assertStatus(500);
        $data(['per_page' => 10])->assertStatus(422);

        auth()->logout();
        $this->get('/ui-kit')->assertRedirect(route('login'));
    }
}
