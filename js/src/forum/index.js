import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import DiscussionControls from 'flarum/forum/utils/DiscussionControls';
import DiscussionListItem from 'flarum/forum/components/DiscussionListItem';
import Button from 'flarum/common/components/Button';
import ChooseThumbModal from './components/ChooseThumbModal';
import ThumbSlider from './components/ThumbSlider';
import installDiscussionListLayout, { ownRow, phone } from './discussionListLayout';
import installPosterView, { posters } from './posterView';

const setting = (name) => app.forum.attribute('thumbSliders' + name);

const tagsOf = (discussion) => ((discussion.tags && discussion.tags()) || []).filter(Boolean);

const inTags = (discussion, ids) => tagsOf(discussion).some((tag) => ids.includes(Number(tag.id())));

function tile(discussion) {
  const tags = tagsOf(discussion);
  const tag = tags.find((tag) => tag.isPrimary && tag.isPrimary()) || tags[0];

  return { tile: { color: tag && tag.color(), icon: tag && tag.icon(), letter: [...(discussion.title() || '?')][0].toUpperCase() } };
}

function fallbackFor(discussion) {
  const mode = setting('FallbackMode') || 'none';
  const images = setting('TagImages') || {};
  const tag = tagsOf(discussion).findLast((tag) => images[tag.id()]);
  const url = tag ? images[tag.id()] : mode === 'custom' && setting('FallbackImageUrl');

  if (url) return { url };
  if (mode === 'default') return {};

  return mode === 'tag' || posters() ? tile(discussion) : null;
}

function searchImage(url) {
  return (
    <img
      className="ThumbSlider-search"
      src={url}
      alt=""
      loading="lazy"
      onerror={(e) => {
        e.redraw = false;
        e.target.style.display = 'none';
      }}
    />
  );
}

function motion() {
  const chosen = setting(phone() ? 'MotionMobile' : 'MotionDesktop') || 'always';

  return posters() && chosen === 'always' ? 'hover' : chosen;
}

app.initializers.add('tryhackx-thumb-sliders', () => {
  installDiscussionListLayout();
  installPosterView();

  extend(DiscussionListItem.prototype, 'contentItems', function (items) {
    if (setting('Enabled') === false) return;

    const discussion = this.attrs.discussion;
    const shown = setting('Tags') || [];
    const wanted = !shown.length || inTags(discussion, shown);
    const images = (wanted && discussion.attribute('thumbImages')) || [];

    if (!ownRow(this)) {
      if (setting('Search') && images.length) items.add('thumbSearch', searchImage(images[0]), 110);

      return;
    }

    const fallback = wanted || posters() ? fallbackFor(discussion) : null;

    if (!images.length && !fallback) return;

    const blurred = setting('BlurredTags') || [];

    items.add(
      'thumbSlider',
      [
        <ThumbSlider
          key={images.join('\n')}
          images={images}
          checked={!!discussion.attribute('thumbsChecked')}
          speed={setting('AutoplaySpeed') || 1200}
          minSize={setting('MinImageSize') || 0}
          motion={motion}
          fallback={fallback}
          blurred={blurred.length > 0 && inTags(discussion, blurred)}
          style={{
            '--thumb-width': (setting('SliderWidth') || 150) + 'px',
            '--thumb-width-phone': (setting('PhoneWidth') || 56) + 'px',
            '--thumb-ratio': (setting('Ratio') || '2:3').replace(':', ' / '),
          }}
        />,
      ],
      110
    );
  });

  extend(DiscussionControls, 'moderationControls', (items, discussion) => {
    if (!(discussion.attribute('thumbChoices') || []).length) return;

    items.add(
      'thumbnail',
      <Button icon="fas fa-image" onclick={() => app.modal.show(ChooseThumbModal, { discussion })}>
        {app.translator.trans('tryhackx-thumb-sliders.forum.choose.button')}
      </Button>
    );
  });
});
