import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import tagButton from './TagButton';
import { hasTags, loadTags } from '../tags';

export default class TagsField extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.tags = null;

    loadTags()
      .then((tags) => (this.tags = tags))
      .catch(() => (this.tags = []))
      .finally(() => m.redraw());
  }

  chosen() {
    try {
      return JSON.parse(this.attrs.stream() || '[]').map(Number);
    } catch {
      return [];
    }
  }

  toggle(id) {
    const chosen = this.chosen();

    this.attrs.stream(JSON.stringify(chosen.includes(id) ? chosen.filter((other) => other !== id) : [...chosen, id]));
  }

  view() {
    const chosen = this.chosen();

    return (
      <div className="Form-group">
        <label>{this.attrs.label}</label>
        <div className="helpText">{hasTags() ? this.attrs.help : app.translator.trans('tryhackx-thumb-sliders.admin.no_tags')}</div>
        {this.tags ? (
          <div className="ThumbSliders-tags">
            {this.tags.map((tag) => {
              const id = Number(tag.id());

              return tagButton({ name: tag.name(), color: tag.color(), chosen: chosen.includes(id), onclick: () => this.toggle(id) });
            })}
          </div>
        ) : (
          <LoadingIndicator display="inline" />
        )}
      </div>
    );
  }
}
