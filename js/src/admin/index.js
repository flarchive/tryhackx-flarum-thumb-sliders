import app from 'flarum/admin/app';
import { extend } from 'flarum/common/extend';
import FormGroup from 'flarum/common/components/FormGroup';
import FallbackImageField from './components/FallbackImageField';
import TagsField from './components/TagsField';
import { AVATAR_KEYS } from './avatars';

export { default as extend } from './extend';

app.initializers.add('tryhackx-thumb-sliders', () => {
  AVATAR_KEYS.forEach((key) => (app.data.settings[key] ??= 'show'));

  extend(FormGroup.prototype, 'customFieldComponents', (items) => {
    items.add('tryhackx-fallback-image', (attrs) => <FallbackImageField {...attrs} />);
    items.add('tryhackx-tags', (attrs) => <TagsField {...attrs} />);
  });
});
