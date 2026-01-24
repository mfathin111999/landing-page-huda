# Quick Reference Guide - Transaction & Inventory System

## 🚀 Quick Start

### Run the Application
```bash
# Fresh installation
php artisan migrate:fresh --seed

# Start server
php artisan serve
```

### Run Tests
```bash
# All new feature tests
php artisan test tests/Feature/TransactionTest.php tests/Feature/ProductTest.php tests/Feature/OrderServiceTest.php

# Specific test
php artisan test --filter=TransactionTest
```

---

## 📚 API Reference

### Transaction Endpoints

#### List Transactions
```http
GET /admin/transaction
Authorization: Required (owner|member|superadmin)
```

Query Parameters:
- `store_id` - Filter by store
- `type` - Filter by type (in/out)

#### Create Transaction
```http
POST /admin/transaction
Content-Type: application/json

{
  "store_id": 1,
  "product_id": 1,
  "type": "in",  // or "out"
  "quantity": 50,
  "note": "Stock replenishment"
}
```

Response:
```json
{
  "success": true,
  "data": { ... }
}
```

#### Update Transaction
```http
PUT /admin/transaction/{id}
Content-Type: application/json

{
  "store_id": 1,
  "product_id": 1,
  "type": "in",
  "quantity": 75,
  "note": "Updated quantity"
}
```

#### Delete Transaction
```http
DELETE /admin/transaction/{id}
```
**Note**: Automatically reverts stock quantity

#### Low Stock Alert
```http
GET /admin/transaction/report/low-stock?threshold=10&store_id=1
```

Response:
```json
[
  {
    "id": 1,
    "name": "Product A",
    "sku": "SKU-001",
    "quantity": 5,
    "store_name": "Store 1"
  }
]
```

#### Stock Summary
```http
GET /admin/transaction/report/stock-summary?store_id=1
```

Response:
```json
[
  {
    "product_id": 1,
    "product_name": "Product A",
    "sku": "SKU-001",
    "current_stock": 75,
    "total_in": 150,
    "total_out": 75
  }
]
```

---

## 💻 Code Examples

### Using OrderService

```php
use App\Services\OrderService;

// Inject or resolve
$orderService = app(OrderService::class);

// Create order with auto stock deduction
$order = $orderService->createOrderWithStockDeduction([
    'code' => 'ORD-2025-001',
    'sku' => 'PRODUCT-SKU-123',
    'sku_ref' => 'REF-123',
    'variant' => 'Standard',
    'quantity' => 10,
    'city' => 'Jakarta',
    'province' => 'DKI Jakarta',
    'total' => 150000,
    'date_ordered' => now(),
    'date_finished' => now(),
    'store_id' => 1,
    'batch' => 1,
]);

// Stock automatically deducted if product exists
// Transaction record created with reference to order
```

### Batch Order Processing

```php
$ordersData = [
    ['code' => 'ORD-001', 'sku' => 'SKU-A', 'quantity' => 5, ...],
    ['code' => 'ORD-002', 'sku' => 'SKU-B', 'quantity' => 3, ...],
];

$results = $orderService->batchCreateOrders($ordersData);

echo "Success: " . count($results['success']);
echo "Failed: " . count($results['failed']);
```

### Manual Stock Operations

```php
use App\Models\Product;

$product = Product::find(1);

// Check stock
if ($product->hasSufficientStock(50)) {
    // Deduct stock
    $product->decrementStock(50);
}

// Add stock
$product->incrementStock(100);
```

### Transaction Repository

```php
use App\Data\TransactionRepository;

$repo = app(TransactionRepository::class);

// Record transaction with auto stock update
$transaction = $repo->recordTransaction([
    'store_id' => 1,
    'product_id' => 1,
    'type' => 'in',
    'quantity' => 50,
    'note' => 'Supplier delivery'
]);

// Get low stock products
$lowStock = $repo->getLowStockProducts($threshold = 10, $storeId = 1);

// Get stock summary
$summary = $repo->getStockSummary($request);
```

---

## 🔐 Authorization

All endpoints require authentication and role-based authorization:

| Role | Permissions |
|------|-------------|
| `superadmin` | Full access to all stores |
| `owner` | Access to stores in their groups |
| `member` | Access to stores in their groups |

Example authorization check:
```php
// In Form Request
public function authorize(): bool
{
    if ($this->user()->hasRole('superadmin')) {
        return true;
    }

    $store = Store::whereHas('group', function ($query) {
        $query->where('groups.user_id', $this->user()->id);
    })->where('id', $this->store_id)->first();
    
    return $store ? true : false;
}
```

---

## 🧪 Testing Examples

### Test Transaction Creation
```php
$response = $this->actingAs($user)->postJson(route('transaction.store'), [
    'store_id' => $store->id,
    'product_id' => $product->id,
    'type' => 'in',
    'quantity' => 50,
    'note' => 'Test transaction',
]);

$response->assertStatus(200);
$this->assertDatabaseHas('transactions', [
    'product_id' => $product->id,
    'quantity' => 50,
]);
```

### Test Stock Validation
```php
$product = Product::create([
    'quantity' => 50,
    // ... other fields
]);

$this->assertTrue($product->hasSufficientStock(30));
$this->assertFalse($product->hasSufficientStock(100));
```

---

## 📊 Database Schema

### Transactions Table
```sql
CREATE TABLE transactions (
    id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
    store_id BIGINT UNSIGNED NOT NULL,
    product_id BIGINT UNSIGNED NOT NULL,
    type ENUM('in', 'out') NOT NULL,
    quantity INT UNSIGNED DEFAULT 0,
    note VARCHAR(255) NULL,
    reference_type VARCHAR(64) NULL,
    reference_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    
    FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX (reference_type, reference_id)
);
```

---

## 🐛 Common Issues & Solutions

### Issue: Insufficient Stock Error
**Error**: "Insufficient stock. Available: X"
**Solution**: Check product quantity before creating OUT transaction

### Issue: Unauthorized Access
**Error**: 403 Forbidden
**Solution**: Verify user has access to the store via group membership

### Issue: Transaction Not Updating Stock
**Solution**: Ensure using `TransactionRepository::recordTransaction()` instead of direct model create

### Issue: Tests Failing with Username Error
**Solution**: User factory now includes username field (already fixed)

---

## 📈 Performance Tips

1. **Batch Operations**: Use `OrderService::batchCreateOrders()` for multiple orders
2. **Eager Loading**: Load relationships to avoid N+1 queries
   ```php
   Transaction::with(['product', 'store'])->get();
   ```
3. **Indexing**: Reference columns are indexed for fast polymorphic queries
4. **Server-Side DataTables**: Large datasets handled efficiently

---

## 🔄 Workflow Examples

### Daily Stock Replenishment
1. Supplier delivers products
2. Staff creates IN transaction via UI or API
3. Stock automatically updated
4. Transaction recorded with note

### Order Processing
1. Customer places order (creates Order record)
2. `OrderService::createOrderWithStockDeduction()` called
3. If product exists with matching SKU:
   - Stock auto-deducted
   - OUT transaction created
   - Linked to order via polymorphic relation

### End-of-Day Inventory Check
1. Staff navigates to stock summary report
2. System shows total IN, total OUT, current stock per product
3. Low stock alerts displayed for reordering

---

## 🎯 Best Practices

1. **Always use services** for complex operations (OrderService)
2. **Use repository methods** for data access (TransactionRepository)
3. **Validate before stock operations** (hasSufficientStock)
4. **Wrap in DB transactions** for data integrity
5. **Log important actions** via transaction notes
6. **Check authorization** in Form Requests
7. **Test edge cases** (insufficient stock, unauthorized access)

---

## 📞 Support

For issues or questions:
1. Check [PROJECT_IMPROVEMENTS.md](PROJECT_IMPROVEMENTS.md) for detailed documentation
2. Run tests to verify functionality
3. Review error logs in `storage/logs/laravel.log`

---

**Version**: 1.0.0  
**Last Updated**: December 13, 2025  
**Status**: Production Ready ✅
