<?php

declare(strict_types=1);

namespace Tests\Feature\Files;

use App\Models\User;
use App\Modules\Files\Contracts\FileScanner;
use App\Modules\Files\Jobs\ScanUploadedFile;
use App\Modules\Files\Models\File;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Antivirus de subidas (P5 del informe): el archivo se sube como pending, un job lo
 * escanea y, si es 'infected', queda bloqueado (410) y se borra el binario.
 */
final class FileScanTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['hub.files.disk' => 'local', 'hub.files.max_bytes' => 10 * 1024 * 1024]);
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
    }

    /** Un escáner de prueba que devuelve siempre el estado configurado. */
    private function fakeScanner(string $result): void
    {
        $this->app->bind(FileScanner::class, fn (): FileScanner => new class($result) implements FileScanner
        {
            public function __construct(private readonly string $result) {}

            public function scan(string $absolutePath): string
            {
                return $this->result;
            }
        });
    }

    private function upload(): File
    {
        $id = $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')])
            ->assertCreated()->json('data.id');

        return File::query()->findOrFail($id);
    }

    public function test_upload_dispatches_scan_job_only_when_enabled(): void
    {
        Bus::fake();

        config(['hub.files.scan.enabled' => false]);
        $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertCreated();
        Bus::assertNotDispatched(ScanUploadedFile::class);

        config(['hub.files.scan.enabled' => true]);
        $id = $this->post('/api/v1/admin/files', ['file' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])->assertCreated()->json('data.id');
        Bus::assertDispatched(ScanUploadedFile::class, fn (ScanUploadedFile $job) => $job->fileId === $id);
    }

    public function test_infected_file_is_marked_blocked_and_its_binary_removed(): void
    {
        $file = $this->upload();
        Storage::disk('local')->assertExists($file->path);

        $this->fakeScanner('infected');
        $this->app->call([new ScanUploadedFile($file->id, $file->organization_id), 'handle']);

        $file->refresh();
        $this->assertSame('infected', $file->scan_status);
        Storage::disk('local')->assertMissing($file->path);

        // El endpoint de descarga ya no lo entrega.
        $this->assertProblem($this->getJson("/api/v1/admin/files/{$file->id}"), 410, 'file_unavailable');
    }

    public function test_clean_file_is_served(): void
    {
        $file = $this->upload();

        $this->fakeScanner('clean');
        $this->app->call([new ScanUploadedFile($file->id, $file->organization_id), 'handle']);

        $file->refresh();
        $this->assertSame('clean', $file->scan_status);
        Storage::disk('local')->assertExists($file->path);
        $this->getJson("/api/v1/admin/files/{$file->id}")->assertOk()->assertJsonPath('data.scan_status', 'clean');
    }

    public function test_scanner_failure_leaves_file_available(): void
    {
        $file = $this->upload();

        $this->fakeScanner('failed');
        $this->app->call([new ScanUploadedFile($file->id, $file->organization_id), 'handle']);

        $file->refresh();
        $this->assertSame('failed', $file->scan_status);
        // 'failed' no bloquea (solo 'infected'): el archivo sigue disponible.
        $this->getJson("/api/v1/admin/files/{$file->id}")->assertOk();
    }
}
