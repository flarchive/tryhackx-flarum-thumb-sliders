import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import PillPicker, { tagPills } from './PillPicker';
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
      return JSON.parse(this.attrs.stream() || '[]').map(String);
    } catch {
      return [];
    }
  }

  view() {
    return (
      <div className="Form-group">
        <label>{this.attrs.label}</label>
        <div className="helpText">{hasTags() ? this.attrs.help : app.translator.trans('tryhackx-thumb-sliders.admin.no_tags')}</div>
        {this.tags ? (
          <PillPicker items={tagPills(this.tags)} selected={this.chosen()} onchange={(ids) => this.attrs.stream(JSON.stringify(ids.map(Number)))} />
        ) : (
          <LoadingIndicator display="inline" />
        )}
      </div>
    );
  }
}
