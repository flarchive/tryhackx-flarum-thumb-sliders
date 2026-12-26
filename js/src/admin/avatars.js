// Shared file: identical copy in flarum-thumb-sliders and flarum-topic-rating.
import app from 'flarum/admin/app';
import Icon from 'flarum/common/components/Icon';

export const AVATAR_KEYS = ['tryhackx-avatars.mode_desktop', 'tryhackx-avatars.mode_mobile'];

const MODES = ['show', 'with_image', 'always', 'hide'];
const OFF = ['', '0', 'false', 0, false, null];

const t = (key) => app.translator.trans('tryhackx-avatars.admin.' + key);

function thumbsActive(page) {
  const enabled = JSON.parse(app.data.settings.extensions_enabled || '[]').includes('tryhackx-thumb-sliders');
  const stream = page && page.settings['tryhackx-thumb-sliders.enabled'];
  const value = stream ? stream() : app.data.settings['tryhackx-thumb-sliders.enabled'];

  return enabled && !OFF.includes(value);
}

export function avatarNotice() {
  return thumbsActive(this) ? null : (
    <p className="helpText">
      <Icon name="fas fa-info-circle" /> {t('thumbs_inactive')}
    </p>
  );
}

export function avatarSetting(device, section) {
  return () => ({
    setting: 'tryhackx-avatars.mode_' + device,
    type: 'select',
    section,
    options: Object.fromEntries(MODES.map((mode) => [mode, t('mode_' + mode)])),
    default: 'show',
    label: t('device_' + device),
    help: t('help_' + device),
  });
}
