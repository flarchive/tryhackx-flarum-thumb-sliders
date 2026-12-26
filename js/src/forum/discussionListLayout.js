// Shared file: identical copy in flarum-thumb-sliders and flarum-topic-rating.
import app from 'flarum/forum/app';
import { override } from 'flarum/common/extend';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import Link from 'flarum/common/components/Link';
import listItems from 'flarum/common/helpers/listItems';
import highlight from 'flarum/common/helpers/highlight';
import classList from 'flarum/common/utils/classList';

const LAYOUT_VERSION = 7;
const PHONE_QUERY = '(max-width: 767.98px)';
const PLACED = ['author', 'main', 'stats', 'thumbSlider'];

export const phone = () => window.matchMedia(PHONE_QUERY).matches;

const wanted = () => app.forum.attribute('thumbSlidersEnabled') !== false || app.forum.attribute('tryhackxTopicRatingListStyleDesktop') !== undefined;

export function ownRow(item) {
  return item.mainView === DiscussionListItem.prototype.mainView;
}

export default function installDiscussionListLayout() {
  let registry = window.tryhackxDLL;
  if (!registry || typeof registry !== 'object') registry = window.tryhackxDLL = {};

  if (registry.installed && registry.version >= LAYOUT_VERSION) return;
  registry.installed = true;
  registry.version = LAYOUT_VERSION;

  window.matchMedia(PHONE_QUERY).addEventListener('change', () => m.redraw());

  override(DiscussionListItem.prototype, 'onbeforeupdate', function (original, vnode) {
    const update = original(vnode);
    return this._tryhackxLastPhone !== undefined && this._tryhackxLastPhone !== phone() ? true : update;
  });

  override(DiscussionListItem.prototype, 'contentView', function (original) {
    const card = registry.card && registry.card(this);

    if (card) return card;
    if (!wanted()) return original();
    if (!ownRow(this)) {
      const row = original();

      if (row?.attrs) row.attrs.className = classList(row.attrs.className, 'has-ThumbSlider');

      return row;
    }

    const isPhone = phone();
    this._tryhackxLastPhone = isPhone;

    const jumpTo = this.getJumpTo();
    const contentItems = this.contentItems();
    const infoItems = this.infoItems();
    const take = (list, key) => (list.has(key) ? list.get(key) : null);

    const thumb = take(contentItems, 'thumbSlider');
    const rating = take(infoItems, 'rating');
    const views = take(infoItems, 'discussion-views');
    const tags = take(infoItems, 'tags');

    const device = isPhone ? 'Mobile' : 'Desktop';
    const avatarMode = app.forum.attribute('tryhackxAvatarMode' + device) || 'show';
    const ratingStyle = app.forum.attribute('tryhackxTopicRatingListStyle' + device) || 'full_meta';
    const ratingAfterTitle = !!rating && /_title$/.test(ratingStyle);

    if (!thumb && !rating && !views && !tags && avatarMode === 'show') return original();

    ['rating', 'discussion-views', 'tags'].forEach((key) => infoItems.has(key) && infoItems.remove(key));
    PLACED.forEach((key) => contentItems.has(key) && contentItems.remove(key));

    const discussion = this.attrs.discussion;
    const href = app.route.discussion(discussion, jumpTo);

    const meta = [];
    if (tags && !isPhone) meta.push(<div className="DiscussionListItem-meta-item DiscussionListItem-meta-item--tags">{tags}</div>);
    if (rating && !ratingAfterTitle) meta.push(<div className="DiscussionListItem-meta-item DiscussionListItem-meta-item--rating">{rating}</div>);
    if (views) meta.push(<div className="DiscussionListItem-meta-item DiscussionListItem-meta-item--views">{views}</div>);
    this.statsItems()
      .toArray()
      .forEach((stat) => meta.push(<div className="DiscussionListItem-meta-item DiscussionListItem-meta-item--stat">{stat}</div>));

    return (
      <div
        className={classList(
          'DiscussionListItem-content',
          'Slidable-content',
          'DiscussionListItem-content--restructured',
          'has-ThumbSlider',
          'DiscussionListItem-content--avatar-' + avatarMode,
          { unread: discussion.isUnread(), read: discussion.isRead() }
        )}
      >
        {thumb ? (
          <Link href={href} className="DiscussionListItem-thumb" tabindex="-1" aria-hidden="true">
            {thumb}
          </Link>
        ) : null}
        {avatarMode === 'hide' ? null : this.authorView()}
        <Link href={href} className="DiscussionListItem-main">
          <h2 className="DiscussionListItem-title">
            {avatarMode === 'show' ? null : this.badgesView()}
            {highlight(discussion.title(), this.highlightRegExp)}
            {rating && ratingAfterTitle ? <span className="DiscussionListItem-titleRating">{rating}</span> : null}
          </h2>
          <ul className="DiscussionListItem-info">{listItems(infoItems.toArray())}</ul>
          {isPhone && tags ? <div className="DiscussionListItem-mobileTags">{tags}</div> : null}
        </Link>
        {contentItems.toArray()}
        <div className="DiscussionListItem-meta">{meta}</div>
      </div>
    );
  });
}
