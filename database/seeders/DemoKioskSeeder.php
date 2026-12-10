<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Category;
use App\Models\Kardex;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoKioskSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $business = Business::query()->create([
                'name' => 'Kiosco TechNiPos Central',
                'legal_name' => 'Inversiones Comerciales TechNiPos S.A.',
                'tax_id' => 'J0310000482910',
                'currency_code' => 'NIO',
                'currency_symbol' => 'C$',
                'secondary_currency_code' => 'USD',
                'exchange_rate' => '36.6243',
                'tax_rate' => '0.00',
                'allow_negative_stock' => false,
                'logo_path' => null,
                'settings' => [
                    'receipt_width' => '80mm',
                    'receipt_header' => 'KIOSCO TECHNIPOS CENTRAL — Managua, Nicaragua',
                    'receipt_footer' => '¡Gracias por su preferencia! Revise su vuelto antes de retirarse.',
                    'sale_prefix' => 'VTA',
                    'purchase_prefix' => 'CMP',
                    'adjustment_prefix' => 'AJU',
                    'timezone' => 'America/Managua',
                    'require_open_cash_session' => true,
                    'auto_print_receipt' => false,
                    'max_discount_percent' => [
                        'administrador' => 100,
                        'encargado' => 15,
                        'vendedor' => 0,
                        'supervisor' => 0,
                    ],
                ],
                'is_active' => true,
            ]);

            $mainBranch = Branch::query()->create([
                'business_id' => $business->id,
                'code' => 'KIO-001',
                'name' => 'Kiosco Principal – Metrocentro',
                'address' => 'Centro Comercial Metrocentro, Módulo PB-14, Managua',
                'phone' => '+505 2270-4110',
                'is_main' => true,
                'is_active' => true,
            ]);

            $annexBranch = Branch::query()->create([
                'business_id' => $business->id,
                'code' => 'KIO-002',
                'name' => 'Kiosco Anexo – Galerías',
                'address' => 'Galerías Santo Domingo, Planta Baja Local 22, Managua',
                'phone' => '+505 2276-8220',
                'is_main' => false,
                'is_active' => true,
            ]);

            $passwordHash = Hash::make('password');

            $admin = $this->createUserWithRole([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'name' => 'Carlos Mendoza',
                'email' => 'admin@technipos.ni',
                'phone' => '+505 8810-1001',
                'password' => $passwordHash,
                'email_verified_at' => now(),
                'is_active' => true,
                'appearance_preferences' => [
                    'palette' => 'mercado',
                    'theme' => 'light',
                    'density' => 'comfortable',
                    'scale' => 'md',
                ],
            ], 'administrador');

            $encargado = $this->createUserWithRole([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'name' => 'María Fernanda López',
                'email' => 'encargado@technipos.ni',
                'phone' => '+505 8810-1002',
                'password' => $passwordHash,
                'email_verified_at' => now(),
                'is_active' => true,
                'appearance_preferences' => [
                    'palette' => 'mercado',
                    'theme' => 'light',
                    'density' => 'comfortable',
                    'scale' => 'md',
                ],
            ], 'encargado');

            $vendedor = $this->createUserWithRole([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'name' => 'José Antonio Morales',
                'email' => 'vendedor@technipos.ni',
                'phone' => '+505 8810-1003',
                'password' => $passwordHash,
                'email_verified_at' => now(),
                'is_active' => true,
                'appearance_preferences' => [
                    'palette' => 'mercado',
                    'theme' => 'light',
                    'density' => 'compact',
                    'scale' => 'md',
                ],
            ], 'vendedor');

            $this->createUserWithRole([
                'business_id' => $business->id,
                'branch_id' => $annexBranch->id,
                'name' => 'Lucía Gabriela Herrera',
                'email' => 'supervisor@technipos.ni',
                'phone' => '+505 8810-1004',
                'password' => $passwordHash,
                'email_verified_at' => now(),
                'is_active' => true,
                'appearance_preferences' => [
                    'palette' => 'pizarra',
                    'theme' => 'light',
                    'density' => 'comfortable',
                    'scale' => 'md',
                ],
            ], 'supervisor');

            // Categories and subcategories
            $catBebidas = Category::query()->create([
                'business_id' => $business->id,
                'name' => 'Bebidas',
                'slug' => 'bebidas',
                'description' => 'Bebidas frías, refrescos, agua, jugos y café',
            ]);
            $catGaseosas = Category::query()->create([
                'business_id' => $business->id,
                'parent_id' => $catBebidas->id,
                'name' => 'Gaseosas',
                'slug' => 'gaseosas',
                'description' => 'Refrescos carbonatados en botella y caja',
            ]);
            $catAguaJugos = Category::query()->create([
                'business_id' => $business->id,
                'parent_id' => $catBebidas->id,
                'name' => 'Agua y Jugos',
                'slug' => 'agua-y-jugos',
                'description' => 'Agua purificada y jugos empacados',
            ]);
            $catEnergiaCafe = Category::query()->create([
                'business_id' => $business->id,
                'parent_id' => $catBebidas->id,
                'name' => 'Energéticas y Café',
                'slug' => 'energeticas-y-cafe',
                'description' => 'Bebidas energizantes y café instantáneo',
            ]);

            $catSnacks = Category::query()->create([
                'business_id' => $business->id,
                'name' => 'Snacks y Galletas',
                'slug' => 'snacks-y-galletas',
                'description' => 'Boquitas saladas y galletas dulces',
            ]);
            $catGalletas = Category::query()->create([
                'business_id' => $business->id,
                'parent_id' => $catSnacks->id,
                'name' => 'Galletas',
                'slug' => 'galletas',
                'description' => 'Galletas dulces y rellenas en paquete',
            ]);
            $catSalados = Category::query()->create([
                'business_id' => $business->id,
                'parent_id' => $catSnacks->id,
                'name' => 'Snacks Salados',
                'slug' => 'snacks-salados',
                'description' => 'Chicharrones, platanitos y papas fritas',
            ]);

            $catAbarrotes = Category::query()->create([
                'business_id' => $business->id,
                'name' => 'Abarrotes Básicos',
                'slug' => 'abarrotes-basicos',
                'description' => 'Lácteos, panadería y básicos diarios',
            ]);
            $catDulceria = Category::query()->create([
                'business_id' => $business->id,
                'name' => 'Dulcería y Confitería',
                'slug' => 'dulceria-y-confiteria',
                'description' => 'Chocolates, chicles y caramelos',
            ]);
            $catPersonal = Category::query()->create([
                'business_id' => $business->id,
                'name' => 'Cuidado Personal',
                'slug' => 'cuidado-personal',
                'description' => 'Higiene y artículos de conveniencia',
            ]);

            // Units
            $unitUnidad = Unit::query()->create([
                'business_id' => $business->id,
                'name' => 'Unidad',
                'abbreviation' => 'UND',
            ]);
            $unitPaquete = Unit::query()->create([
                'business_id' => $business->id,
                'name' => 'Paquete',
                'abbreviation' => 'PAQ',
            ]);
            $unitCaja = Unit::query()->create([
                'business_id' => $business->id,
                'name' => 'Caja',
                'abbreviation' => 'CJA',
            ]);
            $unitBotella = Unit::query()->create([
                'business_id' => $business->id,
                'name' => 'Botella',
                'abbreviation' => 'BOT',
            ]);
            $unitBolsa = Unit::query()->create([
                'business_id' => $business->id,
                'name' => 'Bolsa',
                'abbreviation' => 'BLS',
            ]);

            // Suppliers
            $supplierFemsa = Supplier::query()->create([
                'business_id' => $business->id,
                'name' => 'Distribuidora FEMSA Nicaragua S.A.',
                'contact_name' => 'Roberto Castillo',
                'phone' => '+505 2255-7400',
                'email' => 'pedidos@femsa.com.ni',
                'tax_id' => 'J0310000112233',
                'address' => 'Carretera Norte Km 4.5, Managua',
                'notes' => 'Entregas martes y viernes. Crédito 7 días.',
            ]);
            $supplierDiana = Supplier::query()->create([
                'business_id' => $business->id,
                'name' => 'Comercializadora Snacks y Galletas del Pacífico',
                'contact_name' => 'Karla Vanessa Ruiz',
                'phone' => '+505 2248-3315',
                'email' => 'ventas@snackspacifico.ni',
                'tax_id' => 'J0310000445566',
                'address' => 'Mercado Oriental, Zona Comercial Este, Managua',
                'notes' => 'Distribuidor mayorista Diana, Pozuelo y Frito-Lay.',
            ]);
            $supplierAbarrotes = Supplier::query()->create([
                'business_id' => $business->id,
                'name' => 'Abarrotes y Consumo Masivo Managua S.A.',
                'contact_name' => 'Ernesto José Blandón',
                'phone' => '+505 2266-1980',
                'email' => 'despachos@abarrotesmanagua.ni',
                'tax_id' => 'J0310000778899',
                'address' => 'Carretera Masaya Km 6.5, Managua',
                'notes' => 'Lácteos Eskimo, Bimbo, azúcar y artículos de conveniencia.',
            ]);

            // 18 Realistic Nicaraguan Kiosk Products
            $productSpecs = [
                [
                    'sku' => 'BEB-001',
                    'barcode' => '7441003500011',
                    'name' => 'Coca Cola 600 ml',
                    'description' => 'Gaseosa Coca Cola botella PET 600 ml refrigerada',
                    'category_id' => $catGaseosas->id,
                    'base_unit_id' => $unitBotella->id,
                    'purchase_cost' => '22.0000',
                    'sale_price' => '35.00',
                    'minimum_stock' => '24.0000',
                    'initial_main' => '36.0000',
                    'initial_annex' => '48.0000',
                    'units' => [
                        ['unit' => $unitCaja, 'factor' => '24.0000', 'barcode' => '7441003500240', 'price' => '790.00'],
                        ['unit' => $unitPaquete, 'factor' => '6.0000', 'barcode' => '7441003500066', 'price' => '200.00'],
                    ],
                ],
                [
                    'sku' => 'GAL-002',
                    'barcode' => '7441001600027',
                    'name' => 'Galletas María Pozuelo 144 g',
                    'description' => 'Paquete clásico de galletas María Pozuelo',
                    'category_id' => $catGalletas->id,
                    'base_unit_id' => $unitPaquete->id,
                    'purchase_cost' => '11.5000',
                    'sale_price' => '18.00',
                    'minimum_stock' => '15.0000',
                    'initial_main' => '24.0000',
                    'initial_annex' => '18.0000',
                    'units' => [
                        ['unit' => $unitCaja, 'factor' => '12.0000', 'barcode' => '7441001600126', 'price' => '205.00'],
                    ],
                ],
                [
                    'sku' => 'AGU-003',
                    'barcode' => '7441003500035',
                    'name' => 'Agua purificada 1 L',
                    'description' => 'Agua purificada Fuente Pura botella 1 litro',
                    'category_id' => $catAguaJugos->id,
                    'base_unit_id' => $unitBotella->id,
                    'purchase_cost' => '11.0000',
                    'sale_price' => '20.00',
                    'minimum_stock' => '20.0000',
                    'initial_main' => '30.0000',
                    'initial_annex' => '36.0000',
                    'units' => [
                        ['unit' => $unitCaja, 'factor' => '12.0000', 'barcode' => '7441003500127', 'price' => '225.00'],
                    ],
                ],
                [
                    'sku' => 'BEB-004',
                    'barcode' => '7441004200048',
                    'name' => 'Pepsi 600 ml',
                    'description' => 'Refresco Pepsi botella 600 ml',
                    'category_id' => $catGaseosas->id,
                    'base_unit_id' => $unitBotella->id,
                    'purchase_cost' => '20.5000',
                    'sale_price' => '32.00',
                    'minimum_stock' => '20.0000',
                    'initial_main' => '42.0000',
                    'initial_annex' => '24.0000',
                    'units' => [
                        ['unit' => $unitCaja, 'factor' => '24.0000', 'barcode' => '7441004200246', 'price' => '730.00'],
                    ],
                ],
                [
                    'sku' => 'BEB-005',
                    'barcode' => '7441003500059',
                    'name' => 'Jugo Hi-C Naranja 500 ml',
                    'description' => 'Bebida sabor naranja Hi-C 500 ml',
                    'category_id' => $catAguaJugos->id,
                    'base_unit_id' => $unitBotella->id,
                    'purchase_cost' => '15.0000',
                    'sale_price' => '25.00',
                    'minimum_stock' => '15.0000',
                    'initial_main' => '28.0000',
                    'initial_annex' => '20.0000',
                    'units' => [],
                ],
                [
                    'sku' => 'BEB-006',
                    'barcode' => '7401005100062',
                    'name' => 'Energizante Raptor 473 ml',
                    'description' => 'Bebida energética Raptor lata 473 ml',
                    'category_id' => $catEnergiaCafe->id,
                    'base_unit_id' => $unitUnidad->id,
                    'purchase_cost' => '26.0000',
                    'sale_price' => '42.00',
                    'minimum_stock' => '12.0000',
                    'initial_main' => '26.0000',
                    'initial_annex' => '18.0000',
                    'units' => [
                        ['unit' => $unitCaja, 'factor' => '24.0000', 'barcode' => '7401005100246', 'price' => '960.00'],
                    ],
                ],
                [
                    'sku' => 'BEB-007',
                    'barcode' => '7431002000074',
                    'name' => 'Café Presto Instantáneo Sobre 10 g',
                    'description' => 'Café soluble nicaragüense Presto presentación sobre individual',
                    'category_id' => $catEnergiaCafe->id,
                    'base_unit_id' => $unitUnidad->id,
                    'purchase_cost' => '5.5000',
                    'sale_price' => '10.00',
                    'minimum_stock' => '30.0000',
                    'initial_main' => '60.0000',
                    'initial_annex' => '36.0000',
                    'units' => [
                        ['unit' => $unitPaquete, 'factor' => '12.0000', 'barcode' => '7431002000128', 'price' => '112.00'],
                    ],
                ],
                [
                    'sku' => 'SNK-008',
                    'barcode' => '7411000300083',
                    'name' => 'Chicharrones Diana 45 g',
                    'description' => 'Boquita de chicharrón crujiente Diana 45 g',
                    'category_id' => $catSalados->id,
                    'base_unit_id' => $unitBolsa->id,
                    'purchase_cost' => '8.0000',
                    'sale_price' => '15.00',
                    'minimum_stock' => '20.0000',
                    'initial_main' => '35.0000',
                    'initial_annex' => '25.0000',
                    'units' => [],
                ],
                [
                    'sku' => 'SNK-009',
                    'barcode' => '7431008800091',
                    'name' => 'Platanitos Maduros El Cazador 50 g',
                    'description' => 'Tajadas de plátano maduro nicaragüense 50 g',
                    'category_id' => $catSalados->id,
                    'base_unit_id' => $unitBolsa->id,
                    'purchase_cost' => '9.5000',
                    'sale_price' => '17.00',
                    'minimum_stock' => '18.0000',
                    'initial_main' => '30.0000',
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'SNK-010',
                    'barcode' => '7501011100107',
                    'name' => 'Papas Lays Clásicas 42 g',
                    'description' => 'Papas fritas con sal Lays 42 g (alerta stock bajo)',
                    'category_id' => $catSalados->id,
                    'base_unit_id' => $unitBolsa->id,
                    'purchase_cost' => '18.0000',
                    'sale_price' => '30.00',
                    'minimum_stock' => '12.0000',
                    'initial_main' => '8.0000', // -3 sold = 5.0000 (LOW STOCK)
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'GAL-011',
                    'barcode' => '7441001600119',
                    'name' => 'Galletas Chiky Chocolate 6 uds',
                    'description' => 'Galletas con cobertura de chocolate Chiky',
                    'category_id' => $catGalletas->id,
                    'base_unit_id' => $unitPaquete->id,
                    'purchase_cost' => '14.0000',
                    'sale_price' => '24.00',
                    'minimum_stock' => '15.0000',
                    'initial_main' => '28.0000',
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'DUL-012',
                    'barcode' => '0040000001228',
                    'name' => 'Chocolate Snickers 52 g',
                    'description' => 'Barra de chocolate con maní y caramelo Snickers',
                    'category_id' => $catDulceria->id,
                    'base_unit_id' => $unitUnidad->id,
                    'purchase_cost' => '28.0000',
                    'sale_price' => '45.00',
                    'minimum_stock' => '10.0000',
                    'initial_main' => '6.0000', // -2 sold = 4.0000 (LOW STOCK)
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'DUL-013',
                    'barcode' => '7622210001342',
                    'name' => 'Chicles Trident Menta 5 uds',
                    'description' => 'Goma de mascar sin azúcar Trident sabor menta',
                    'category_id' => $catDulceria->id,
                    'base_unit_id' => $unitPaquete->id,
                    'purchase_cost' => '11.0000',
                    'sale_price' => '20.00',
                    'minimum_stock' => '20.0000',
                    'initial_main' => '32.0000',
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'ABA-014',
                    'barcode' => '7431000500142',
                    'name' => 'Leche Entera Eskimo UHT 1 L',
                    'description' => 'Leche entera larga duración Eskimo caja 1 litro',
                    'category_id' => $catAbarrotes->id,
                    'base_unit_id' => $unitUnidad->id,
                    'purchase_cost' => '36.0000',
                    'sale_price' => '52.00',
                    'minimum_stock' => '12.0000',
                    'initial_main' => '22.0000',
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'ABA-015',
                    'barcode' => '7501000100157',
                    'name' => 'Pan Molde Bimbo Blanco Mediano',
                    'description' => 'Pan de molde blanco Bimbo 450 g (agotado)',
                    'category_id' => $catAbarrotes->id,
                    'base_unit_id' => $unitPaquete->id,
                    'purchase_cost' => '48.0000',
                    'sale_price' => '68.00',
                    'minimum_stock' => '8.0000',
                    'initial_main' => '2.0000', // -2 sold = 0.0000 (ZERO STOCK)
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'ABA-016',
                    'barcode' => '7431001100167',
                    'name' => 'Azúcar San Antonio 1 lb',
                    'description' => 'Azúcar blanca refinada San Antonio bolsa 1 libra',
                    'category_id' => $catAbarrotes->id,
                    'base_unit_id' => $unitBolsa->id,
                    'purchase_cost' => '14.5000',
                    'sale_price' => '22.00',
                    'minimum_stock' => '15.0000',
                    'initial_main' => '25.0000',
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'PER-017',
                    'barcode' => '7431009900172',
                    'name' => 'Alcohol Gel Antibacterial 120 ml',
                    'description' => 'Gel antibacterial para manos 70% alcohol (alerta stock bajo)',
                    'category_id' => $catPersonal->id,
                    'base_unit_id' => $unitBotella->id,
                    'purchase_cost' => '25.0000',
                    'sale_price' => '45.00',
                    'minimum_stock' => '10.0000',
                    'initial_main' => '7.0000', // -2 sold = 5.0000 (LOW STOCK)
                    'initial_annex' => null,
                    'units' => [],
                ],
                [
                    'sku' => 'PER-018',
                    'barcode' => '7501943400180',
                    'name' => 'Pañuelos Faciales Kleenex Bolsillo',
                    'description' => 'Paquete individual de pañuelos Kleenex (agotado)',
                    'category_id' => $catPersonal->id,
                    'base_unit_id' => $unitPaquete->id,
                    'purchase_cost' => '9.0000',
                    'sale_price' => '16.00',
                    'minimum_stock' => '15.0000',
                    'initial_main' => '3.0000', // -3 sold = 0.0000 (ZERO STOCK)
                    'initial_annex' => null,
                    'units' => [],
                ],
            ];

            /** @var array<string, Product> $products */
            $products = [];
            /** @var array<string, array<string, ProductUnit>> $productUnits */
            $productUnits = [];

            $initialDate = now()->subDays(10)->setTime(8, 0, 0);

            foreach ($productSpecs as $spec) {
                $product = Product::query()->create([
                    'business_id' => $business->id,
                    'category_id' => $spec['category_id'],
                    'sku' => $spec['sku'],
                    'barcode' => $spec['barcode'],
                    'name' => $spec['name'],
                    'description' => $spec['description'],
                    'purchase_cost' => $spec['purchase_cost'],
                    'sale_price' => $spec['sale_price'],
                    'minimum_stock' => $spec['minimum_stock'],
                    'base_unit_id' => $spec['base_unit_id'],
                    'is_active' => true,
                ]);

                $products[$spec['sku']] = $product;
                $productUnits[$spec['sku']] = [];

                foreach ($spec['units'] as $unitSpec) {
                    $pu = ProductUnit::query()->create([
                        'product_id' => $product->id,
                        'unit_id' => $unitSpec['unit']->id,
                        'conversion_factor' => $unitSpec['factor'],
                        'barcode' => $unitSpec['barcode'],
                        'sale_price' => $unitSpec['price'],
                        'is_sellable' => true,
                        'is_purchasable' => true,
                    ]);
                    $productUnits[$spec['sku']][$unitSpec['unit']->abbreviation] = $pu;
                }

                // Initial stock for main branch
                $this->recordInventoryMovement(
                    business: $business,
                    branch: $mainBranch,
                    product: $product,
                    user: $admin,
                    movementType: StockMovement::TYPE_INITIAL_STOCK,
                    documentType: 'initial_stock',
                    documentId: null,
                    documentNumber: 'INI-001-000001',
                    quantityIn: $spec['initial_main'],
                    quantityOut: '0.0000',
                    unitCost: $spec['purchase_cost'],
                    movementDate: $initialDate,
                    notes: 'Carga inicial de inventario Metrocentro',
                    recalculateWeightedAverage: true,
                );

                // Initial stock for annex branch on core products
                if ($spec['initial_annex'] !== null) {
                    $this->recordInventoryMovement(
                        business: $business,
                        branch: $annexBranch,
                        product: $product,
                        user: $admin,
                        movementType: StockMovement::TYPE_INITIAL_STOCK,
                        documentType: 'initial_stock',
                        documentId: null,
                        documentNumber: 'INI-002-000001',
                        quantityIn: $spec['initial_annex'],
                        quantityOut: '0.0000',
                        unitCost: $spec['purchase_cost'],
                        movementDate: $initialDate,
                        notes: 'Carga inicial de inventario Galerías',
                        recalculateWeightedAverage: true,
                    );
                }
            }

            // 1. Received Purchase (4 days ago) — buys Coca Cola (2 Cajas x 24), Agua 1L (2 Cajas x 12), Galletas María (2 Cajas x 12)
            $receivedAt = now()->subDays(4)->setTime(10, 15, 0);
            $receivedPurchaseLines = [
                [
                    'product' => $products['BEB-001'],
                    'product_unit' => $productUnits['BEB-001']['CJA'],
                    'quantity' => '2.0000',
                    'base_quantity' => '48.0000',
                    'unit_cost' => '516.0000', // C$21.50 per bottle
                    'base_unit_cost' => '21.5000',
                    'line_total' => '1032.00',
                ],
                [
                    'product' => $products['AGU-003'],
                    'product_unit' => $productUnits['AGU-003']['CJA'],
                    'quantity' => '2.0000',
                    'base_quantity' => '24.0000',
                    'unit_cost' => '126.0000', // C$10.50 per bottle
                    'base_unit_cost' => '10.5000',
                    'line_total' => '252.00',
                ],
                [
                    'product' => $products['GAL-002'],
                    'product_unit' => $productUnits['GAL-002']['CJA'],
                    'quantity' => '2.0000',
                    'base_quantity' => '24.0000',
                    'unit_cost' => '138.0000', // C$11.50 per package
                    'base_unit_cost' => '11.5000',
                    'line_total' => '276.00',
                ],
            ];

            $receivedSubtotal = '0.00';
            foreach ($receivedPurchaseLines as $line) {
                $receivedSubtotal = Money::add($receivedSubtotal, $line['line_total']);
            }

            $receivedPurchase = Purchase::query()->create([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'supplier_id' => $supplierFemsa->id,
                'user_id' => $admin->id,
                'purchase_number' => 'CMP-001-000001',
                'supplier_invoice_number' => 'FEMSA-904812',
                'purchase_date' => $receivedAt->toDateString(),
                'subtotal' => $receivedSubtotal,
                'discount' => '0.00',
                'tax' => '0.00',
                'total' => $receivedSubtotal,
                'status' => Purchase::STATUS_RECEIVED,
                'received_by' => $encargado->id,
                'received_at' => $receivedAt,
                'idempotency_key' => (string) Str::uuid(),
                'notes' => 'Reposición semanal de bebidas y galletas de alta rotación.',
            ]);

            foreach ($receivedPurchaseLines as $line) {
                PurchaseItem::query()->create([
                    'purchase_id' => $receivedPurchase->id,
                    'product_id' => $line['product']->id,
                    'product_unit_id' => $line['product_unit']?->id,
                    'quantity' => $line['quantity'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'discount' => '0.00',
                    'tax' => '0.00',
                    'line_total' => $line['line_total'],
                ]);

                $this->recordInventoryMovement(
                    business: $business,
                    branch: $mainBranch,
                    product: $line['product'],
                    user: $encargado,
                    movementType: StockMovement::TYPE_PURCHASE_RECEIVED,
                    documentType: Purchase::class,
                    documentId: $receivedPurchase->id,
                    documentNumber: $receivedPurchase->purchase_number,
                    quantityIn: $line['base_quantity'],
                    quantityOut: '0.0000',
                    unitCost: $line['base_unit_cost'],
                    movementDate: $receivedAt,
                    notes: 'Recepción confirmada factura FEMSA-904812',
                    recalculateWeightedAverage: true,
                );
            }

            AuditLogger::record('purchase.received', $receivedPurchase, ['status' => 'pending'], [
                'status' => 'received',
                'purchase_number' => $receivedPurchase->purchase_number,
                'total' => $receivedPurchase->total,
            ], $encargado);

            // 2. Pending Purchase (today) — restock low/zero-stock items (does NOT touch stock)
            $pendingPurchaseLines = [
                ['product' => $products['ABA-015'], 'qty' => '15.0000', 'cost' => '48.0000'],
                ['product' => $products['SNK-010'], 'qty' => '24.0000', 'cost' => '18.0000'],
                ['product' => $products['DUL-012'], 'qty' => '20.0000', 'cost' => '28.0000'],
                ['product' => $products['PER-018'], 'qty' => '30.0000', 'cost' => '9.0000'],
            ];

            $pendingSubtotal = '0.00';
            foreach ($pendingPurchaseLines as &$pendingLine) {
                $pendingLine['line_total'] = Money::mul($pendingLine['qty'], $pendingLine['cost'], 2);
                $pendingSubtotal = Money::add($pendingSubtotal, $pendingLine['line_total']);
            }
            unset($pendingLine);

            $pendingPurchase = Purchase::query()->create([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'supplier_id' => $supplierAbarrotes->id,
                'user_id' => $encargado->id,
                'purchase_number' => 'CMP-001-000002',
                'supplier_invoice_number' => null,
                'purchase_date' => now()->toDateString(),
                'subtotal' => $pendingSubtotal,
                'discount' => '0.00',
                'tax' => '0.00',
                'total' => $pendingSubtotal,
                'status' => Purchase::STATUS_PENDING,
                'idempotency_key' => (string) Str::uuid(),
                'notes' => 'Orden pendiente para reabastecer productos agotados y con stock bajo.',
            ]);

            foreach ($pendingPurchaseLines as $pendingLine) {
                PurchaseItem::query()->create([
                    'purchase_id' => $pendingPurchase->id,
                    'product_id' => $pendingLine['product']->id,
                    'product_unit_id' => null,
                    'quantity' => $pendingLine['qty'],
                    'base_quantity' => $pendingLine['qty'],
                    'unit_cost' => $pendingLine['cost'],
                    'discount' => '0.00',
                    'tax' => '0.00',
                    'line_total' => $pendingLine['line_total'],
                ]);
            }

            // 3. Open Cash Session (today, main branch, vendedor)
            $sessionOpenedAt = now()->setTime(7, 30, 0);
            $openCashSession = CashSession::query()->create([
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'user_id' => $vendedor->id,
                'opened_at' => $sessionOpenedAt,
                'closed_at' => null,
                'opening_amount' => '1500.00',
                'expected_amount' => '1500.00',
                'counted_amount' => null,
                'difference' => null,
                'status' => CashSession::STATUS_OPEN,
                'notes' => 'Turno matutino/vespertino Metrocentro.',
            ]);

            AuditLogger::record('cash_session.opened', $openCashSession, null, [
                'opening_amount' => '1500.00',
                'branch_id' => $mainBranch->id,
            ], $vendedor);

            // 4. Six Realistic Confirmed Sales over the last 7 days
            $salesSpecs = [
                [
                    'number' => 'VTA-001-000001',
                    'date' => now()->subDays(6)->setTime(11, 20, 0),
                    'user' => $vendedor,
                    'cash_session' => null,
                    'customer' => 'Consumidor Final',
                    'discount' => '0.00',
                    'items' => [
                        ['sku' => 'BEB-001', 'unit_abbr' => null, 'qty' => '3.0000'],
                        ['sku' => 'GAL-002', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'SNK-008', 'unit_abbr' => null, 'qty' => '2.0000'],
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_CASH, 'amount' => null, 'received' => '200.00', 'ref' => null],
                    ],
                ],
                [
                    'number' => 'VTA-001-000002',
                    'date' => now()->subDays(5)->setTime(15, 45, 0),
                    'user' => $encargado,
                    'cash_session' => null,
                    'customer' => 'Oficina Legal Centroamérica',
                    'discount' => '0.00',
                    'items' => [
                        ['sku' => 'BEB-001', 'unit_abbr' => 'CJA', 'qty' => '1.0000'], // 24 base units
                        ['sku' => 'AGU-003', 'unit_abbr' => null, 'qty' => '4.0000'],
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_TRANSFER, 'amount' => null, 'received' => null, 'ref' => 'BAC-8841209'],
                    ],
                ],
                [
                    'number' => 'VTA-001-000003',
                    'date' => now()->subDays(3)->setTime(14, 10, 0),
                    'user' => $vendedor,
                    'cash_session' => null,
                    'customer' => 'Ricardo Morales',
                    'discount' => '0.00',
                    'items' => [
                        ['sku' => 'BEB-006', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'SNK-010', 'unit_abbr' => null, 'qty' => '3.0000'],
                        ['sku' => 'DUL-012', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'ABA-015', 'unit_abbr' => null, 'qty' => '2.0000'], // brings Pan Molde to 0.0000
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_CASH, 'amount' => '200.00', 'received' => '200.00', 'ref' => null],
                        ['method' => SalePayment::METHOD_TRANSFER, 'amount' => '200.00', 'received' => null, 'ref' => 'LAFISE-441029'],
                    ],
                ],
                [
                    'number' => 'VTA-001-000004',
                    'date' => now()->subDays(2)->setTime(16, 30, 0),
                    'user' => $encargado,
                    'cash_session' => null,
                    'customer' => 'Ana Patricia Gómez',
                    'discount' => '0.00',
                    'items' => [
                        ['sku' => 'ABA-014', 'unit_abbr' => null, 'qty' => '3.0000'],
                        ['sku' => 'ABA-016', 'unit_abbr' => null, 'qty' => '4.0000'],
                        ['sku' => 'BEB-007', 'unit_abbr' => null, 'qty' => '5.0000'],
                        ['sku' => 'PER-018', 'unit_abbr' => null, 'qty' => '3.0000'], // brings Kleenex to 0.0000
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_CARD, 'amount' => null, 'received' => null, 'ref' => 'POS-VISA-7712'],
                    ],
                ],
                [
                    'number' => 'VTA-001-000005',
                    'date' => now()->setTime(9, 40, 0),
                    'user' => $vendedor,
                    'cash_session' => $openCashSession,
                    'customer' => 'Consumidor Final',
                    'discount' => '0.00',
                    'items' => [
                        ['sku' => 'BEB-001', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'SNK-009', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'GAL-011', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'AGU-003', 'unit_abbr' => null, 'qty' => '1.0000'],
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_CASH, 'amount' => null, 'received' => '200.00', 'ref' => null],
                    ],
                ],
                [
                    'number' => 'VTA-001-000006',
                    'date' => now()->setTime(11, 15, 0),
                    'user' => $encargado,
                    'cash_session' => $openCashSession,
                    'customer' => 'Cliente Frecuente Local 08',
                    'discount' => '16.00',
                    'items' => [
                        ['sku' => 'BEB-004', 'unit_abbr' => null, 'qty' => '3.0000'],
                        ['sku' => 'BEB-005', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'DUL-013', 'unit_abbr' => null, 'qty' => '2.0000'],
                        ['sku' => 'PER-017', 'unit_abbr' => null, 'qty' => '2.0000'],
                    ],
                    'payments' => [
                        ['method' => SalePayment::METHOD_CASH, 'amount' => null, 'received' => '300.00', 'ref' => null],
                    ],
                ],
            ];

            $expectedCash = $openCashSession->opening_amount;

            foreach ($salesSpecs as $saleSpec) {
                $subtotal = '0.00';
                $preparedItems = [];

                foreach ($saleSpec['items'] as $itemSpec) {
                    $product = $products[$itemSpec['sku']];
                    $productUnit = $itemSpec['unit_abbr'] !== null
                        ? ($productUnits[$itemSpec['sku']][$itemSpec['unit_abbr']] ?? null)
                        : null;

                    $conversionFactor = $productUnit ? $productUnit->conversion_factor : '1.0000';
                    $unitPrice = ($productUnit && $productUnit->sale_price !== null)
                        ? $productUnit->sale_price
                        : $product->sale_price;
                    $unitName = $productUnit
                        ? $productUnit->unit->name
                        : ($product->baseUnit?->name ?? 'Unidad');

                    $baseQty = Money::mul($itemSpec['qty'], $conversionFactor, 4);
                    $lineTotal = Money::mul($itemSpec['qty'], $unitPrice, 2);
                    $subtotal = Money::add($subtotal, $lineTotal, 2);

                    $balance = StockBalance::query()
                        ->where('business_id', $business->id)
                        ->where('branch_id', $mainBranch->id)
                        ->where('product_id', $product->id)
                        ->firstOrFail();

                    $preparedItems[] = [
                        'product' => $product,
                        'product_unit' => $productUnit,
                        'unit_name' => $unitName,
                        'quantity' => $itemSpec['qty'],
                        'base_quantity' => $baseQty,
                        'unit_price' => $unitPrice,
                        'unit_cost_snapshot' => $balance->average_cost,
                        'line_total' => $lineTotal,
                    ];
                }

                $total = Money::sub($subtotal, $saleSpec['discount'], 2);

                $sale = Sale::query()->create([
                    'business_id' => $business->id,
                    'branch_id' => $mainBranch->id,
                    'user_id' => $saleSpec['user']->id,
                    'cash_session_id' => $saleSpec['cash_session']?->id,
                    'sale_number' => $saleSpec['number'],
                    'sale_date' => $saleSpec['date'],
                    'customer_name' => $saleSpec['customer'],
                    'subtotal' => $subtotal,
                    'discount' => $saleSpec['discount'],
                    'tax' => '0.00',
                    'total' => $total,
                    'currency_code' => 'NIO',
                    'payment_status' => Sale::PAYMENT_PAID,
                    'status' => Sale::STATUS_CONFIRMED,
                    'idempotency_key' => (string) Str::uuid(),
                    'notes' => null,
                ]);

                foreach ($preparedItems as $item) {
                    SaleItem::query()->create([
                        'sale_id' => $sale->id,
                        'product_id' => $item['product']->id,
                        'product_unit_id' => $item['product_unit']?->id,
                        'product_name_snapshot' => $item['product']->name,
                        'sku_snapshot' => $item['product']->sku,
                        'unit_name_snapshot' => $item['unit_name'],
                        'quantity' => $item['quantity'],
                        'base_quantity' => $item['base_quantity'],
                        'unit_price' => $item['unit_price'],
                        'unit_cost_snapshot' => $item['unit_cost_snapshot'],
                        'discount' => '0.00',
                        'tax' => '0.00',
                        'line_total' => $item['line_total'],
                    ]);

                    $this->recordInventoryMovement(
                        business: $business,
                        branch: $mainBranch,
                        product: $item['product'],
                        user: $saleSpec['user'],
                        movementType: StockMovement::TYPE_SALE_CONFIRMED,
                        documentType: Sale::class,
                        documentId: $sale->id,
                        documentNumber: $sale->sale_number,
                        quantityIn: '0.0000',
                        quantityOut: $item['base_quantity'],
                        unitCost: $item['unit_cost_snapshot'],
                        movementDate: $saleSpec['date'],
                        notes: 'Salida por venta POS '.$sale->sale_number,
                        recalculateWeightedAverage: false,
                    );
                }

                foreach ($saleSpec['payments'] as $paymentSpec) {
                    $paymentAmount = $paymentSpec['amount'] ?? $total;
                    $received = $paymentSpec['received'];
                    $change = ($received !== null && Money::compare($received, $paymentAmount, 2) > 0)
                        ? Money::sub($received, $paymentAmount, 2)
                        : '0.00';

                    SalePayment::query()->create([
                        'sale_id' => $sale->id,
                        'method' => $paymentSpec['method'],
                        'amount' => $paymentAmount,
                        'amount_received' => $received,
                        'change_amount' => $change,
                        'reference' => $paymentSpec['ref'],
                        'paid_at' => $saleSpec['date'],
                    ]);

                    if ($saleSpec['cash_session'] !== null && $paymentSpec['method'] === SalePayment::METHOD_CASH) {
                        CashMovement::query()->create([
                            'cash_session_id' => $saleSpec['cash_session']->id,
                            'business_id' => $business->id,
                            'branch_id' => $mainBranch->id,
                            'user_id' => $saleSpec['user']->id,
                            'type' => CashMovement::TYPE_SALE,
                            'amount' => $paymentAmount,
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'reason' => 'Venta en efectivo '.$sale->sale_number,
                            'created_at' => $saleSpec['date'],
                        ]);

                        $expectedCash = Money::add($expectedCash, $paymentAmount, 2);
                    }
                }
            }

            // Minor petty cash outflow in active cash session
            $pettyCashOut = '120.00';
            CashMovement::query()->create([
                'cash_session_id' => $openCashSession->id,
                'business_id' => $business->id,
                'branch_id' => $mainBranch->id,
                'user_id' => $vendedor->id,
                'type' => CashMovement::TYPE_OUT,
                'amount' => $pettyCashOut,
                'reference_type' => null,
                'reference_id' => null,
                'reason' => 'Compra de bolsas de hielo para enfriador',
                'created_at' => now()->setTime(10, 30, 0),
            ]);

            $expectedCash = Money::sub($expectedCash, $pettyCashOut, 2);
            $openCashSession->update(['expected_amount' => $expectedCash]);

            AuditLogger::record('business.seeded', $business, null, [
                'branches' => 2,
                'products' => count($products),
                'suppliers' => 3,
                'sales' => count($salesSpecs),
                'purchases' => 2,
            ], $admin);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createUserWithRole(array $attributes, string $role): User
    {
        $user = User::query()->create($attributes);
        $user->assignRole($role);

        return $user;
    }

    private function recordInventoryMovement(
        Business $business,
        Branch $branch,
        Product $product,
        User $user,
        string $movementType,
        string $documentType,
        ?int $documentId,
        string $documentNumber,
        string $quantityIn,
        string $quantityOut,
        string $unitCost,
        CarbonInterface $movementDate,
        string $notes,
        bool $recalculateWeightedAverage,
    ): void {
        $balance = StockBalance::query()->firstOrCreate(
            [
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'product_id' => $product->id,
            ],
            [
                'quantity' => '0.0000',
                'reserved_quantity' => '0.0000',
                'average_cost' => $unitCost,
            ]
        );

        $balanceBefore = $balance->quantity;
        $balanceAfter = Money::sub(Money::add($balanceBefore, $quantityIn, 4), $quantityOut, 4);

        $newAverageCost = $balance->average_cost;
        if ($recalculateWeightedAverage && Money::compare($quantityIn, '0', 4) > 0 && Money::compare($balanceAfter, '0', 4) > 0) {
            $oldValue = Money::mul($balanceBefore, $balance->average_cost, 6);
            $inValue = Money::mul($quantityIn, $unitCost, 6);
            $newAverageCost = Money::div(Money::add($oldValue, $inValue, 6), $balanceAfter, 4);
        }

        $balance->update([
            'quantity' => $balanceAfter,
            'average_cost' => $newAverageCost,
        ]);

        if ($recalculateWeightedAverage) {
            $product->update(['purchase_cost' => $newAverageCost]);
        }

        $movement = StockMovement::query()->create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'movement_type' => $movementType,
            'document_type' => $documentType,
            'document_id' => $documentId,
            'document_number' => $documentNumber,
            'quantity_in' => $quantityIn,
            'quantity_out' => $quantityOut,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'unit_cost' => $unitCost,
            'user_id' => $user->id,
            'notes' => $notes,
            'created_at' => $movementDate,
        ]);

        $movedQty = Money::compare($quantityIn, '0', 4) > 0 ? $quantityIn : $quantityOut;
        $totalCost = Money::mul($movedQty, $unitCost, 2);

        Kardex::query()->create([
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'stock_movement_id' => $movement->id,
            'movement_date' => $movementDate,
            'movement_type' => $movementType,
            'document_reference' => $documentNumber,
            'quantity_in' => $quantityIn,
            'quantity_out' => $quantityOut,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'unit_cost' => $unitCost,
            'total_cost' => $totalCost,
            'user_id' => $user->id,
            'notes' => $notes,
            'created_at' => $movementDate,
        ]);
    }
}
