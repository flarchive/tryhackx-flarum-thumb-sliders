import app from 'flarum/admin/app';
import Button from 'flarum/common/components/Button';
import Component from 'flarum/common/Component';
import classList from 'flarum/common/utils/classList';
import extractText from 'flarum/common/utils/extractText';
import isDark from 'flarum/common/utils/isDark';

const FEW = 14;

const t = (key, params) => app.translator.trans('tryhackx-pills.admin.' + key, params);
const plain = (text) =>
  String(text)
    .toLowerCase()
    .normalize('NFD')
    .replace(/\p{M}/gu, '')
    .replace(/ł/g, 'l');

export const groupPills = () =>
  app.store
    .all('groups')
    .filter((group) => group.id() !== '2')
    .map((group) => ({ id: group.id(), name: group.namePlural() || group.nameSingular(), icon: group.icon(), color: group.color() }));

export const tagPills = (tags) => tags.map((tag) => ({ id: tag.id(), name: tag.name(), icon: tag.icon(), color: tag.color() }));

export default class PillPicker extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.open = false;
    this.query = '';
  }

  view() {
    const { items, selected, toolbar } = this.attrs;
    const many = items.length > FEW;

    return (
      <div className={classList('PillPicker', { 'PillPicker--many': many, 'is-open': this.open })}>
        {(toolbar || many) && this.toolbar(many)}
        <div className="PillPicker-pills">{this.shown(many).map((item) => this.pill(item, selected.includes(item.id)))}</div>
      </div>
    );
  }

  shown(many) {
    const { items, selected } = this.attrs;

    if (!many) return items;
    if (!this.open) return items.filter(({ id, marked }) => marked || selected.includes(id));

    return items.filter(({ name }) => plain(name).includes(plain(this.query.trim())));
  }

  toolbar(many) {
    const { items, selected, onchange, toolbar } = this.attrs;

    return (
      <div className="PillPicker-toolbar">
        {many && [
          <Button
            className="Button"
            icon={this.open ? 'fas fa-chevron-up' : 'fas fa-list-check'}
            aria-expanded={this.open ? 'true' : 'false'}
            onclick={() => {
              this.open = !this.open;
              this.query = '';
            }}
          >
            {this.open ? t('close') : t('choose', { count: items.length })}
          </Button>,
          this.open && (
            <input
              className="FormControl PillPicker-search"
              type="search"
              placeholder={extractText(t('search'))}
              aria-label={extractText(t('search'))}
              value={this.query}
              oninput={(e) => (this.query = e.target.value)}
            />
          ),
          onchange && <span className="PillPicker-count">{t('chosen', { count: selected.length })}</span>,
        ]}
        {toolbar && [
          <Button
            className="Button Button--text"
            icon="fas fa-check-double"
            disabled={selected.length === items.length}
            onclick={() => onchange(items.map(({ id }) => id))}
          >
            {t('all')}
          </Button>,
          <Button className="Button Button--text" icon="fas fa-times" disabled={!selected.length} onclick={() => onchange([])}>
            {t('none')}
          </Button>,
        ]}
      </div>
    );
  }

  pill({ id, name, icon, color, marked }, picked) {
    const { selected, onchange, onpick } = this.attrs;
    const style = color ? { borderColor: color, ...(picked ? { backgroundColor: color, color: isDark(color) ? '#fff' : '#000' } : {}) } : {};
    const toggle = () => onchange(picked ? selected.filter((other) => other !== id) : [...selected, id]);

    return (
      <button
        type="button"
        key={String(id)}
        className={classList('PillPicker-pill', { 'is-picked': picked, 'is-marked': marked })}
        style={style}
        aria-pressed={picked ? 'true' : 'false'}
        onclick={onpick ? () => onpick(id) : toggle}
      >
        {icon && <i className={icon} aria-hidden="true" />}
        <span>{name}</span>
        {picked && <i className="fas fa-check" aria-hidden="true" />}
      </button>
    );
  }
}
