<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Group;
use App\Models\Store;
use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TransactionTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $store;
    protected $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Create roles
        Role::create(['name' => 'superadmin']);
        Role::create(['name' => 'owner']);
        Role::create(['name' => 'member']);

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
            'sku' => 'TEST-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 100,
            'store_id' => $this->store->id,
        ]);
    }

    #[Test]
    public function test_can_create_incoming_transaction()
    {
        $initialQuantity = $this->product->quantity;

        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => 50,
            'note' => 'Stock replenishment',
        ]);

        $response->assertStatus(200);
        
        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => 50,
        ]);

        // Check product quantity increased
        $this->product->refresh();
        $this->assertEquals($initialQuantity + 50, $this->product->quantity);
    }

    #[Test]
    public function test_can_create_outgoing_transaction()
    {
        $initialQuantity = $this->product->quantity;

        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'out',
            'quantity' => 30,
            'note' => 'Stock sold',
        ]);

        $response->assertStatus(200);
        
        $this->assertDatabaseHas('transactions', [
            'product_id' => $this->product->id,
            'type' => 'out',
            'quantity' => 30,
        ]);

        // Check product quantity decreased
        $this->product->refresh();
        $this->assertEquals($initialQuantity - 30, $this->product->quantity);
    }

    #[Test]
    public function test_cannot_create_outgoing_transaction_with_insufficient_stock()
    {
        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'out',
            'quantity' => 150, // More than available (100)
            'note' => 'Stock sold',
        ]);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
    }

    #[Test]
    public function test_can_update_transaction()
    {
        $transaction = Transaction::create([
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => 20,
            'note' => 'Initial stock',
        ]);

        $this->product->increment('quantity', 20);
        $initialQuantity = $this->product->quantity;

        $response = $this->actingAs($this->user)->putJson(route('transaction.update', $transaction->id), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => 30, // Changed from 20 to 30
            'note' => 'Updated stock',
        ]);

        $response->assertStatus(200);

        // Check quantity updated correctly (revert 20, add 30 = +10 net)
        $this->product->refresh();
        $this->assertEquals($initialQuantity - 20 + 30, $this->product->quantity);
    }

    #[Test]
    public function test_can_delete_transaction()
    {
        $transaction = Transaction::create([
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => 20,
            'note' => 'Stock to be deleted',
        ]);

        $this->product->increment('quantity', 20);
        $initialQuantity = $this->product->quantity;

        $response = $this->actingAs($this->user)->deleteJson(route('transaction.destroy', $transaction->id));

        $response->assertStatus(200);

        $this->assertDatabaseMissing('transactions', [
            'id' => $transaction->id,
        ]);

        // Check quantity reverted
        $this->product->refresh();
        $this->assertEquals($initialQuantity - 20, $this->product->quantity);
    }

    #[Test]
    public function test_can_get_low_stock_products()
    {
        // Create low stock product
        $lowStockProduct = Product::create([
            'name' => 'Low Stock Product',
            'sku' => 'LOW-001',
            'sku_ref' => 'REF-LOW',
            'variant' => 'Default',
            'price_cost' => 5000,
            'price_selling' => 7000,
            'quantity' => 5, // Low stock
            'store_id' => $this->store->id,
        ]);

        $response = $this->actingAs($this->user)->getJson(route('transaction.low-stock', [
            'threshold' => 10,
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1);
        $response->assertJsonFragment([
            'sku' => 'LOW-001',
        ]);
    }

    #[Test]
    public function test_transaction_requires_valid_data()
    {
        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            // Missing required fields
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['product_id', 'type', 'quantity']);
    }

    #[Test]
    public function test_transaction_type_must_be_in_or_out()
    {
        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'invalid',
            'quantity' => 10,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['type']);
    }

    #[Test]
    public function test_quantity_must_be_positive()
    {
        $response = $this->actingAs($this->user)->postJson(route('transaction.store'), [
            'store_id' => $this->store->id,
            'product_id' => $this->product->id,
            'type' => 'in',
            'quantity' => -5,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['quantity']);
    }
}
