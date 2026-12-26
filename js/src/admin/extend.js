import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import LinkButton from 'flarum/common/components/LinkButton';
import DeadImages from './components/DeadImages';
import { avatarNotice, avatarSetting } from './avatars';

const README = 'https://github.com/TryHackX/flarum-thumb-sliders#support-the-project';

const t = (key) => app.translator.trans('tryhackx-thumb-sliders.admin.' + key);
const tab = (id, icon) => () => ({ id, icon, label: t('tabs.' + id) });
const section = (id, parent) => () => ({ id, tab: parent, label: t('sections.' + id) });
const options = (name, values) => Object.fromEntries(values.map((value) => [value, t(`settings.${name}_${value.replace(':', 'x')}`)]));

const setting =
  (name, section, build = () => ({ type: 'boolean' })) =>
  () => ({
    setting: 'tryhackx-thumb-sliders.' + name,
    section,
    label: t(`settings.${name}_label`),
    help: name === 'fallback_image' ? null : t(`settings.${name}_help`),
    ...build(),
  });

const number = (min, max) => () => ({ type: 'number', min, max });
const select = (name, values) => () => ({ type: 'select', options: options(name, values), default: values[0] });

export default [
  new Extend.Admin()
    .tab(tab('look', 'fas fa-images'), 40)
    .tab(tab('sources', 'fas fa-globe'), 30)
    .tab(tab('fallback', 'fas fa-image'), 20)
    .tab(tab('avatars', 'fas fa-user-circle'), 10)

    .section(section('thumbs', 'look'), 40)
    .section(section('motion', 'look'), 30)
    .section(section('posters', 'look'), 20)
    .section(section('tags', 'look'), 10)
    .section(section('which', 'sources'), 40)
    .section(section('own', 'sources'), 30)
    .section(section('elsewhere', 'sources'), 20)
    .section(section('fallback', 'fallback'), 40)
    .section(section('avatars', 'avatars'), 40)

    .setting(setting('enabled', 'thumbs'))
    .setting(setting('slider_width', 'thumbs', number(50, 400)))
    .setting(setting('phone_width', 'thumbs', number(40, 120)))
    .setting(setting('ratio', 'thumbs', select('ratio', ['2:3', '1:1', '16:9'])))
    .setting(setting('max_images', 'motion', number(1, 20)))
    .setting(setting('autoplay_speed', 'motion', number(1000, 10000)))
    .setting(setting('motion_desktop', 'motion', select('motion', ['always', 'pause', 'hover', 'never'])))
    .setting(setting('motion_mobile', 'motion', select('motion', ['always', 'never'])))
    .setting(setting('poster_view', 'posters', select('poster_view', ['off', 'choice', 'default'])))
    .setting(setting('poster_tags', 'tags', () => ({ type: 'tryhackx-tags' })))
    .setting(setting('tags_enabled', 'tags', () => ({ type: 'tryhackx-tags' })))
    .setting(setting('tags_blurred', 'tags', () => ({ type: 'tryhackx-tags' })))

    .setting(setting('image_sources', 'which', select('image_sources', ['all', 'local', 'list'])))
    .setting(setting('image_domains', 'which', () => ({ type: 'textarea', placeholder: 'i.example.com' })))
    .setting(setting('min_img_size', 'which', number(0, 10000)))
    .setting(setting('max_img_size', 'which', number(1, 10000)))
    .setting(setting('own_thumbs', 'own'))
    .customSetting(() => <DeadImages />, -10, 'own')
    .setting(setting('search_thumb', 'elsewhere'))
    .setting(setting('social_preview', 'elsewhere'))

    .setting(setting('fallback_mode', 'fallback', select('fallback_mode', ['none', 'tag', 'default', 'custom'])))
    .setting(setting('fallback_image', 'fallback', () => ({ type: 'tryhackx-fallback-image' })))

    .customSetting(avatarNotice, 100, 'avatars')
    .setting(avatarSetting('desktop', 'avatars'))
    .setting(avatarSetting('mobile', 'avatars'))

    .customSetting(
      () => (
        <LinkButton className="Button ThumbSliders-support" icon="fas fa-heart" href={README} external={true} target="_blank">
          {t('support')}
        </LinkButton>
      ),
      -10,
      'elsewhere'
    ),
];
