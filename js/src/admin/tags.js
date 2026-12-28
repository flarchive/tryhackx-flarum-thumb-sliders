import app from 'flarum/admin/app';

let request = null;

export const hasTags = () => 'flarum-tags' in flarum.extensions;

export function loadTags() {
  request ??= app
    .request({ method: 'GET', url: app.forum.attribute('apiUrl') + '/tags', errorHandler: () => {} })
    .then((payload) => app.store.pushPayload(payload).sort((a, b) => a.name().localeCompare(b.name())));

  return hasTags() ? request : Promise.resolve([]);
}
