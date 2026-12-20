// Builds the country outlines for x-markets-map and the contact page's office map from
// Natural Earth 1:50m (public domain, via world-atlas, ISC). Run: npm run map
//
// Output: resources/data/maps/{name}.json with the SVG size, the Mercator projection
// (scale and translate, so App\Support\MapProjection can place markets with the same
// formula) and one path per country, keyed by its ISO 3166-1 numeric code.
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { feature } from 'topojson-client';
import { presimplify, quantile, simplify } from 'topojson-simplify';
import { geoMercator, geoPath } from 'd3-geo';

const world = presimplify(JSON.parse(readFileSync('node_modules/world-atlas/countries-50m.json', 'utf8')));

const maps = {
  // Markets: the Middle East, East Africa, South and East Asia, around Iraq.
  // keep: the share of points kept (topojson-simplify quantile). 1:50m keeps small markets
  // such as Bahrain that 1:110m drops; simplified, the region is about 26 KB of paths.
  region: { west: 20, east: 125, south: -12, north: 46, width: 1000, digits: 0, keep: 0.1 },
  // Contact page: Iraq and its neighbours, with the office in Baghdad.
  iraq: { west: 37.5, east: 50.5, south: 28.5, north: 38.5, width: 640, digits: 0, keep: 0.5 },
};

const rad = (deg) => (deg * Math.PI) / 180;
const mercatorY = (lat) => Math.log(Math.tan(Math.PI / 4 + rad(lat) / 2));

mkdirSync('resources/data/maps', { recursive: true });

for (const [name, box] of Object.entries(maps)) {
  const topology = simplify(world, quantile(world, box.keep));
  const countries = feature(topology, topology.objects.countries).features;
  const scale = box.width / (rad(box.east) - rad(box.west));
  const translate = [-rad(box.west) * scale, mercatorY(box.north) * scale];
  const height = Math.round((mercatorY(box.north) - mercatorY(box.south)) * scale);

  const projection = geoMercator().scale(scale).translate(translate).clipExtent([[0, 0], [box.width, height]]);
  const path = geoPath(projection).digits(box.digits);

  const paths = {};
  for (const country of countries) {
    const d = path(country);
    // Countries outside the box clip to nothing; ids are missing for a few disputed areas.
    if (!d || !country.id) continue;
    // Drop slivers: a country under a third of a pixel only adds weight.
    if (path.area(country) < 0.3) continue;
    paths[country.id] = d;
  }

  const data = {
    source: 'Natural Earth 1:50m via world-atlas (public domain). Built by scripts/build-map.mjs.',
    width: box.width,
    height,
    scale,
    translate,
    countries: paths,
  };
  writeFileSync(`resources/data/maps/${name}.json`, JSON.stringify(data));
  const kb = (JSON.stringify(paths).length / 1024).toFixed(1);
  console.log(`${name}: ${Object.keys(paths).length} countries, ${box.width}×${height}, ${kb} KB of paths`);
}
