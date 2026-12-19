{{-- One line of an add-on's recipe. $i: row number, $line: AddonIngredient or null for an empty row. --}}
<tr>
    <td>
        <select name="addons[{{ $i }}][addon]" class="form-select" required>
            <option value="">Select Add-on</option>
            @foreach($addons as $key => $name)
            <option value="{{ $key }}" @selected($line?->addon_key === $key)>{{ $name }}</option>
            @endforeach
        </select>
    </td>
    <td>
        <select name="addons[{{ $i }}][ingredient_id]" class="form-select" required>
            <option value="">Select Ingredient</option>
            @foreach($ingredients as $ing)
            <option value="{{ $ing->id }}" @selected($line?->ingredient_id === $ing->id)>{{ $ing->name }} ({{ $ing->unit }})</option>
            @endforeach
        </select>
    </td>
    <td><input type="number" step="0.001" min="0.001" name="addons[{{ $i }}][quantity]" class="form-control" value="{{ $line?->quantity }}" required></td>
    <td class="text-end"><button type="button" class="btn btn-outline-danger btn-sm" onclick="removeRow(this)" title="Remove"><i class="fas fa-trash"></i></button></td>
</tr>
