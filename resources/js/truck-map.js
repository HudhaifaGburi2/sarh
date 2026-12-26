// Transport › Truck map in the admin (App\Filament\Pages\TruckMap). The borders are ours; the
// pictures under them come from config sarh.map_tiles and may be missing.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import '../css/truck-map.css';
import borders from '../data/maps/trucks.json';

/** Iraq and the roads to its neighbours, until there are trucks to look at. */
const START = [[29, 34], [38, 49]];
/** Where a country's name stands while the map has no pictures. */
const NAMES = { IQ: [33.2, 43], IR: [33, 51.5], TR: [39, 35.5], SY: [35, 38.6], JO: [31.1, 36.8], SA: [26, 43], KW: [29.35, 47.6], LB: [33.9, 35.9], AE: [23.6, 54], AZ: [40.4, 47.7], AM: [40.3, 44.9], EG: [27.5, 30] };
const CREDIT = '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>';

const line = (tag, text, more = {}) => Object.assign(document.createElement(tag), { textContent: text, ...more });

function popup(truck, texts) {
  const box = document.createElement('div');
  box.style.display = 'contents';
  box.append(line('strong', truck.driver || truck.id), line('span', `${truck.status} · ${truck.to}`), line('span', truck.plate, { dir: 'ltr' }));
  if (truck.late) box.append(line('span', truck.late, { className: 'truck-map__late' }));
  box.append(line('span', truck.seen), line('a', texts.open, { href: truck.url }));
  return box;
}

function start(place) {
  const texts = JSON.parse(place.dataset.texts);
  const map = L.map(place, { zoomControl: false, maxBounds: [[5, 15], [50, 75]], minZoom: 4 }).fitBounds(START);
  L.control.zoom({ zoomInTitle: texts.in, zoomOutTitle: texts.out }).addTo(map);
  map.attributionControl.setPrefix(false);
  L.geoJSON(borders, { interactive: false, style: { className: 'truck-map__country', fillOpacity: 1 } }).addTo(map);

  const name = new Intl.DisplayNames(document.documentElement.lang, { type: 'region' });
  Object.entries(NAMES).forEach(([code, at]) => {
    L.marker(at, { interactive: false, keyboard: false, icon: L.divIcon({ className: 'truck-map__name-of', html: name.of(code), iconSize: [0, 0] }) }).addTo(map);
  });

  if (place.dataset.tiles) {
    L.tileLayer(place.dataset.tiles, { maxZoom: 18, attribution: CREDIT }).addTo(map).on('tileload', () => place.classList.add('has-pictures'));
  }

  // The factories stand still, below the trucks.
  JSON.parse(place.dataset.factories || '[]').forEach((factory) => {
    const box = document.createElement('div');
    box.style.display = 'contents';
    box.append(line('strong', factory.name), line('span', factory.products), line('a', texts.factory, { href: factory.url }));
    L.marker(factory.at, { title: factory.name, zIndexOffset: -1000, icon: L.divIcon({ className: 'truck-map__factory' }) }).addTo(map).bindPopup(box);
  });

  const pins = new Map();
  const draw = (trucks) => {
    const seen = trucks.filter(({ at }) => at);
    pins.forEach((pin, id) => { if (!seen.some((truck) => truck.id === id)) { pin.remove(); pins.delete(id); } });
    seen.forEach((truck) => {
      const pin = pins.get(truck.id) ?? L.marker(truck.at, { title: truck.driver || truck.id, icon: L.divIcon({ className: 'truck-map__pin' }) }).addTo(map).bindPopup('');
      pins.set(truck.id, pin);
      pin.setLatLng(truck.at).setPopupContent(popup(truck, texts));
      pin.getElement().toggleAttribute('data-late', !!truck.late);
      pin.getElement().dataset.pin = truck.id;
    });
    return seen;
  };

  const seen = draw(JSON.parse(place.dataset.trucks));
  if (seen.length) map.fitBounds(seen.map(({ at }) => at), { padding: [60, 60], maxZoom: 7 });

  window.addEventListener('trucks', ({ detail }) => draw(detail.trucks));
  document.addEventListener('click', ({ target }) => {
    const pin = pins.get(target.closest('[data-show]')?.dataset.show);
    if (!pin) return;
    map.setView(pin.getLatLng(), Math.max(map.getZoom(), 8));
    pin.openPopup();
    place.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  });
}

const place = document.getElementById('truck-map');
if (place) start(place);
