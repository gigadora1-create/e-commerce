<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Precintos\PrecintoQrService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoQrPdfTest extends TestCase
{
    use DatabaseTransactions;

    public function test_repeated_codes_render_four_labels_on_one_sheet(): void
    {
        $labels = app(PrecintoQrService::class)
            ->labelsFromText("CJ-001\nCJ-001\nCJ-001\nCJ-001")['labels'];

        $this->assertCount(4, $labels);

        $html = view('precintos.qr_pdf', ['labels' => $labels])->render();

        $this->assertSame(4, substr_count($html, 'class="label"'));
        $this->assertSame(4, substr_count($html, 'Grupo Logistico'));
        $this->assertSame(1, substr_count($html, 'class="sheet"'));
    }

    public function test_qr_download_returns_a_pdf_for_four_copies(): void
    {
        $this->authorizedUser();

        $response = $this->post(route('precintos.purchases.qr'), [
            'serials' => "CJ-001\nCJ-001\nCJ-001\nCJ-001",
            'mode' => 'combined',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $response->assertDownload();
    }

    private function authorizedUser(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_QR_TEST', 'web');
        $role->syncPermissions([
            Permission::findOrCreate('precintos.ver', 'web'),
            Permission::findOrCreate('precintos.registrar', 'web'),
        ]);
        $user->syncRoles([$role]);

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);
    }
}
