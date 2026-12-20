<?php

namespace App\Support;

/**
 * A map built by scripts/build-map.mjs (resources/data/maps/{name}.json): the country
 * outlines, and the Mercator projection that placed them, so a market's latitude and
 * longitude land on the same spot in the SVG.
 */
final class MapProjection
{
    /** @var array<string, self> */
    private static array $loaded = [];

    /**
     * @param  array{0: float, 1: float}  $translate
     * @param  array<string, string>  $countries  ISO numeric code => SVG path
     */
    private function __construct(
        public readonly int $width,
        public readonly int $height,
        private readonly float $scale,
        private readonly array $translate,
        private readonly array $countries,
    ) {}

    public static function load(string $name): self
    {
        return self::$loaded[$name] ??= (function () use ($name): self {
            /** @var array{width: int, height: int, scale: float, translate: array{0: float, 1: float}, countries: array<string, string>} $data */
            $data = json_decode((string) file_get_contents(resource_path("data/maps/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);

            return new self($data['width'], $data['height'], $data['scale'], $data['translate'], $data['countries']);
        })();
    }

    /**
     * The point in SVG units, or null when it falls outside the map.
     *
     * @return array{0: float, 1: float}|null
     */
    public function project(float $latitude, float $longitude): ?array
    {
        $x = deg2rad($longitude) * $this->scale + $this->translate[0];
        $y = -log(tan(M_PI / 4 + deg2rad($latitude) / 2)) * $this->scale + $this->translate[1];

        if ($x < 0 || $x > $this->width || $y < 0 || $y > $this->height) {
            return null;
        }

        return [round($x, 1), round($y, 1)];
    }

    /** @return array<string, string> ISO numeric code => SVG path, every country on the map */
    public function paths(): array
    {
        return $this->countries;
    }

    /** The country's outline, or null when it is off the map or too small to draw. */
    public function path(string $alpha3): ?string
    {
        $numeric = Countries::numeric($alpha3);

        return $numeric === null ? null : ($this->countries[$numeric] ?? null);
    }

    /**
     * A curve from one point to another, bowed to the north like a route on a globe.
     *
     * @param  array{0: float, 1: float}  $from
     * @param  array{0: float, 1: float}  $to
     */
    public static function arc(array $from, array $to, float $bow = 0.22): string
    {
        [$x1, $y1] = $from;
        [$x2, $y2] = $to;
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $length = sqrt($dx * $dx + $dy * $dy) ?: 1.0;
        // The normal that points up the map (negative y), so every route bows the same way.
        [$nx, $ny] = [-$dy / $length, $dx / $length];
        if ($ny > 0) {
            [$nx, $ny] = [-$nx, -$ny];
        }
        $cx = round(($x1 + $x2) / 2 + $nx * $length * $bow, 1);
        $cy = round(($y1 + $y2) / 2 + $ny * $length * $bow, 1);

        return "M{$x1} {$y1}Q{$cx} {$cy} {$x2} {$y2}";
    }
}
