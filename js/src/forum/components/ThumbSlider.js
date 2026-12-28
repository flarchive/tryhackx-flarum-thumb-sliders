import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import isDark from 'flarum/common/utils/isDark';
import classList from 'flarum/common/utils/classList';
import createImageLoader from '../imageLoader';

const loader = createImageLoader();

window.addEventListener('online', loader.forgetDead);

function still() {
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches || !!(navigator.connection && navigator.connection.saveData);
}

export default class ThumbSlider extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.images = (this.attrs.images || []).filter((url) => !loader.isDead(url));
    this.current = -1;
    this.ready = new Set();
    this.busy = new Set();
    this.failed = new Set();
    this.held = false;
  }

  view() {
    const { checked, blurred, style } = this.attrs;
    const fallback = this.fallback();

    if (!fallback && !this.images.length) return null;

    const state = this.images.length && checked ? 'reserved' : fallback ? 'fallback' : 'probing';

    return (
      <div className={classList('ThumbSlider', 'ThumbSlider--' + state, { 'ThumbSlider--blurred': blurred })} style={style}>
        <div className="ThumbSlider__track">
          {fallback ? <div className="ThumbSlider__item ThumbSlider__item--fallback">{fallback}</div> : null}
          {this.images.map(() => (
            <div className="ThumbSlider__item ThumbSlider__item--slide">
              <img className="ThumbSlider__img" alt="" decoding="async" />
            </div>
          ))}
        </div>
        <span className="ThumbSlider__counter" aria-hidden="true" />
      </div>
    );
  }

  fallback() {
    const { fallback } = this.attrs;

    if (!fallback) return null;
    if (fallback.url) return <img className="ThumbSlider__img" src={fallback.url} alt="" decoding="async" />;
    if (!fallback.tile) return <div className="ThumbSlider__placeholder" />;

    const { color, icon, letter } = fallback.tile;

    return (
      <div
        className={classList('ThumbSlider__tile', color && (isDark(color) ? 'ThumbSlider__tile--onDark' : 'ThumbSlider__tile--onLight'))}
        style={color ? { background: color } : undefined}
      >
        {icon ? <Icon name={icon} /> : <span>{letter}</span>}
      </div>
    );
  }

  onbeforeupdate() {
    return false;
  }

  oncreate(vnode) {
    super.oncreate(vnode);
    this.dom = vnode.dom || null;
    if (!this.dom || !this.images.length) return;

    this.slides = [...this.dom.querySelectorAll('.ThumbSlider__item--slide')];
    this.row = this.dom.closest('.DiscussionListItem-content') || this.dom.parentElement;
    this.hold = (e) => (this.held = e.type === 'mouseenter' || e.type === 'focusin');
    ['mouseenter', 'mouseleave', 'focusin', 'focusout'].forEach((type) => this.row.addEventListener(type, this.hold));

    this.observer = new IntersectionObserver((entries) => entries.forEach((entry) => this.seen(entry.isIntersecting)), {
      rootMargin: '200px 0px',
      threshold: 0.1,
    });
    this.observer.observe(this.row);
  }

  onremove(vnode) {
    super.onremove(vnode);
    clearInterval(this.timer);
    clearTimeout(this.fade);
    if (this.observer) this.observer.disconnect();
    if (this.row) ['mouseenter', 'mouseleave', 'focusin', 'focusout'].forEach((type) => this.row.removeEventListener(type, this.hold));
    this.dom = null;
  }

  seen(visible) {
    clearInterval(this.timer);
    if (!visible) return;
    if (this.current < 0) this.loadAfter(-1);
    if (!still() && this.images.length > 1 && this.attrs.motion() !== 'never') this.timer = setInterval(() => this.moves() && this.next(), this.attrs.speed);
  }

  loadAfter(from) {
    const count = this.images.length;
    for (let step = 1; step <= count; step++) {
      const i = (from + step) % count;
      if (this.busy.has(i)) return;
      if (this.ready.has(i) || this.failed.has(i)) continue;
      this.busy.add(i);
      loader.load(
        this.images[i],
        this.attrs.minSize,
        () => {
          this.busy.delete(i);
          if (!this.dom) return;
          this.ready.add(i);
          this.slides[i].firstChild.src = this.images[i];
          if (this.current < 0) this.show(i);
        },
        () => {
          this.busy.delete(i);
          this.failed.add(i);
          if (!this.dom) return;
          if (this.current >= 0) this.count();
          else if (this.failed.size < this.images.length) this.loadAfter(i);
          else this.giveUp();
        }
      );
      return;
    }
  }

  giveUp() {
    this.dom.classList.remove('ThumbSlider--reserved');
    this.dom.classList.add(this.attrs.fallback ? 'ThumbSlider--fallback' : 'ThumbSlider--probing');
  }

  moves() {
    const motion = this.attrs.motion();

    return !document.hidden && this.current >= 0 && (motion === 'always' || this.held === (motion === 'hover'));
  }

  next() {
    this.loadAfter(this.current);
    const count = this.images.length;
    for (let step = 1; step < count; step++) {
      const i = (this.current + step) % count;
      if (this.ready.has(i)) return this.show(i);
    }
  }

  show(i) {
    const old = this.slides[this.current];
    this.slides.forEach((slide) => slide.classList.remove('ThumbSlider__item--outgoing'));
    if (old) {
      old.classList.replace('ThumbSlider__item--active', 'ThumbSlider__item--outgoing');
      clearTimeout(this.fade);
      this.fade = setTimeout(() => old.classList.remove('ThumbSlider__item--outgoing'), 950);
    }
    this.current = i;
    this.slides[i].classList.add('ThumbSlider__item--active');
    this.dom.classList.remove('ThumbSlider--probing', 'ThumbSlider--reserved', 'ThumbSlider--fallback');
    this.dom.classList.add('ThumbSlider--ready');
    this.count();
  }

  count() {
    const alive = this.images.map((_, i) => i).filter((i) => !this.failed.has(i));
    this.dom.querySelector('.ThumbSlider__counter').textContent = alive.length > 1 ? alive.indexOf(this.current) + 1 + '/' + alive.length : '';
  }
}
