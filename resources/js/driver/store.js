// The phone's small memory (localStorage). A full phone or a private window refuses it with an
// error; the app must go on without it.

export const read = (key) => {
  try {
    return localStorage.getItem(key);
  } catch {
    return null;
  }
};

export const write = (key, value) => {
  try {
    localStorage.setItem(key, value);
  } catch {
    remove(key); // nothing is better than what was true before
  }
};

export const remove = (key) => {
  try {
    localStorage.removeItem(key);
  } catch { /* there is nothing to remove */ }
};
