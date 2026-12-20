@unless ($block->text('text')->isEmpty())
    <x-statement :text="$block->text('text')" :lead="$block->text('lead')" />
@endunless
