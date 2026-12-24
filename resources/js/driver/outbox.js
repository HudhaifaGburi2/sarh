// What the driver did and we have not received yet: steps of the trip and photos of its
// papers. Kept on the phone, also when the app is closed, and removed once we answered
// (docs/adr/0015). When the phone cannot keep it (some private windows) it lives with the page.

const NAME = 'sarh-driver';
const STORE = 'outbox';
const DAY = 864e5;
/** The server takes a time this old at most (App\Support\Origin). */
const FORGET_AFTER = 14 * DAY;

const inMemory = new Map();
let opening;

const open = () => (opening ??= new Promise((resolve, reject) => {
  const request = indexedDB.open(NAME, 1);
  request.onupgradeneeded = () => request.result.createObjectStore(STORE, { keyPath: 'id' });
  request.onsuccess = () => resolve(request.result);
  request.onerror = () => reject(request.error);
}));

/** A phone closes the store of an app that was long in the background: open it again. */
async function begin(mode) {
  try {
    return (await open()).transaction(STORE, mode);
  } catch {
    opening = undefined;
    return (await open()).transaction(STORE, mode);
  }
}

async function run(mode, task) {
  const store = (await begin(mode)).objectStore(STORE);
  return new Promise((resolve, reject) => {
    const request = task(store);
    store.transaction.oncomplete = () => resolve(request.result);
    store.transaction.onerror = () => reject(store.transaction.error);
    store.transaction.onabort = () => reject(store.transaction.error);
  });
}

/** The oldest first: a trip's steps go in the order they happened. */
export async function kept(owner) {
  const items = [...(await run('readonly', (store) => store.getAll()).catch(() => [])), ...inMemory.values()];
  items.filter(({ at }) => Date.now() - Date.parse(at) > FORGET_AFTER).forEach(({ id }) => forget(id));
  return items.filter((item) => item.owner === owner).sort((a, b) => a.order - b.order);
}

export async function keep(item) {
  await run('readwrite', (store) => store.put(item)).catch(() => inMemory.set(item.id, item));
}

export async function forget(id) {
  inMemory.delete(id);
  await run('readwrite', (store) => store.delete(id)).catch(() => {});
}

/**
 * The trip as it will stand once $item has arrived. The server decides; this is only what the
 * screen shows until it has answered. trip.road holds the driver's buttons in their order.
 */
export function ahead(trip, item, texts) {
  const steps = trip.road.map(({ value }) => value);
  const next = (step) => trip.road[steps.indexOf(step) + 1] ?? null;

  if (item.kind === 'paper') {
    if (item.name === 'receipt') return { ...trip, next: null, receipt: null, over: true };
    if (item.name === 'weigh_slip') return { ...trip, weigh_slip: { state: 'unsent', text: texts.slip } };
    const from = trip.status.value === 'assigned' ? ahead(trip, { kind: 'step', name: 'at_loading', at: item.at }, texts) : trip;
    return { ...from, certificate: { state: 'unsent', text: texts.kept }, next: from.next ?? next('at_loading'), can_leave: false };
  }

  if (item.name === 'delivered') return { ...trip, next: null, receipt: null, over: true };

  const stage = trip.stages.findIndex(({ value }) => value === item.name);
  if (stage < 0 || ['now', 'done', 'skipped'].includes(trip.stages[stage].state)) return trip;

  const stages = trip.stages.map((other, index) => {
    if (index === stage) return { ...other, state: 'now', at: item.at, unsent: true };
    if (index > stage) return other;
    return { ...other, state: other.state === 'now' ? 'done' : other.state === 'todo' ? 'skipped' : other.state };
  });
  const paperFirst = item.name === 'at_loading' && trip.needs_certificate && !['optional', 'confirmed', 'sent', 'reading', 'unsent'].includes(trip.certificate?.state);

  return {
    ...trip,
    stages,
    status: { value: item.name, label: stages[stage].label },
    next: paperFirst || item.name === 'arrived' ? null : next(item.name),
    certificate: paperFirst ? { state: 'wanted', text: texts.wanted } : trip.certificate,
    weigh_slip: trip.weigh_slip ?? (item.name === 'at_loading' && trip.needs_certificate ? { state: 'wanted', text: texts.slipWanted } : null),
    receipt: item.name === 'arrived' ? { state: 'wanted' } : trip.receipt,
    can_leave: trip.can_leave && item.name === 'at_loading',
  };
}
