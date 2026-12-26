import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import extractText from 'flarum/common/utils/extractText';
import tagButton from './TagButton';
import { loadTags } from '../tags';

const KEY = 'tryhackx-thumb-sliders.fallback_image';
const TAG_KEY = 'tryhackx-thumb-sliders.fallback_tags';
const MAX_SIZE = 5 * 1024 * 1024;
const TYPES = ['image/webp', 'image/jpeg', 'image/png', 'image/gif', 'image/bmp', 'image/avif'];

const t = (key, params) => app.translator.trans('tryhackx-thumb-sliders.admin.fallback.' + key, params);
const url = (name = '') => app.forum.attribute('apiUrl') + '/thumb-sliders/uploads' + (name && '/' + encodeURIComponent(name));
const reason = (error) => error?.response?.error || error?.response?.errors?.[0]?.detail || error?.alert?.content || t('request_failed');

export default class FallbackImageField extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.files = null;
    this.uploading = false;
    this.error = null;
    this.uploaded = false;
    this.tags = [];
    this.tag = null;

    loadTags()
      .then((tags) => (this.tags = tags))
      .catch(() => {})
      .finally(() => m.redraw());

    this.request('GET', url()).then((response) => (this.files = response?.data || []));
  }

  request(method, address, options = {}) {
    this.error = null;

    return app
      .request({ method, url: address, errorHandler: () => {}, ...options })
      .catch((error) => {
        this.error = reason(error);
        throw error;
      })
      .finally(() => m.redraw());
  }

  tagImages() {
    return this.attrs.getSetting(TAG_KEY);
  }

  images() {
    try {
      return JSON.parse(this.tagImages()() || '{}');
    } catch {
      return {};
    }
  }

  chosen() {
    return (this.tag ? this.images()[this.tag] : this.attrs.stream()) || '';
  }

  pick(name) {
    if (!this.tag) return this.attrs.stream(name);

    const { [this.tag]: old, ...images } = this.images();

    this.tagImages()(JSON.stringify(name ? { ...images, [this.tag]: name } : images));
  }

  targets() {
    const images = this.images();
    const target = (tag, name, color, marked) => tagButton({ name, color, marked, chosen: this.tag === tag, onclick: () => (this.tag = tag) });

    return (
      <div className="ThumbSliders-tags" role="group" aria-label={extractText(t('for'))}>
        {target(null, t('everywhere'), null, !!this.attrs.stream())}
        {this.tags.map((tag) => target(tag.id(), tag.name(), tag.color(), !!images[tag.id()]))}
      </div>
    );
  }

  view() {
    const chosen = this.chosen();

    return (
      <div className="Form-group ThumbSliders-fallback">
        <label>{this.attrs.label}</label>
        <div className="helpText">{t('help')}</div>
        {this.tags.length > 0 && this.targets()}
        <div className="ThumbSliders-fallback-upload">
          <Button className="Button" icon="fas fa-upload" loading={this.uploading} onclick={() => this.choose()}>
            {t('upload_button')}
          </Button>
          {this.uploaded && <span role="status">{t('save_to_use')}</span>}
        </div>
        {this.error && (
          <div className="ThumbSliders-fallback-error" role="alert">
            {this.error}
          </div>
        )}
        {!chosen && !!this.files?.length && <div className="helpText">{t('none_selected')}</div>}
        {this.files ? (
          <div className="ThumbSliders-fallback-files">
            {this.files.map((file) => (
              <div key={file.filename} className={'ThumbSliders-fallback-file' + (file.filename === chosen ? ' is-chosen' : '')}>
                <button
                  type="button"
                  className="ThumbSliders-fallback-image"
                  title={file.filename}
                  aria-label={file.filename}
                  aria-pressed={file.filename === chosen ? 'true' : 'false'}
                  onclick={() => this.pick(file.filename === chosen ? '' : file.filename)}
                >
                  <img src={file.url} alt="" loading="lazy" />
                </button>
                <button
                  type="button"
                  className="ThumbSliders-fallback-delete"
                  aria-label={extractText(t('delete', { file: file.filename }))}
                  onclick={() => this.delete(file.filename)}
                >
                  <Icon name="fas fa-times" />
                </button>
              </div>
            ))}
          </div>
        ) : (
          !this.error && <LoadingIndicator display="inline" />
        )}
      </div>
    );
  }

  choose() {
    const input = document.createElement('input');

    input.type = 'file';
    input.accept = TYPES.join(',');
    input.addEventListener('change', () => input.files[0] && this.upload(input.files[0]));
    input.click();
  }

  upload(file) {
    if (file.size > MAX_SIZE) {
      this.error = t('too_large', { max: MAX_SIZE / 1024 / 1024 });
      m.redraw();
      return;
    }

    const body = new FormData();

    body.append('file', file);
    this.uploading = true;

    this.request('POST', url(), { body, serialize: (raw) => raw })
      .then((saved) => {
        this.files = [saved, ...(this.files || [])];
        this.uploaded = true;
        this.pick(saved.filename);
      })
      .catch(() => {})
      .finally(() => {
        this.uploading = false;
        m.redraw();
      });
  }

  delete(name) {
    if (!confirm(extractText(t('confirm_delete')))) return;

    this.request('DELETE', url(name))
      .then(() => {
        this.files = this.files.filter((file) => file.filename !== name);

        const without = (json) => JSON.stringify(Object.fromEntries(Object.entries(JSON.parse(json || '{}')).filter(([, file]) => file !== name)));

        if (app.data.settings[KEY] === name) app.data.settings[KEY] = '';
        if (this.attrs.stream() === name) this.attrs.stream('');
        if ((app.data.settings[TAG_KEY] || '').includes(name)) app.data.settings[TAG_KEY] = without(app.data.settings[TAG_KEY]);
        if ((this.tagImages()() || '').includes(name)) this.tagImages()(without(this.tagImages()()));
      })
      .catch(() => {});
  }
}
