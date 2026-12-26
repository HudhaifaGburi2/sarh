<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * The blocks a content page is built from. Each renders resources/views/blocks/{value}.blade.php;
 * its admin fields are in App\Filament\Resources\Pages\Schemas\BlockSchemas.
 */
enum BlockType: string implements HasIcon, HasLabel
{
    case Hero = 'hero';
    case Statement = 'statement';
    case Showcase = 'showcase';
    case FeaturedGrades = 'featured_grades';
    case FeatureList = 'feature_list';
    case StatRow = 'stat_row';
    case Split = 'split';
    case MarketsMap = 'markets_map';
    case LogoStrip = 'logo_strip';
    case Gallery = 'gallery';
    case SitePhotos = 'site_photos';
    case Faq = 'faq';
    case RichText = 'rich_text';
    case Contact = 'contact';
    case CtaBand = 'cta_band';

    public function getLabel(): string
    {
        return __("pages.blocks.{$this->value}.label");
    }

    public function description(): string
    {
        return __("pages.blocks.{$this->value}.hint");
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Hero => Heroicon::OutlinedFilm,
            self::Statement => Heroicon::OutlinedChatBubbleBottomCenterText,
            self::Showcase => Heroicon::OutlinedRectangleStack,
            self::FeaturedGrades => Heroicon::OutlinedStar,
            self::FeatureList => Heroicon::OutlinedListBullet,
            self::StatRow => Heroicon::OutlinedChartBar,
            self::Split => Heroicon::OutlinedViewColumns,
            self::MarketsMap => Heroicon::OutlinedGlobeAsiaAustralia,
            self::LogoStrip => Heroicon::OutlinedCheckBadge,
            self::Gallery => Heroicon::OutlinedPhoto,
            self::SitePhotos => Heroicon::OutlinedCamera,
            self::Faq => Heroicon::OutlinedQuestionMarkCircle,
            self::RichText => Heroicon::OutlinedDocumentText,
            self::Contact => Heroicon::OutlinedMapPin,
            self::CtaBand => Heroicon::OutlinedMegaphone,
        };
    }

    /**
     * The block's own text fields, translated per locale, for the "EN ✓" status. List fields
     * (items.*.title) are checked in every item.
     *
     * @return list<string>
     */
    public function translatableFields(): array
    {
        return match ($this) {
            self::Hero => ['eyebrow', 'title', 'lead'],
            self::Statement => ['text', 'lead'],
            self::Showcase, self::MarketsMap, self::LogoStrip, self::Gallery, self::SitePhotos, self::Contact => ['title', 'lead'],
            self::FeaturedGrades, self::StatRow => ['title'],
            self::FeatureList => ['eyebrow', 'title', 'items.*.title', 'items.*.text'],
            self::Split => ['eyebrow', 'title', 'text', 'link_label'],
            self::Faq => ['title', 'items.*.question', 'items.*.answer'],
            self::RichText => ['title', 'body'],
            self::CtaBand => ['title', 'text'],
        };
    }
}
