<?php
namespace App\Http\Controllers;

use App\Http\Requests\SaveItemRequest;
use App\Models\Category;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Repositories\ItemRepository;
use App\Services\Menu\ItemCsv;
use App\Services\Menu\ItemDuplicator;
use App\Services\Menu\MenuSorter;
use App\Traits\ImageHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ItemController extends Controller {
    use ImageHandler;
    protected $repo;
    public function __construct(ItemRepository $repo) { $this->repo = $repo; }

    public function index() {
        $items = Item::with(['category.parent', 'variants', 'extras', 'images', 'modifierGroups'])->ordered()->get();
        $categories = Category::with('parent')->ordered()->get();
        $modifierGroups = ModifierGroup::ordered()->get();
        return view("admin.items.index", compact("items", "categories", "modifierGroups"));
    }

    public function store(SaveItemRequest $request) {
        $data = $request->safe()->except('image');
        if ($request->hasFile('image')) {
            list($data['image'], $data['thumbnail']) = $this->processItemImage($request->file('image'));
        }
        $this->repo->create($data);
        return $this->saved($request, "Item added successfully");
    }

    public function update(SaveItemRequest $request, $id) {
        $data = $request->safe()->except('image');
        $item = Item::findOrFail($id);

        if ($request->hasFile('image')) {
            list($imagePath, $thumbPath) = $this->processItemImage($request->file('image'), 'items', $item->image);
            // Also delete old thumbnail if exists
            if($item->thumbnail) \Illuminate\Support\Facades\Storage::disk('public')->delete($item->thumbnail);

            $data['image'] = $imagePath;
            $data['thumbnail'] = $thumbPath;
        }

        $this->repo->update($id, $data);
        return $this->saved($request, "Item updated successfully");
    }

    public function destroy($id) {
        $this->repo->delete($id);
        return redirect()->back()->with("success", "Item deleted successfully");
    }

    /** "Sold out" switch in the list. */
    public function availability(Request $request, $id) {
        $data = $request->validate(['is_available' => 'required|boolean']);
        $item = Item::findOrFail($id);
        $item->update(['is_available' => (int) $data['is_available']]);

        return response()->json(['status' => true, 'is_available' => (bool) $item->is_available]);
    }

    /** Switch several items on or off together. */
    public function bulk(Request $request) {
        $data = $request->validate([
            'action' => 'required|in:enable,disable',
            'ids' => 'required|array|max:2000',
            'ids.*' => 'integer',
        ]);
        $on = $data['action'] === 'enable' ? 1 : 0;

        $changed = DB::transaction(function () use ($data, $on) {
            // One by one, so each change lands in the activity log
            $items = Item::whereIn('id', $data['ids'])->where('is_available', '!=', $on)->get();
            $items->each->update(['is_available' => $on]);
            return $items->count();
        });

        return $this->saved($request, $changed.' '.($changed === 1 ? 'item' : 'items').($on ? ' made available' : ' marked sold out'));
    }

    public function reorder(Request $request, MenuSorter $sorter) {
        $data = $request->validate(['ids' => 'required|array|max:5000', 'ids.*' => 'integer']);
        $sorter->save(Item::class, $data['ids']);

        return response()->json(['status' => true]);
    }

    public function duplicate(Request $request, $id, ItemDuplicator $duplicator) {
        $copy = $duplicator->duplicate(Item::with(['variants', 'extras', 'images'])->findOrFail($id));

        return $this->saved($request, "Copied as \"{$copy->name}\". It is marked sold out until you switch it on.");
    }

    public function export(ItemCsv $csv) {
        $items = Item::with(['category', 'variants', 'extras'])->ordered()->get();

        return response()->streamDownload(function () use ($csv, $items) {
            $out = fopen('php://output', 'w');
            $csv->write($out, $items);
            fclose($out);
        }, 'menu-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function sampleCsv() {
        $headers = array_values(array_diff(ItemCsv::COLUMNS, ['id']));
        return response()->streamDownload(function() use ($headers) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $headers);
            fputcsv($file, ['Burgers', 'Premium Cheese Burger', 'Delicious burger with extra cheese', 'Regular', '99.00', '120.00', '50', '10', '1', 'veg', 'bestseller|spicy', '15', 'kitchen', '', '', '0', '', 'Large:149|Double Patty:189', 'Extra Cheese:20|Bacon:40']);
            fputcsv($file, ['Drinks', 'Cola', 'Cold bubbly drink', '500ml', '45.00', '50.00', '100', '20', '1', 'veg', '', '2', 'bar', '11:00', '23:00', '1', '', '', '']);
            fclose($file);
        }, 'sample_items.csv', ['Content-Type' => 'text/csv']);
    }

    public function bulkUpload(Request $request, ItemCsv $csv) {
        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);

        $result = $csv->import($request->file('file')->path());
        $response = redirect()->back()->with('csv_errors', $result['errors']);

        if ($result['created'] + $result['updated'] === 0) {
            return $response->with('error', 'No item was imported.');
        }

        return $response->with('success', "{$result['created']} items added, {$result['updated']} updated.");
    }

    /** The item form saves in the background, so a mistake does not lose what was typed. */
    private function saved(Request $request, string $message) {
        if ($request->expectsJson()) {
            session()->flash('success', $message);
            return response()->json(['status' => true, 'message' => $message]);
        }
        return redirect()->back()->with('success', $message);
    }
}
