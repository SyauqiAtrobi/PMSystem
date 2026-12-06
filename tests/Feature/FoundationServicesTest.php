<?php

namespace Tests\Feature;

use App\Enums\AttachmentCategory;
use App\Enums\RoleName;
use App\Models\Attachment;
use App\Models\User;
use App\Services\AttachmentService;
use App\Services\DocumentNumberService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\ScenarioTestCase;

class FoundationServicesTest extends ScenarioTestCase
{
    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bukti.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        ));
    }

    public function test_every_error_status_is_json_with_a_message_and_without_internals(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->post('/_uji/token', fn () => throw new TokenMismatchException);
        Route::middleware('web')->get('/_uji/gagal', fn () => throw new RuntimeException('rahasia internal'));

        $this->assertJsonError($this->getJson(route('projects.edit', 999999)), 404, 'Data tidak ditemukan.');
        $this->assertJsonError($this->withSubmissionToken()->postJson('/_uji/token'), 419, 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
        $this->assertJsonError($this->getJson('/_uji/gagal'), 500, 'Terjadi kesalahan pada server. Silakan coba lagi.');

        $this->send('POST', route('projects.store'), [])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['name']]);

        $this->actingAs($this->userWithRole(RoleName::Staff));
        $this->assertJsonError($this->getJson(route('users.data')), 403, 'Anda tidak memiliki izin untuk tindakan ini.');

        auth()->logout();
        $this->assertJsonError($this->getJson(route('projects.data')), 401, 'Sesi Anda berakhir. Silakan masuk kembali.');
    }

    public function test_second_submission_with_same_token_is_409_and_creates_one_record(): void
    {
        $token = (string) fake()->uuid();
        $payload = ['name' => 'Proyek Token', 'pic_id' => $this->owner->id, 'start_date' => $this->today(), 'status' => 'berjalan'];

        $this->withSubmissionToken($token)->postJson(route('projects.store'), $payload)->assertCreated();
        $this->withSubmissionToken($token)->postJson(route('projects.store'), $payload)->assertStatus(409);

        $this->assertSame(1, DB::table('projects')->where('name', 'Proyek Token')->count());
    }

    public function test_attachment_file_is_removed_when_its_record_cannot_be_created(): void
    {
        Storage::fake('local');
        Attachment::creating(fn () => throw new RuntimeException('gagal simpan'));

        try {
            app(AttachmentService::class)->store($this->project, $this->png(), AttachmentCategory::Nota, $this->owner);
            $this->fail('Pengecualian seharusnya diteruskan.');
        } catch (RuntimeException) {
            $this->assertSame([], Storage::disk('local')->allFiles());
        }
    }

    public function test_attachment_file_is_removed_when_the_surrounding_transaction_rolls_back(): void
    {
        Storage::fake('local');

        try {
            DB::transaction(function (): void {
                app(AttachmentService::class)->store($this->project, $this->png(), AttachmentCategory::Nota, $this->owner);
                $this->assertCount(1, Storage::disk('local')->allFiles());

                throw new RuntimeException('transaksi dibatalkan');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_attachment_is_private_nosniff_and_not_served_from_a_public_url(): void
    {
        Storage::fake('local');
        $id = $this->send('POST', route('orders.attachments.store', $this->makeOrder()), ['file' => $this->png()])->json('data.id');
        $path = Attachment::query()->findOrFail($id)->disk_path;

        $this->get(route('attachments.show', $id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('attachments.download', $id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertMatchesRegularExpression('#^attachments/\d{4}/\d{2}/[0-9a-f-]{36}\.png$#', $path);
        $this->assertFalse(file_exists(public_path($path)));
        $this->assertNotSame(200, $this->get('/storage/'.$path)->getStatusCode());
        $this->assertNotSame(200, $this->get('/'.$path)->getStatusCode());
        $this->assertNull(config('filesystems.disks.local.visibility'));
    }

    public function test_guessing_attachment_ids_without_access_never_reveals_the_file(): void
    {
        Storage::fake('local');
        $id = $this->send('POST', route('orders.attachments.store', $this->makeOrder()), ['file' => $this->png()])->json('data.id');
        $outsider = $this->userWithRole(RoleName::Staff);

        foreach ([$id, $id + 1, $id + 100] as $guess) {
            $status = $this->actingAs($outsider)->get(route('attachments.show', $guess))->getStatusCode();
            $this->assertContains($status, [403, 404]);
        }

        $this->actingAs($outsider)->deleteJson(route('attachments.destroy', $id))->assertForbidden();
        $this->assertSame(1, Attachment::query()->count());
    }

    public function test_document_numbers_follow_the_jakarta_month_and_restart_each_month(): void
    {
        $numbers = app(DocumentNumberService::class);

        $this->travelTo(Carbon::parse('2026-01-31 16:30:00', 'UTC'));
        $this->assertSame('ZZZ-2601-0001', $numbers->next('ZZZ'));
        $this->assertSame('ZZZ-2601-0002', $numbers->next('ZZZ'));

        $this->travelTo(Carbon::parse('2026-01-31 17:30:00', 'UTC'));
        $this->assertSame('ZZZ-2602-0001', $numbers->next('ZZZ'));
        $this->assertSame('ZZZ-2602-0002', $numbers->next('ZZZ'));
        $this->assertSame('YYY-2602-0001', $numbers->next('YYY'));
    }

    public function test_seeder_creates_the_initial_super_admin_with_the_env_password_and_is_repeatable(): void
    {
        $_ENV['SUPER_ADMIN_PASSWORD'] = $_SERVER['SUPER_ADMIN_PASSWORD'] = 'Kata-Sandi-Awal-1';
        User::query()->where('username', 'superadmin')->delete();

        try {
            $this->seed(DatabaseSeeder::class);
            $admin = User::query()->where('username', 'superadmin')->sole();
            $this->assertTrue(Hash::check('Kata-Sandi-Awal-1', $admin->password));
            $this->assertTrue($admin->is_active);
            $this->assertTrue($admin->hasRole(RoleName::SuperAdmin));

            $admin->update(['is_active' => false]);
            $this->seed(DatabaseSeeder::class);
            $this->assertSame(1, User::query()->where('username', 'superadmin')->count());
            $this->assertTrue($admin->fresh()->is_active);
        } finally {
            unset($_ENV['SUPER_ADMIN_PASSWORD'], $_SERVER['SUPER_ADMIN_PASSWORD']);
        }
    }

    public function test_server_error_is_logged_once_without_leaking_to_the_client(): void
    {
        config(['app.debug' => false]);
        Log::spy();
        Route::middleware('web')->get('/_uji/gagal', fn () => throw new RuntimeException('rahasia internal'));

        $response = $this->getJson('/_uji/gagal')->assertStatus(500);

        $this->assertStringNotContainsString('rahasia internal', $response->getContent());
        $this->assertStringNotContainsString('vendor/', $response->getContent());
        Log::shouldHaveReceived('error')->once();
    }

    private function assertJsonError(TestResponse $response, int $status, string $message): void
    {
        $response->assertStatus($status)->assertJsonPath('message', $message);
        $this->assertStringNotContainsString('trace', $response->getContent());
        $this->assertStringNotContainsString('.php', $response->getContent());
    }
}
