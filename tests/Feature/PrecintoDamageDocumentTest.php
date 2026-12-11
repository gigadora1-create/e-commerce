<?php

namespace Tests\Feature;

use App\Models\Precinto;
use App\Models\PrecintoDamageReport;
use App\Models\PrecintoProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PrecintoDamageDocumentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_loss_report_with_document_updates_the_table_and_exposes_the_file(): void
    {
        Storage::fake('public');

        $serial = (string) random_int(810000000, 899999999);
        $product = PrecintoProduct::query()->create([
            'code' => 'P_BAJA_' . Str::upper(Str::random(6)),
            'description' => 'PRECINTO BAJA TEST',
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'is_active' => true,
        ]);
        Precinto::query()->create([
            'product_id' => $product->id,
            'serial' => $serial,
            'serial_normalized' => $serial,
            'status' => Precinto::STATUS_AVAILABLE,
        ]);

        $this->authorizedUser();

        $this->post(route('precintos.custody.damage'), [
            'serials' => $serial,
            'reason' => 'Hurto en traslado',
            'type' => PrecintoDamageReport::TYPE_LOST,
            'attach_document' => '1',
            'document' => UploadedFile::fake()->create('denuncia.pdf', 120, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $report = PrecintoDamageReport::query()->where('serial', $serial)->firstOrFail();

        $this->assertSame(PrecintoDamageReport::TYPE_LOST, $report->type);
        $this->assertNotNull($report->document_path);
        $this->assertSame('denuncia.pdf', $report->document_name);
        Storage::disk('public')->assertExists($report->document_path);
        $this->assertSame(Precinto::STATUS_LOST, Precinto::query()->where('id', $report->precinto_id)->value('status'));

        $this->get(route('precintos.custody'))
            ->assertOk()
            ->assertSee('Pérdida o hurto')
            ->assertSee('denuncia.pdf');

        $this->get(route('precintos.custody.damage.document', $report))
            ->assertOk()
            ->assertDownload('denuncia.pdf');
    }

    public function test_damage_report_still_works_without_a_document(): void
    {
        $serial = (string) random_int(810000000, 899999999);
        $product = PrecintoProduct::query()->create([
            'code' => 'P_BAJA_D_' . Str::upper(Str::random(6)),
            'description' => 'PRECINTO BAJA DANO TEST',
            'packaging_type' => PrecintoProduct::PACKAGING_BAG,
            'is_active' => true,
        ]);
        Precinto::query()->create([
            'product_id' => $product->id,
            'serial' => $serial,
            'serial_normalized' => $serial,
            'status' => Precinto::STATUS_AVAILABLE,
        ]);

        $this->authorizedUser();

        $this->post(route('precintos.custody.damage'), [
            'serials' => $serial,
            'reason' => 'Dañado en recepción',
            'type' => PrecintoDamageReport::TYPE_DAMAGED,
        ])->assertRedirect()->assertSessionHas('success');

        $report = PrecintoDamageReport::query()->where('serial', $serial)->firstOrFail();
        $this->assertSame(PrecintoDamageReport::TYPE_DAMAGED, $report->type);
        $this->assertNull($report->document_path);
        $this->assertSame(Precinto::STATUS_DAMAGED, Precinto::query()->where('id', $report->precinto_id)->value('status'));
    }

    private function authorizedUser(): void
    {
        $user = User::factory()->create(['two_factor_enabled' => false]);
        $role = Role::findOrCreate('PRECINTOS_DAMAGE_DOC_TEST', 'web');
        $role->syncPermissions(collect([
            'precintos.ver',
            'precintos.registrar',
            'precintos.administrar',
        ])->map(fn (string $name) => Permission::findOrCreate($name, 'web')));
        $user->syncRoles([$role]);

        $this->actingAs($user->fresh())->withSession(['two_factor_verified' => true]);
    }
}
