<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Tenant;
use Illuminate\Validation\Rule;

class TenantSettingsController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('settings.manage')) { // was: role_id in [1, 2], which breaks when role IDs differ per database
            abort(403, "Unauthorized access. Only Admins can modify store settings.");
        }
        $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();
        if (!$tenant) {
            abort(404, "Tenant not found and no default tenant exists in database.");
        }
        return view('admin.settings.tenant', compact('tenant'));
    }

    public function update(Request $request)
    {
        if (!auth()->user()->can('settings.manage')) { // was: role_id in [1, 2], which breaks when role IDs differ per database
            abort(403, "Unauthorized access. Only Admins can modify store settings.");
        }
        $tenant = app()->bound('tenant') ? app('tenant') : \App\Models\Tenant::first();
        if (!$tenant) {
            abort(404, "Tenant not found and no default tenant exists in database.");
        }

        $request->validate([
            'name' => 'nullable|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'pincode' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:20',
            'whatsapp_number' => 'nullable|string|max:20',
            'gst_number' => ['nullable', 'string', 'max:50', Rule::requiredIf(in_array($request->input('gst_mode'), ['added', 'included'], true))],
            'gst_mode' => ['nullable', Rule::in(array_keys(\App\Services\Orders\Gst::MODES))],
            'gst_rate' => 'nullable|numeric|min:0|max:40',
            'logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'dine_in_enabled' => 'nullable|boolean',
            'takeaway_enabled' => 'nullable|boolean',
            'home_delivery_enabled' => 'nullable|boolean',
            'cash_enabled' => 'nullable|boolean',
            'online_enabled' => 'nullable|boolean',
            'starting_token' => 'nullable|integer|min:1',
            'floor_plans' => 'nullable|array',
            'item_loader' => ['nullable', Rule::in(['random', ...array_keys(Tenant::ITEM_LOADERS)])],
            'item_placeholder' => ['nullable', Rule::in(['random', ...array_keys(Tenant::ITEM_PLACEHOLDERS)])],
        ], ['gst_number.required' => 'Enter your GST number first. Without it a bill cannot charge GST.']);

        $tenantModel = Tenant::find($tenant->id);

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('logos', 'public');
            $tenantModel->logo = '/storage/' . $path;
        }

        $tenantModel->name = $request->name;
        $tenantModel->tagline = $request->tagline;
        $tenantModel->address = $request->address;
        $tenantModel->city = $request->city;
        $tenantModel->state = $request->state;
        $tenantModel->pincode = $request->pincode;
        $tenantModel->phone = $request->phone;
        $tenantModel->whatsapp_number = $request->whatsapp_number;
        $tenantModel->gst_number = $request->gst_number;
        $tenantModel->dine_in_enabled = $request->has('dine_in_enabled');
        $tenantModel->takeaway_enabled = $request->has('takeaway_enabled');
        $tenantModel->home_delivery_enabled = $request->has('home_delivery_enabled');
        $tenantModel->cash_enabled = $request->has('cash_enabled');
        $tenantModel->online_enabled = $request->has('online_enabled');
        $tenantModel->starting_token = $request->starting_token ?? 100;
        foreach (['item_loader', 'item_placeholder', 'gst_mode', 'gst_rate'] as $field) {
            if ($request->filled($field)) {
                $tenantModel->$field = $request->input($field);
            }
        }
        
        $oldFloorPlans = $tenantModel->floor_plans;
        if ($request->has('floor_plans')) {
            $val = $request->floor_plans;
            $parsed = is_string($val) ? json_decode($val, true) : $val;
            if (is_array($parsed)) {
                $filtered = array_values(array_filter($parsed, function($item) {
                    return !empty($item['name']);
                }));
                $tenantModel->floor_plans = empty($filtered) ? null : $filtered;
            } else {
                $tenantModel->floor_plans = null;
            }
        } else {
            $tenantModel->floor_plans = null;
        }
        
        $changes = \App\Models\ActivityLog::changesOf($tenantModel);
        $tenantModel->save();
        if ($changes) {
            \App\Models\ActivityLog::record('updated', 'StoreSettings', $tenantModel->id, $tenantModel->name, $changes);
        }
        app(\App\Services\Tables\FloorPlanTables::class)->apply($oldFloorPlans, $tenantModel->floor_plans);

        return redirect()->back()->with('success', 'Store settings updated successfully!');
    }
}
