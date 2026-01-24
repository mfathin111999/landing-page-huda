<?php 

namespace App\Data;

use App\Models\Transaction;
use App\Traits\RepositoryTrait;
use Illuminate\Support\Facades\DB;

class TransactionRepository
{
    protected $model;
    use RepositoryTrait;

    public function __construct(Transaction $model)
    {
        $this->model = $model;
    }

    /**
     * Query for DataTables with relationships
     */
    public function query($request)
    {
        return $this->model
            ->select('transactions.*', 'products.name as product_name', 'products.sku', 'stores.name as store_name')
            ->join('products', 'products.id', '=', 'transactions.product_id')
            ->join('stores', 'stores.id', '=', 'transactions.store_id')
            ->when(!$request->user()->hasRole('superadmin'), function ($query) use ($request) {
                $query->whereHas('store.group', function ($q) use ($request) {
                    $q->where('groups.user_id', $request->user()->id);
                });
            })
            ->when($request->filled('store_id'), function ($query) use ($request) {
                $query->where('transactions.store_id', $request->store_id);
            })
            ->when($request->filled('type'), function ($query) use ($request) {
                $query->where('transactions.type', $request->type);
            })
            ->orderBy('transactions.created_at', 'desc');
    }

    /**
     * Record a stock transaction and update product quantity
     */
    public function recordTransaction($data)
    {
        return DB::transaction(function () use ($data) {
            // Create transaction
            $transaction = $this->store($data);

            // Update product quantity
            $product = $transaction->product;
            if ($data['type'] === Transaction::TYPE_IN) {
                $product->increment('quantity', $data['quantity']);
            } else {
                $product->decrement('quantity', $data['quantity']);
            }

            return $transaction;
        });
    }

    /**
     * Get stock summary by product
     */
    public function getStockSummary($request)
    {
        return $this->model
            ->select(
                'product_id',
                'products.name as product_name',
                'products.sku',
                'products.quantity as current_stock',
                DB::raw('SUM(CASE WHEN type = "in" THEN quantity ELSE 0 END) as total_in'),
                DB::raw('SUM(CASE WHEN type = "out" THEN quantity ELSE 0 END) as total_out')
            )
            ->join('products', 'products.id', '=', 'transactions.product_id')
            ->when($request->filled('store_id'), function ($query) use ($request) {
                $query->where('transactions.store_id', $request->store_id);
            })
            ->groupBy('product_id', 'products.name', 'products.sku', 'products.quantity')
            ->get();
    }

    /**
     * Get low stock products
     */
    public function getLowStockProducts($threshold = 10, $storeId = null)
    {
        return DB::table('products')
            ->select('products.*', 'stores.name as store_name')
            ->join('stores', 'stores.id', '=', 'products.store_id')
            ->where('products.quantity', '<=', $threshold)
            ->when($storeId, function ($query) use ($storeId) {
                $query->where('products.store_id', $storeId);
            })
            ->orderBy('products.quantity', 'asc')
            ->get();
    }
}
