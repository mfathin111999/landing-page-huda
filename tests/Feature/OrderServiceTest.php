<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Group;
use App\Models\Store;
use App\Models\Product;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $store;
    protected $product;
    protected $orderService;

    protected function setUp(): void
    {
        parent::setUp();

        // Create roles
        Role::create(['name' => 'superadmin']);
        Role::create(['name' => 'owner']);

        // Create test user
        $this->user = User::factory()->create();
        $this->user->assignRole('owner');

        // Create group
        $group = Group::create([
            'name' => 'Test Group',
            'user_id' => $this->user->id,
        ]);

        // Create store
        $this->store = Store::create([
            'name' => 'Test Store',
            'group_id' => $group->id,
        ]);

        // Create product
        $this->product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-SKU-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 100,
            'store_id' => $this->store->id,
        ]);

        $this->orderService = new OrderService();
    }

    #[Test]
    public function test_order_creation_deducts_stock_automatically()
    {
        $initialQuantity = $this->product->quantity;

        $orderData = [
            'code' => 'ORD-001',
            'sku' => 'TEST-SKU-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'quantity' => 10,
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'total' => 150000,
            'date_ordered' => now(),
            'date_finished' => now(),
            'store_id' => $this->store->id,
            'batch' => 1,
        ];

        $order = $this->orderService->createOrderWithStockDeduction($orderData);

        $this->assertDatabaseHas('orders', [
            'code' => 'ORD-001',
        ]);

        // Check stock was deducted
        $this->product->refresh();
        $this->assertEquals($initialQuantity - 10, $this->product->quantity);

        // Check transaction was created
        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product->id,
            'type' => 'out',
            'quantity' => 10,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
        ]);
    }

    #[Test]
    public function test_order_creation_without_matching_product_does_not_deduct_stock()
    {
        $orderData = [
            'code' => 'ORD-002',
            'sku' => 'NON-EXISTENT-SKU',
            'sku_ref' => 'REF-002',
            'variant' => 'Default',
            'quantity' => 10,
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'total' => 150000,
            'date_ordered' => now(),
            'date_finished' => now(),
            'store_id' => $this->store->id,
            'batch' => 1,
        ];

        $order = $this->orderService->createOrderWithStockDeduction($orderData);

        $this->assertDatabaseHas('orders', [
            'code' => 'ORD-002',
        ]);

        // Product quantity should remain unchanged
        $this->product->refresh();
        $this->assertEquals(100, $this->product->quantity);

        // No transaction should be created
        $this->assertDatabaseMissing('transactions', [
            'reference_id' => $order->id,
        ]);
    }

    #[Test]
    public function test_order_with_insufficient_stock_does_not_create_transaction()
    {
        $orderData = [
            'code' => 'ORD-003',
            'sku' => 'TEST-SKU-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'quantity' => 150, // More than available
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'total' => 2250000,
            'date_ordered' => now(),
            'date_finished' => now(),
            'store_id' => $this->store->id,
            'batch' => 1,
        ];

        $order = $this->orderService->createOrderWithStockDeduction($orderData);

        $this->assertDatabaseHas('orders', [
            'code' => 'ORD-003',
        ]);

        // Product quantity should remain unchanged
        $this->product->refresh();
        $this->assertEquals(100, $this->product->quantity);

        // No transaction should be created due to insufficient stock
        $this->assertDatabaseMissing('transactions', [
            'reference_id' => $order->id,
        ]);
    }

    #[Test]
    public function test_batch_create_orders()
    {
        $ordersData = [
            [
                'code' => 'BATCH-001',
                'sku' => 'TEST-SKU-001',
                'sku_ref' => 'REF-001',
                'variant' => 'Default',
                'quantity' => 5,
                'city' => 'Jakarta',
                'province' => 'DKI Jakarta',
                'total' => 75000,
                'date_ordered' => now(),
                'date_finished' => now(),
                'store_id' => $this->store->id,
                'batch' => 1,
            ],
            [
                'code' => 'BATCH-002',
                'sku' => 'TEST-SKU-001',
                'sku_ref' => 'REF-001',
                'variant' => 'Default',
                'quantity' => 3,
                'city' => 'Bandung',
                'province' => 'West Java',
                'total' => 45000,
                'date_ordered' => now(),
                'date_finished' => now(),
                'store_id' => $this->store->id,
                'batch' => 1,
            ],
        ];

        $results = $this->orderService->batchCreateOrders($ordersData);

        $this->assertCount(2, $results['success']);
        $this->assertCount(0, $results['failed']);

        // Check total stock deducted (5 + 3 = 8)
        $this->product->refresh();
        $this->assertEquals(100 - 8, $this->product->quantity);
    }
}
