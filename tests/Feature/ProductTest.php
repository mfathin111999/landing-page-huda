<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Group;
use App\Models\Store;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $store;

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
    }

    #[Test]
    public function test_can_create_product()
    {
        $response = $this->actingAs($this->user)->postJson(route('product.store'), [
            'name' => 'New Product',
            'sku' => 'PROD-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Standard',
            'price_cost' => 5000,
            'price_selling' => 7500,
            'quantity' => 50,
            'store_id' => $this->store->id,
        ]);

        $response->assertStatus(200);
        
        $this->assertDatabaseHas('products', [
            'name' => 'New Product',
            'sku' => 'PROD-001',
            'quantity' => 50,
        ]);
    }

    #[Test]
    public function test_product_has_sufficient_stock_method()
    {
        $product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 100,
            'store_id' => $this->store->id,
        ]);

        $this->assertTrue($product->hasSufficientStock(50));
        $this->assertTrue($product->hasSufficientStock(100));
        $this->assertFalse($product->hasSufficientStock(101));
    }

    #[Test]
    public function test_product_can_increment_stock()
    {
        $product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 100,
            'store_id' => $this->store->id,
        ]);

        $initialQuantity = $product->quantity;
        $product->incrementStock(25);
        
        $product->refresh();
        $this->assertEquals($initialQuantity + 25, $product->quantity);
    }

    #[Test]
    public function test_product_can_decrement_stock()
    {
        $product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 100,
            'store_id' => $this->store->id,
        ]);

        $initialQuantity = $product->quantity;
        $product->decrementStock(25);
        
        $product->refresh();
        $this->assertEquals($initialQuantity - 25, $product->quantity);
    }

    #[Test]
    public function test_product_cannot_decrement_below_zero()
    {
        $product = Product::create([
            'name' => 'Test Product',
            'sku' => 'TEST-001',
            'sku_ref' => 'REF-001',
            'variant' => 'Default',
            'price_cost' => 10000,
            'price_selling' => 15000,
            'quantity' => 50,
            'store_id' => $this->store->id,
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Insufficient stock');
        
        $product->decrementStock(100);
    }

    #[Test]
    public function test_product_requires_valid_data()
    {
        $response = $this->actingAs($this->user)->postJson(route('product.store'), [
            'store_id' => $this->store->id,
            // Missing required fields
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['name', 'sku', 'sku_ref', 'variant']);
    }

    #[Test]
    public function test_unauthorized_user_cannot_create_product_for_other_store()
    {
        // Create another user with different group
        $otherUser = User::factory()->create();
        $otherUser->assignRole('owner');
        
        $otherGroup = Group::create([
            'name' => 'Other Group',
            'user_id' => $otherUser->id,
        ]);
        
        $otherStore = Store::create([
            'name' => 'Other Store',
            'group_id' => $otherGroup->id,
        ]);

        $response = $this->actingAs($this->user)->postJson(route('product.store'), [
            'name' => 'Unauthorized Product',
            'sku' => 'UNAUTH-001',
            'sku_ref' => 'REF-UNAUTH',
            'variant' => 'Default',
            'price_cost' => 5000,
            'price_selling' => 7500,
            'quantity' => 50,
            'store_id' => $otherStore->id, // Different user's store
        ]);

        $response->assertStatus(403);
    }
}
