<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Item;
use App\Models\Category;
use App\Models\Customer;

class ExpressPosController extends Controller
{
    public function index(\App\Repositories\ItemRepository $itemRepository)
    {
        $categories = Category::ordered()->get();
        $items = $itemRepository->getAll()->where('is_available', 1)->where('stock_quantity', '>', 0)->values();
        $topItems = $items->sortByDesc('id')->take(16)->values();

        $customers = Customer::orderBy('name', 'asc')->get();
        
        $activeHappyHour = \App\Models\HappyHour::where('is_active', true)->get()->first(function($hh) {
            return $hh->isActiveNow();
        });

        $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();

        $tables = \App\Models\RestaurantTable::active()->ordered()->get(['name', 'section']);

        return view('admin.pos.express', compact('tables', 'categories', 'customers', 'tenant', 'items', 'topItems', 'activeHappyHour'));
    }
}
