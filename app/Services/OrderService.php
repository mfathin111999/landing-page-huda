<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Create order and automatically deduct stock if product exists
     */
    public function createOrderWithStockDeduction(array $orderData)
    {
        return DB::transaction(function () use ($orderData) {
            // Create the order
            $order = Order::create($orderData);

            // Try to find matching product by SKU and store
            if (!empty($orderData['sku']) && !empty($orderData['store_id'])) {
                $product = Product::where('sku', $orderData['sku'])
                    ->where('store_id', $orderData['store_id'])
                    ->first();

                // If product exists, deduct stock and create transaction
                if ($product && $product->hasSufficientStock($orderData['quantity'])) {
                    // Deduct stock
                    $product->decrementStock($orderData['quantity']);

                    // Record transaction
                    Transaction::create([
                        'store_id' => $orderData['store_id'],
                        'product_id' => $product->id,
                        'type' => Transaction::TYPE_OUT,
                        'quantity' => $orderData['quantity'],
                        'note' => 'Auto stock out from order: ' . $orderData['code'],
                        'reference_type' => Order::class,
                        'reference_id' => $order->id,
                    ]);
                }
            }

            return $order;
        });
    }

    /**
     * Batch create orders with stock deduction
     */
    public function batchCreateOrders(array $ordersData)
    {
        $results = [
            'success' => [],
            'failed' => [],
            'stock_warnings' => [],
        ];

        foreach ($ordersData as $orderData) {
            try {
                $order = $this->createOrderWithStockDeduction($orderData);
                $results['success'][] = $order;
            } catch (\Exception $e) {
                $results['failed'][] = [
                    'data' => $orderData,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * Check products that will have low stock after orders
     */
    public function checkLowStockAfterOrders($threshold = 10)
    {
        return Product::whereRaw('quantity - (
            SELECT COALESCE(SUM(quantity), 0)
            FROM orders
            WHERE orders.sku = products.sku
            AND orders.store_id = products.store_id
            AND orders.date_ordered >= CURDATE()
        ) <= ?', [$threshold])->get();
    }
}
