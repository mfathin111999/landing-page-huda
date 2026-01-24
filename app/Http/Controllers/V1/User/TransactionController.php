<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Data\TransactionRepository;
use App\Data\ProductRepository;
use App\Data\StoreRepository;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateTransactionRequest;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    protected $repository;

    public function __construct(TransactionRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request, StoreRepository $storeRepository, ProductRepository $productRepository)
    {
        return $request->wantsJson() || $request->ajax()
            ? $this->repository->call($request)
            : view('admin.transaction', [
                'stores' => $storeRepository->list(),
                'products' => $productRepository->list(),
            ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTransactionRequest $request)
    {
        try {
            // Check stock availability for outgoing transactions
            if ($request->type === Transaction::TYPE_OUT) {
                $product = $request->user()->hasRole('superadmin')
                    ? \App\Models\Product::findOrFail($request->product_id)
                    : \App\Models\Product::whereHas('store.group', function ($query) use ($request) {
                        $query->where('groups.user_id', $request->user()->id);
                    })->findOrFail($request->product_id);

                if (!$product->hasSufficientStock($request->quantity)) {
                    return $request->wantsJson() || $request->ajax()
                        ? response()->json([
                            'success' => false,
                            'message' => 'Insufficient stock. Available: ' . $product->quantity
                        ], 422)
                        : redirect()->back()->with('error', 'Insufficient stock. Available: ' . $product->quantity);
                }
            }

            $data = $this->repository->recordTransaction($request->only('store_id', 'product_id', 'type', 'quantity', 'note'));

            return $request->wantsJson() || $request->ajax()
                ? $this->apiResponseSuccess($data)
                : redirect()->route('transaction.index')->with('success', 'Transaction recorded successfully');
        } catch (\Exception $e) {
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 500)
                : redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        $data = $this->repository->getById($id);

        return $request->wantsJson() || $request->ajax()
            ? response()->json($data)
            : view('admin.transaction-detail', compact('data'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTransactionRequest $request, $id)
    {
        try {
            DB::beginTransaction();

            $transaction = $this->repository->getById($id);
            $oldQuantity = $transaction->quantity;
            $oldType = $transaction->type;

            // Revert old transaction effect on product stock
            $product = $transaction->product;
            if ($oldType === Transaction::TYPE_IN) {
                $product->decrementStock($oldQuantity);
            } else {
                $product->incrementStock($oldQuantity);
            }

            // Check stock for new outgoing transaction
            if ($request->type === Transaction::TYPE_OUT) {
                if (!$product->hasSufficientStock($request->quantity)) {
                    DB::rollBack();
                    return $request->wantsJson() || $request->ajax()
                        ? response()->json([
                            'success' => false,
                            'message' => 'Insufficient stock. Available: ' . $product->quantity
                        ], 422)
                        : redirect()->back()->with('error', 'Insufficient stock. Available: ' . $product->quantity);
                }
            }

            // Update transaction
            $this->repository->update($id, $request);

            // Apply new transaction effect
            if ($request->type === Transaction::TYPE_IN) {
                $product->incrementStock($request->quantity);
            } else {
                $product->decrementStock($request->quantity);
            }

            DB::commit();

            return $request->wantsJson() || $request->ajax()
                ? $this->apiResponseSuccess($transaction->fresh())
                : redirect()->route('transaction.index')->with('success', 'Transaction updated successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 500)
                : redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, $id)
    {
        try {
            DB::beginTransaction();

            $transaction = $this->repository->getById($id);
            $product = $transaction->product;

            // Revert transaction effect on product stock
            if ($transaction->type === Transaction::TYPE_IN) {
                $product->decrementStock($transaction->quantity);
            } else {
                $product->incrementStock($transaction->quantity);
            }

            $this->repository->delete($id);

            DB::commit();

            return $request->wantsJson() || $request->ajax()
                ? $this->apiResponseSuccess(null, 'Transaction deleted successfully')
                : redirect()->route('transaction.index')->with('success', 'Transaction deleted successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 500)
                : redirect()->back()->with('error', $e->getMessage());
        }
    }

    /**
     * Get stock summary report
     */
    public function stockSummary(Request $request)
    {
        $summary = $this->repository->getStockSummary($request);

        return $request->wantsJson() || $request->ajax()
            ? response()->json($summary)
            : view('admin.stock-summary', compact('summary'));
    }

    /**
     * Get low stock products
     */
    public function lowStock(Request $request)
    {
        $threshold = $request->input('threshold', 10);
        $storeId = $request->input('store_id');
        
        $products = $this->repository->getLowStockProducts($threshold, $storeId);

        return response()->json($products);
    }
}
