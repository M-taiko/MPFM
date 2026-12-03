@can('delete', $asset)
<form method="POST" action="{{ route($resource.'.destroy', $asset) }}" data-confirm="Delete this record? Records with linked assets or history cannot be deleted.">
    @csrf @method('DELETE')<button type="submit" class="abtn danger" aria-label="Delete {{ $asset->name }}">
<i class="fe fe-trash-2">
</i> Delete</button>
</form>
@endcan
