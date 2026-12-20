<x-split :eyebrow="$block->text('eyebrow')" :title="$block->text('title')" :text="$block->text('text')"
    :image="$block->media('image')" :side="$block->get('side') === 'end' ? 'end' : 'start'"
    :href="\App\Pages\PageLinks::url($block->get('link'))" :link-label="$block->string('link_label')" />
