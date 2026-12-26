export const DEAD_FOR = 5 * 60 * 1000;

export default function createImageLoader({ make = () => new Image(), now = Date.now, online = () => navigator.onLine !== false } = {}) {
  const loaded = new Map();
  const dead = new Map();

  return {
    isDead(url) {
      const at = dead.get(url);

      if (at === undefined) return false;
      if (now() - at < DEAD_FOR) return true;

      dead.delete(url);

      return false;
    },

    load(url, minSize, ok, fail) {
      const check = (size) => (size < minSize ? fail() : ok());

      if (loaded.has(url)) return check(loaded.get(url));

      const img = make();

      img.onload = () => {
        loaded.set(url, Math.min(img.naturalWidth, img.naturalHeight));
        check(loaded.get(url));
      };
      img.onerror = () => {
        if (online()) dead.set(url, now());
        fail();
      };
      img.src = url;
    },

    forgetDead() {
      dead.clear();
    },
  };
}
