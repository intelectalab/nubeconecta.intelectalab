<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Identity\IdentityTestCase;

final class BrandingLogoUploadTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    public function test_admin_uploads_a_logo_image_and_gets_a_public_url(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($user);

        $res = $this->postJson('/api/v1/admin/branding/logo', [
            'file' => UploadedFile::fake()->image('logo.png', 320, 120),
        ])->assertCreated();

        $path = $res->json('path');
        $this->assertNotEmpty($path);
        $this->assertStringStartsWith('branding/'.$user->organization_id.'/', $path);
        $this->assertNotEmpty($res->json('url'));
        Storage::disk('public')->assertExists($path);
    }

    public function test_non_image_file_is_rejected(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser(['admin'], mfa: true));

        $this->postJson('/api/v1/admin/branding/logo', [
            'file' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf'),
        ])->assertStatus(422);
    }

    public function test_requires_the_setting_update_permission(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser([], mfa: true));

        $this->postJson('/api/v1/admin/branding/logo', [
            'file' => UploadedFile::fake()->image('logo.png'),
        ])->assertStatus(403);
    }

    public function test_the_stored_path_is_scoped_to_the_uploader_organization(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($user);

        $path = $this->postJson('/api/v1/admin/branding/logo', [
            'file' => UploadedFile::fake()->image('logo.jpg'),
        ])->assertCreated()->json('path');

        // La ruta lleva el organization_id del que sube: no se puede colar en otra org.
        $this->assertSame('branding/'.$user->organization_id, dirname((string) $path));
    }

    public function test_the_uploaded_logo_is_served_by_the_public_route(): void
    {
        Storage::fake('public');
        $user = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($user);

        $url = $this->postJson('/api/v1/admin/branding/logo', [
            'file' => UploadedFile::fake()->image('logo.png', 200, 80),
        ])->assertCreated()->json('url');

        $path = (string) parse_url((string) $url, PHP_URL_PATH);
        $this->assertStringContainsString('/api/v1/public/branding-logo/'.$user->organization_id.'/', $path);

        // Pública: se sirve como imagen y es cacheable.
        $res = $this->get($path)->assertOk();
        $this->assertStringStartsWith('image/', (string) $res->headers->get('Content-Type'));
        $this->assertStringContainsString('max-age=86400', (string) $res->headers->get('Cache-Control'));

        // Un nombre válido pero inexistente → 404 (sin salto de directorio).
        $this->get('/api/v1/public/branding-logo/'.$user->organization_id.'/logo-noexiste.png')->assertNotFound();
    }
}
