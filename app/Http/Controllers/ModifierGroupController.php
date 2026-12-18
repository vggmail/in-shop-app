<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveModifierGroupRequest;
use App\Models\Item;
use App\Models\ModifierGroup;
use App\Services\Menu\MenuSorter;
use App\Services\Menu\OptionSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModifierGroupController extends Controller
{
    public function __construct(private OptionSync $options)
    {
    }

    public function index()
    {
        $groups = ModifierGroup::with(['options', 'items:id,name'])->ordered()->get();
        $items = Item::with('category')->ordered()->get(['id', 'name', 'category_id']);

        return view('admin.modifier-groups.index', compact('groups', 'items'));
    }

    public function store(SaveModifierGroupRequest $request)
    {
        return $this->save($request, new ModifierGroup(), 'Add-on group created.');
    }

    public function update(SaveModifierGroupRequest $request, $id)
    {
        return $this->save($request, ModifierGroup::findOrFail($id), 'Add-on group updated.');
    }

    private function save(SaveModifierGroupRequest $request, ModifierGroup $group, string $message)
    {
        $data = $request->validated();

        DB::transaction(function () use ($group, $data) {
            $group->fill(['name' => $data['name'], 'min_select' => $data['min_select'], 'max_select' => $data['max_select'] ?? null])->save();
            $this->options->sync($group->options(), $data['options']);
            $group->items()->sync($data['item_ids']);
        });

        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['status' => true, 'message' => $message]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function reorder(Request $request, MenuSorter $sorter)
    {
        $data = $request->validate(['ids' => 'required|array|max:5000', 'ids.*' => 'integer']);
        $sorter->save(ModifierGroup::class, $data['ids']);

        return response()->json(['status' => true]);
    }

    /** Soft delete: the group leaves every item, old orders keep their add-ons. */
    public function destroy($id)
    {
        ModifierGroup::findOrFail($id)->delete();

        return redirect()->back()->with('success', 'Add-on group deleted.');
    }
}
