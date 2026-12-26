import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import humanTime from 'flarum/common/utils/humanTime';

const t = (key, params) => app.translator.trans('tryhackx-thumb-sliders.admin.dead.' + key, params);
const url = (path = '') => app.forum.attribute('apiUrl') + '/thumb-sliders/dead' + path;

export default class DeadImages extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.rows = [];
    this.more = false;
    this.loading = false;
    this.failed = false;

    if (this.on()) this.load();
  }

  on() {
    return !['', '0', 'false', undefined, null, false].includes(app.data.settings['tryhackx-thumb-sliders.own_thumbs']);
  }

  load() {
    this.loading = true;
    this.failed = false;

    app
      .request({ method: 'GET', url: url(), params: { offset: this.rows.length }, errorHandler: () => {} })
      .then(({ data, more }) => {
        this.rows.push(...data);
        this.more = more;
      })
      .catch(() => (this.failed = true))
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  check(row) {
    row.checking = true;

    app
      .request({ method: 'POST', url: url('/' + row.post) })
      .then(({ dead }) => {
        row.dead = dead;
        row.checked = true;
      })
      .catch(() => {})
      .finally(() => {
        row.checking = false;
        m.redraw();
      });
  }

  view() {
    if (!this.on()) return <p className="helpText">{t('off')}</p>;

    return (
      <div className="Form-group ThumbSliders-dead">
        <label>{t('title')}</label>
        <div className="helpText">{t('help')}</div>
        {this.rows.length > 0 && (
          <ul className="ThumbSliders-dead-list">
            {this.rows.map((row) => (
              <li key={row.post}>
                <a href={row.url} target="_blank" rel="noopener">
                  {row.title}
                </a>
                <span className="helpText">
                  {row.dead ? t('count', { count: row.dead }) : t('alive')} {row.dead > 0 && row.since ? humanTime(row.since) : null}
                </span>
                <Button className="Button" loading={row.checking} disabled={!row.dead || row.checked} onclick={() => this.check(row)}>
                  {t(row.checked && row.dead ? 'still_dead' : 'check')}
                </Button>
              </li>
            ))}
          </ul>
        )}
        {this.failed && <div className="ThumbSliders-fallback-error">{t('failed')}</div>}
        {this.loading ? <LoadingIndicator display="inline" /> : !this.rows.length && !this.failed && <p>{t('empty')}</p>}
        {this.more && !this.loading && (
          <Button className="Button" onclick={() => this.load()}>
            {t('more')}
          </Button>
        )}
      </div>
    );
  }
}
