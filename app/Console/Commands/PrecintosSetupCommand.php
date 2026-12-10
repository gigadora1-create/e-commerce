<?php

namespace App\Console\Commands;

use App\Models\City;
use App\Models\Customer;
use App\Models\PrecintoPackage;
use App\Models\PrecintoProduct;
use App\Models\PrecintoRequester;
use App\Services\Precintos\PrecintoMovementService;
use App\Services\Precintos\PrecintoNormalizer;
use Illuminate\Console\Command;

class PrecintosSetupCommand extends Command
{
    protected $signature = 'precintos:setup
        {--demo : Crea una compra y una salida de demostracion en BOGOTA}';

    protected $description = 'Crea los productos, embalajes, solicitantes y catalogos base de precintos.';

    public function handle(PrecintoMovementService $movements): int
    {
        $packaging = config('precintos.packaging', []);
        $packageCounts = config('precintos.packages', []);
        $createdProducts = 0;
        $createdPackages = 0;

        foreach ($packaging as $code => $type) {
            $product = PrecintoProduct::query()->firstOrCreate(
                ['code' => $code],
                [
                    'description' => $code === 'P_CORREA' ? 'PRECINTO CORREA' : 'PRECINTO BOTELLA',
                    'packaging_type' => $type,
                    'is_active' => true,
                ]
            );

            if ($product->wasRecentlyCreated) {
                $createdProducts++;
            }

            for ($index = 1; $index <= (int) ($packageCounts[$code] ?? 0); $index++) {
                $package = PrecintoPackage::query()->firstOrCreate(
                    ['product_id' => $product->id, 'name' => $type . '_' . $index],
                    ['is_active' => true]
                );

                if ($package->wasRecentlyCreated) {
                    $createdPackages++;
                }
            }
        }

        $mainCity = $movements->mainCity();
        $requesters = ['IN HOUSE', 'SARA', 'ALEJANDRO'];

        foreach ($requesters as $name) {
            PrecintoRequester::query()->firstOrCreate(
                ['name' => $name],
                ['city_id' => $mainCity->city_id]
            );
        }

        $this->info("Productos creados: {$createdProducts}. Embalajes creados: {$createdPackages}.");

        if ($this->option('demo')) {
            $this->createDemo($movements, $mainCity);
        }

        $this->table(
            ['Producto', 'Embalaje', 'Cantidad de embalajes'],
            PrecintoProduct::query()
                ->withCount('packages')
                ->orderBy('code')
                ->get()
                ->map(fn (PrecintoProduct $product) => [
                    $product->code,
                    $product->packaging_type,
                    $product->packages_count,
                ])
                ->all()
        );

        return self::SUCCESS;
    }

    private function createDemo(PrecintoMovementService $movements, City $mainCity): void
    {
        $product = PrecintoProduct::query()->where('code', 'P_CORREA')->first();
        $package = PrecintoPackage::query()
            ->where('product_id', $product?->id)
            ->where('name', 'BOLSA_1')
            ->first();

        if (!$product || !$package) {
            $this->warn('No hay producto/embalaje para la demo.');

            return;
        }

        $purchase = $movements->registerPurchase([
            'product_id' => $product->id,
            'package_id' => $package->id,
            'city_id' => $mainCity->city_id,
            'date' => now()->toDateString(),
            'type' => 'COMPRA',
            'quantity' => 5,
            'serial_from' => '990001',
            'serial_to' => '990005',
            'person' => 'DEMO',
            'audit' => true,
            'notes' => 'Demo modulo precintos.',
            'created_by' => null,
        ]);

        $customer = Customer::query()->firstOrCreate(
            ['name' => 'CLIENTE DEMO PRECINTOS'],
            ['email' => '', 'phone' => '', 'address' => '', 'city_id' => null, 'is_warehouse_client' => false]
        );

        try {
            $movements->registerExit([
                'product_id' => $product->id,
                'package_id' => $package->id,
                'origin_city_id' => $mainCity->city_id,
                'role' => 'CLIENTE',
                'customer_id' => $customer->customer_id,
                'requester_name' => 'IN HOUSE',
                'authorized_by' => 'DEMO',
                'date' => now()->toDateString(),
                'serial_from' => '990001',
                'serial_to' => '990001',
                'support_returned' => true,
                'notes' => 'Salida demo.',
                'created_by' => null,
            ]);
        } catch (\Throwable $exception) {
            $this->warn('La demo ya estaba registrada: ' . $exception->getMessage());
        }

        $this->info("Demo creada con la compra #{$purchase->id}.");
    }
}
