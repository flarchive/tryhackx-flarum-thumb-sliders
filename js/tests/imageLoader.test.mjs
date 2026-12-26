import test from 'node:test';
import assert from 'node:assert/strict';
import createImageLoader, { DEAD_FOR } from '../src/forum/imageLoader.js';

function setup() {
  const made = [];
  const state = { now: 1000, online: true };
  const loader = createImageLoader({
    make: () => {
      const img = {};
      made.push(img);
      return img;
    },
    now: () => state.now,
    online: () => state.online,
  });
  const load = (url, minSize = 0) => {
    const seen = [];
    loader.load(
      url,
      minSize,
      () => seen.push('ok'),
      () => seen.push('fail')
    );
    return seen;
  };

  return { loader, load, made, state };
}

test('a loaded image is not downloaded twice', () => {
  const { load, made } = setup();
  const first = load('/a.webp', 50);
  Object.assign(made[0], { naturalWidth: 300, naturalHeight: 450 }).onload();

  assert.deepEqual(first, ['ok']);
  assert.deepEqual(load('/a.webp', 50), ['ok']);
  assert.equal(made.length, 1);
});

test('an image smaller than the limit is skipped, also from memory', () => {
  const { load, made } = setup();
  const first = load('/icon.png', 50);
  Object.assign(made[0], { naturalWidth: 400, naturalHeight: 20 }).onload();

  assert.deepEqual(first, ['fail']);
  assert.deepEqual(load('/icon.png', 50), ['fail']);
  assert.deepEqual(load('/icon.png', 10), ['ok']);
});

test('a dead address is tried again after a while', () => {
  const { loader, load, made, state } = setup();
  const seen = load('/gone.jpg');
  made[0].onerror();

  assert.deepEqual(seen, ['fail']);
  assert.equal(loader.isDead('/gone.jpg'), true);

  state.now += DEAD_FOR;
  assert.equal(loader.isDead('/gone.jpg'), false);
});

test('a lost connection does not mark images as dead', () => {
  const { loader, load, made, state } = setup();
  state.online = false;
  load('/fine.jpg');
  made[0].onerror();

  assert.equal(loader.isDead('/fine.jpg'), false);
});

test('coming back online forgets the dead ones', () => {
  const { loader, load, made } = setup();
  load('/gone.jpg');
  made[0].onerror();
  loader.forgetDead();

  assert.equal(loader.isDead('/gone.jpg'), false);
});
