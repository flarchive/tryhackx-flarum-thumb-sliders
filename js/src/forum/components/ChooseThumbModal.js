import app from 'flarum/forum/app';
import Modal from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import extractText from 'flarum/common/utils/extractText';

const NONE = 'none';
const t = (key, params) => app.translator.trans('tryhackx-thumb-sliders.forum.choose.' + key, params);

export default class ChooseThumbModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);
    this.saved = this.attrs.discussion.attribute('thumbChoice') || null;
    this.choice = this.saved;
    this.loading = false;
  }

  className() {
    return 'ChooseThumbModal Modal--medium';
  }

  title() {
    return t('title');
  }

  content() {
    return (
      <div className="Modal-body">
        <p className="helpText">{t('help')}</p>
        <div className="ChooseThumb-options">
          {this.option(null, <Icon name="fas fa-magic" />, t('automatic'))}
          {this.attrs.discussion
            .attribute('thumbChoices')
            .map((url, i) => this.option(url, <img src={url} alt="" loading="lazy" />, t('image', { number: i + 1 })))}
          {this.option(NONE, <Icon name="fas fa-ban" />, t('none'))}
        </div>
        <Button className="Button Button--primary" loading={this.loading} disabled={this.choice === this.saved} onclick={() => this.save()}>
          {t('save')}
        </Button>
      </div>
    );
  }

  option(value, picture, label) {
    const chosen = this.choice === value;

    return (
      <button
        type="button"
        className={classList('ChooseThumb-option', { 'is-chosen': chosen })}
        aria-pressed={chosen ? 'true' : 'false'}
        aria-label={extractText(label)}
        onclick={() => (this.choice = value)}
      >
        <span className="ChooseThumb-picture">{picture}</span>
        <span className="ChooseThumb-label">{label}</span>
      </button>
    );
  }

  save() {
    this.loading = true;

    this.attrs.discussion
      .save({ thumbChoice: this.choice })
      .then(() => this.hide())
      .catch(() => {})
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
