<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Support\Locales;
use App\Support\ShareLinks;
use Illuminate\Http\Request;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Symfony\Component\HttpFoundation\Response;

/**
 * /m/{hash}: a catalogue photo behind a short link, for WhatsApp messages. Link-preview
 * bots get a small page with Open Graph tags (the 1200 × 630 rendition), so the chat shows
 * a card; people are sent straight to the large WebP. Only photos of published records.
 */
class MediaShareController extends Controller
{
    private const PREVIEW_BOTS = '/WhatsApp|facebookexternalhit|Facebot|Twitterbot|TelegramBot|Slackbot|LinkedInBot|Discordbot|SkypeUriPreview|Pinterest|redditbot|Applebot|bingbot|Googlebot|Viber|Iframely|Embedly/i';

    public function __invoke(Request $request, string $hash): Response
    {
        $id = ShareLinks::decode($hash);
        $media = $id ? Media::query()->whereIn('collection_name', ['hero', 'gallery'])->find($id) : null;
        $owner = $media?->model;

        if (! $media instanceof Media || ! ($owner instanceof Product || $owner instanceof ProductCategory) || ! $this->isPublic($owner)) {
            abort(404);
        }

        $locale = in_array($request->query('lang'), LaravelLocalization::getSupportedLanguagesKeys(), true) ? (string) $request->query('lang') : Locales::SOURCE;
        $large = $media->lightboxImage();

        if (! preg_match(self::PREVIEW_BOTS, (string) $request->userAgent())) {
            return redirect()->away($large['src'], 302)->header('Cache-Control', 'public, max-age=3600');
        }

        app()->setLocale($locale);
        $product = $owner instanceof Product ? $owner : null;
        $name = $owner->localized('name', $locale)->text;

        return response()->view('share.media', [
            'title' => __('quote.share.title', ['name' => $name]),
            'description' => $product ? implode(Locales::listSeparator($locale), $product->keySpecLines($locale)) : $media->caption($locale),
            'image' => $media->hasGeneratedConversion('og') ? $media->getUrl('og') : $large['src'],
            'imageSize' => $media->hasGeneratedConversion('og') ? [1200, 630] : [$large['width'], $large['height']],
            'alt' => $media->alt($locale) ?: $name,
            'pageUrl' => $owner->publicUrl($locale),
            'locale' => $locale,
        ])->header('Cache-Control', 'public, max-age=3600');
    }

    private function isPublic(Product|ProductCategory $owner): bool
    {
        return $owner instanceof Product
            ? Product::query()->published()->whereKey($owner->getKey())->exists()
            : (bool) $owner->is_published;
    }
}
