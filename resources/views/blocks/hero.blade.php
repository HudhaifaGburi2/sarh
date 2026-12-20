<x-hero.cinematic :eyebrow="$block->text('eyebrow')" :title="$block->text('title')" :lead="$block->text('lead')"
    :image="$block->media('image')" :film="$page->film()" next="after-hero" />
<span id="after-hero" class="block scroll-mt-(--nav-h-compact)"></span>
