<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Ingredient;
use App\Services\Inventory\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class IngredientController extends Controller
{
    public function index()
    {
        $ingredients = Ingredient::orderBy('name', 'asc')->get();
        $lowStock = $ingredients->filter(fn ($i) => $i->is_active && (float) $i->stock_quantity <= (float) $i->min_stock_level)->values();

        return view('admin.inventory.ingredients.index', compact('ingredients', 'lowStock'));
    }

    public function store(Request $request, StockLedger $ledger)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string',
            'stock_quantity' => 'required|numeric|min:0',
            'min_stock_level' => 'required|numeric|min:0',
            'cost_per_unit' => 'required|numeric|min:0',
            'is_alcohol' => 'nullable|boolean',
            'bottle_size_ml' => 'nullable|numeric|min:0',
        ]);

        $opening = (float) $validated['stock_quantity'];
        $validated['stock_quantity'] = 0; // the stock is written through the ledger, so the history starts with it
        $validated['is_alcohol'] = $request->boolean('is_alcohol');
        if (!$validated['is_alcohol']) {
            $validated['bottle_size_ml'] = null;
        }

        DB::transaction(function () use ($validated, $opening, $ledger) {
            $ingredient = Ingredient::create($validated);
            $ledger->open($ingredient, $opening);
        });

        return redirect()->back()->with('success', 'Ingredient added successfully.');
    }

    public function update(Request $request, Ingredient $ingredient, StockLedger $ledger)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string',
            'stock_quantity' => 'required|numeric',
            'stock_was' => 'nullable|numeric', // what the form showed when it was opened
            'min_stock_level' => 'required|numeric|min:0',
            'cost_per_unit' => 'required|numeric|min:0',
            'is_alcohol' => 'nullable|boolean',
            'bottle_size_ml' => 'nullable|numeric|min:0',
        ]);

        // Orders may have used stock while the form was open: an untouched field must not put it back.
        $counted = (float) $validated['stock_quantity'];
        $stockChanged = ! isset($validated['stock_was']) || round($counted - (float) $validated['stock_was'], 3) != 0;
        if ($stockChanged && $counted < 0) {
            return redirect()->back()->with('error', 'Stock cannot be less than zero.');
        }
        unset($validated['stock_quantity'], $validated['stock_was']); // changed through the ledger below, so it is recorded
        $validated['is_alcohol'] = $request->boolean('is_alcohol');
        if (!$validated['is_alcohol']) {
            $validated['bottle_size_ml'] = null;
        }

        DB::transaction(function () use ($ingredient, $validated, $counted, $stockChanged, $ledger) {
            $ingredient->update($validated);
            if ($stockChanged) {
                $ledger->count($ingredient, $counted, 'Changed on the ingredient form');
            }
        });

        return redirect()->back()->with('success', 'Ingredient updated successfully.');
    }

    public function destroy(Ingredient $ingredient)
    {
        $ingredient->delete();
        return redirect()->back()->with('success', 'Ingredient deleted successfully.');
    }

    public function stockIn(Request $request, Ingredient $ingredient, StockLedger $ledger)
    {
        $validated = $request->validate([
            'quantity' => 'required|numeric|min:0.001|max:999999',
            'note' => 'nullable|string|max:255',
        ]);

        $ledger->stockIn($ingredient, (float) $validated['quantity'], $validated['note'] ?? null);
        ActivityLog::record('stock added', 'Ingredient', $ingredient->id, $ingredient->name, array_filter([
            'quantity' => ['old' => null, 'new' => (float) $validated['quantity'].' '.$ingredient->unit],
            'note' => isset($validated['note']) ? ['old' => null, 'new' => $validated['note']] : null,
        ]));

        return redirect()->back()->with('success', "Stock added to {$ingredient->name}.");
    }

    public function wastage(Request $request, Ingredient $ingredient, StockLedger $ledger)
    {
        $validated = $request->validate([
            'quantity' => 'required|numeric|min:0.001|max:999999',
            'note' => 'required|string|max:255',
        ]);

        try {
            $ledger->wastage($ingredient, (float) $validated['quantity'], $validated['note']);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', "Wastage recorded for {$ingredient->name}.");
    }

    public function count(Request $request, Ingredient $ingredient, StockLedger $ledger)
    {
        $validated = $request->validate([
            'quantity' => 'required|numeric|min:0|max:999999',
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $adjustment = $ledger->count($ingredient, (float) $validated['quantity'], $validated['note'] ?? null);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $message = $adjustment
            ? "Count saved for {$ingredient->name}. Difference of {$adjustment->quantity} recorded."
            : "Count matches the stock of {$ingredient->name}. Nothing changed.";

        return redirect()->back()->with('success', $message);
    }

    public function history(Ingredient $ingredient, StockLedger $ledger)
    {
        $summary = $ledger->summary($ingredient);
        $rows = $ledger->history($ingredient)->reverse()->values();

        return view('admin.inventory.ingredients.history', compact('ingredient', 'summary', 'rows'));
    }
}
