import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import DiscussionList from 'flarum/forum/components/DiscussionList';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import IndexPage from 'flarum/forum/components/IndexPage';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import Tooltip from 'flarum/common/components/Tooltip';
import classList from 'flarum/common/utils/classList';

const KEY = 'tryhackx.discussionListView';
const PLACED = ['author', 'main', 'stats', 'thumbSlider'];

let choice = null;

try {
  choice = localStorage.getItem(KEY);
} catch {}

function choose(view) {
  choice = view;

  try {
    localStorage.setItem(KEY, view);
  } catch {}
}

function available() {
  return (
    ['choice', 'default'].includes(app.forum.attribute('thumbSlidersPosterView')) &&
    app.forum.attribute('thumbSlidersEnabled') !== false &&
    app.current.matches(IndexPage) &&
    !app.search.state.params().q
  );
}

export function posters() {
  if (!available()) return false;
  if (choice) return choice === 'posters';

  const tag = app.currentTag && app.currentTag();

  return (
    app.forum.attribute('thumbSlidersPosterView') === 'default' ||
    (!!tag && (app.forum.attribute('thumbSlidersPosterTags') || []).includes(Number(tag.id())))
  );
}

function isCard(item) {
  return item.attrs.params === app.discussions.getParams() && posters();
}

function card(item) {
  if (!isCard(item)) return null;

  const discussion = item.attrs.discussion;
  const href = app.route.discussion(discussion, item.getJumpTo());
  const contentItems = item.contentItems();
  const infoItems = item.infoItems();
  const take = (list, key) => (list.has(key) ? list.get(key) : null);
  const thumb = take(contentItems, 'thumbSlider');

  PLACED.forEach((key) => contentItems.has(key) && contentItems.remove(key));

  return (
    <div
      className={classList('DiscussionListItem-content Slidable-content PosterCard', { unread: discussion.isUnread(), read: discussion.isRead() })}
    >
      <Link href={href} className="PosterCard-image" tabindex="-1" aria-hidden="true">
        {thumb}
      </Link>
      {item.badgesView()}
      <Link href={href} className="PosterCard-main">
        <h2 className="DiscussionListItem-title PosterCard-title" title={discussion.title()}>
          {discussion.title()}
        </h2>
      </Link>
      <div className="PosterCard-meta">
        {take(infoItems, 'rating')}
        {take(infoItems, 'discussion-views')}
        {item.statsItems().toArray()}
      </div>
      {contentItems.toArray()}
    </div>
  );
}

export default function installPosterView() {
  window.tryhackxDLL.card = card;

  extend(IndexPage.prototype, 'viewItems', function (items) {
    if (!available()) return;

    const on = posters();
    const label = app.translator.trans('tryhackx-thumb-sliders.forum.view.' + (on ? 'list' : 'posters'), {}, true);

    items.add(
      'posterView',
      <Tooltip text={label}>
        <Button
          className="Button Button--icon"
          icon={on ? 'fas fa-list' : 'fas fa-th-large'}
          aria-label={label}
          onclick={() => choose(on ? 'list' : 'posters')}
        />
      </Tooltip>,
      -10
    );
  });

  extend(DiscussionList.prototype, 'view', function (vnode) {
    if (this.attrs.state !== app.discussions || !posters()) return;

    const list = vnode.children.find((child) => child && child.tag === 'ul');

    if (!list) return;

    vnode.attrs.className += ' DiscussionList--posters';

    // New keys make Mithril build the rows anew when the view changes.
    list.children.forEach((page) => page.children.forEach((row) => (row.key = 'poster-' + row.key)));
  });

  override(DiscussionListItem.prototype, 'isSlidableEnabled', function (original) {
    return !isCard(this) && original();
  });
}
