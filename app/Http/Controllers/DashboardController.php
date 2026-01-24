<?php

namespace App\Http\Controllers;

use App\Data\DashboardRepository;
use App\Data\StoreRepository;
use App\Data\TransactionRepository;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    protected $repository, $storeRepository, $transactionRepository;

    public function __construct(DashboardRepository $repository, StoreRepository $storeRepository, TransactionRepository $transactionRepository)
    {
        $this->storeRepository = $storeRepository;
        $this->repository = $repository;
        $this->transactionRepository = $transactionRepository;
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $stores = $this->storeRepository->getStoreByUser($request->user()->id, $request);
        $totalOrders = $this->repository->getTotalPriceOrders($request);
        $totalIncome = $this->repository->getTotalPriceIncome($request);
        $totalSellItems = $this->repository->getQuantityOrders($request);

        // dd($request->all());

        $fee = $totalOrders - $totalIncome;
        $totalActualIncome = $totalIncome - 0;

        $totalOrders = number_format($totalOrders, 0, ',', '.');
        $totalIncome = number_format($totalIncome, 0, ',', '.');
        $totalSellItems = number_format($totalSellItems, 0, ',', '.');

        $fee = number_format($fee, 0, ',', '.');
        $totalActualIncome = number_format($totalActualIncome, 0, ',', '.');

        // Get low stock products
        $storeId = $request->filled('store_id') ? $request->store_id : null;
        $lowStockProducts = $this->transactionRepository->getLowStockProducts(10, $storeId);

        return view('dashboard', compact('totalOrders', 'totalIncome', 'totalSellItems', 'fee', 'stores', 'totalActualIncome', 'lowStockProducts'));
    }
}
