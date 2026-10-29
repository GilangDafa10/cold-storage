<details class="kent-invoicing-column-picker" x-on:click.outside="$el.open = false" x-on:keydown.escape.stop="$el.open = false">
    <summary><x-heroicon-o-view-columns aria-hidden="true" />Kolom</summary>
    <div class="kent-invoicing-column-options">
        @foreach($columnOptions as $key => $label)
            <label><input type="checkbox" x-model="columns['{{ $key }}']" /><span>{{ $label }}</span></label>
        @endforeach
    </div>
</details>
